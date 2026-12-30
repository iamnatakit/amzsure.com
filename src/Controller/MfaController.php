<?php
declare(strict_types=1);
namespace App\Controller;

use App\Entity\Account;
use App\Security\{MfaSecretVault,MfaSession,Totp,RecoveryCodes};
use App\Service\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\{Request,Response};
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_VIEWER')]
final class MfaController extends AbstractController
{
    private function account(): Account
    {
        $user=$this->getUser();
        if(!$user instanceof Account||!$user->isActive())throw $this->createAccessDeniedException();
        return $user;
    }
    private function csrf(Request $r,string $purpose): void
    {
        if(!$this->isCsrfTokenValid($purpose,(string)$r->request->get('_token')))throw $this->createAccessDeniedException('Invalid CSRF token.');
    }
    private function page(string $template,array $data=[],int $status=200,array $headers=[]): Response
    {
        return $this->render('security/'.$template.'.html.twig',$data,new Response('',$status,$headers+['Cache-Control'=>'no-store, private']));
    }
    private function denied(Request $r,TokenStorageInterface $tokens): Response
    {
        $tokens->setToken(null);$r->getSession()->invalidate();
        return $this->redirectToRoute('app_login',[],303);
    }
    private function pendingSecret(Request $r,Account $actor,MfaSecretVault $vault): ?array
    {
        $s=$r->getSession();$pending=$s->get(MfaSession::SETUP);
        if(!is_array($pending)||!isset($pending['sealed'],$pending['at'],$pending['fingerprint'])||
            !is_int($pending['at'])||$pending['at']>time()||time()-$pending['at']>=MfaSession::TTL||
            !hash_equals(MfaSession::fingerprint($actor),$pending['fingerprint'])){
            $s->remove(MfaSession::SETUP);return null;
        }
        $secret=$vault->open($pending['sealed'],$actor->getId());
        if($secret===null){$s->remove(MfaSession::SETUP);return null;}
        return ['sealed'=>$pending['sealed'],'secret'=>$secret];
    }
    #[Route('/portal/security/mfa',name:'mfa_setup',methods:['GET','POST'])]
    #[Route('/portal/security/mfa/recover',name:'mfa_recover',methods:['GET','POST'])]
    public function setup(Request $r,MfaSecretVault $vault,EntityManagerInterface $em,AuditLogger $audit,
        UserPasswordHasherInterface $hasher,TokenStorageInterface $tokens,
        #[Autowire(service:'limiter.mfa_setup')] RateLimiterFactory $limiter): Response
    {
        $actor=$this->account();$session=$r->getSession();
        $recovery=$r->attributes->get('_route')==='mfa_recover';
        if($recovery&&!MfaSession::recovering($session,$actor))throw $this->createAccessDeniedException();
        $route=$recovery?'mfa_recover':'mfa_setup';
        $view=['route'=>$route,'recovery'=>$recovery,'enabled'=>false];
        if($actor->mfaEnabled()&&!$recovery)return $this->page('mfa_setup',['enabled'=>true,'remaining'=>RecoveryCodes::count($actor->getMfaRecoveryHashes())]+$view);
        $pending=$this->pendingSecret($r,$actor,$vault);
        if(!$r->isMethod('POST'))return $this->page('mfa_setup',$view+['secret'=>$pending?Totp::base32($pending['secret']):null]);
        $this->csrf($r,$route);
        $limit=$limiter->create('account:'.$actor->getId())->consume();
        if(!$limit->isAccepted())return $this->page('mfa_setup',$view+['error'=>'ลองใหม่ภายหลัง'],429,[
            'Retry-After'=>(string)max(1,$limit->getRetryAfter()->getTimestamp()-time())]);
        $action=(string)$r->request->get('action');
        if($action==='start'){
            $password=(string)$r->request->get('current_password');
            if($r->request->get('acknowledge')!=='1'||strlen($password)>4096||str_contains($password,"\0")||!$hasher->isPasswordValid($actor,$password)){
                $audit->record($actor,'auth.mfa_setup_failed','account',$actor->getId());$em->flush();
                return $this->page('mfa_setup',$view+['error'=>'ยืนยันรหัสผ่านและรับทราบข้อจำกัดก่อนตั้งค่า'],422);
            }
            $secret=random_bytes(20);
            $session->set(MfaSession::SETUP,['sealed'=>$vault->seal($secret,$actor->getId()),'at'=>time(),'fingerprint'=>MfaSession::fingerprint($actor)]);
            return $this->redirectToRoute($route,[],303);
        }
        if($action!=='confirm'||!$pending)return $this->page('mfa_setup',$view+['error'=>'การตั้งค่าหมดอายุ กรุณาเริ่มใหม่'],422);
        $step=Totp::match($pending['secret'],(string)$r->request->get('code'),time());
        if($step===null){
            $audit->record($actor,'auth.mfa_setup_failed','account',$actor->getId());$em->flush();
            return $this->page('mfa_setup',$view+['secret'=>Totp::base32($pending['secret']),'error'=>'รหัส OTP ไม่ถูกต้อง'],422);
        }
        $bundle=RecoveryCodes::generate($actor->getId());
        $ok=$em->wrapInTransaction(function()use($em,$actor,$pending,$step,$audit,$bundle,$recovery): bool {
            $query=$em->createQuery('UPDATE App\\Entity\\Account a SET a.mfaSecret = :sealed, a.mfaLastStep = :step, a.mfaRecoveryHashes = :hashes, a.updatedAt = :now WHERE a.id = :id AND a.password = :password AND a.active = true AND '.($recovery?'a.mfaSecret = :oldSecret AND a.mfaRecoveryHashes = :oldHashes':'a.mfaSecret IS NULL'))
                ->setParameter('sealed',$pending['sealed'])->setParameter('step',$step)->setParameter('hashes',$bundle['hashes'])->setParameter('now',new \DateTimeImmutable())
                ->setParameter('id',$actor->getId())->setParameter('password',$actor->getPassword());
            if($recovery)$query->setParameter('oldSecret',$actor->getMfaSecret())->setParameter('oldHashes',$actor->getMfaRecoveryHashes());
            if($query->execute()!==1)return false;
            $audit->record($actor,$recovery?'auth.mfa_recovered':'auth.mfa_enabled','account',$actor->getId());
            $audit->record($actor,'auth.recovery_codes_issued','account',$actor->getId());
            return true;
        });
        $response=$this->denied($r,$tokens);
        if(!$ok)return $response;
        return $this->page('recovery_codes',['codes'=>$bundle['codes']]);
    }

    #[Route('/portal/security/mfa/codes',name:'mfa_codes',methods:['GET','POST'])]
    public function codes(Request $r,MfaSecretVault $vault,EntityManagerInterface $em,AuditLogger $audit,
        UserPasswordHasherInterface $hasher,TokenStorageInterface $tokens,
        #[Autowire(service:'limiter.mfa_recovery_codes')] RateLimiterFactory $limiter): Response
    {
        $actor=$this->account();
        if(!$actor->mfaEnabled()||!MfaSession::verified($r->getSession(),$actor))throw $this->createAccessDeniedException();
        $view=['remaining'=>RecoveryCodes::count($actor->getMfaRecoveryHashes())];
        if(!$r->isMethod('POST'))return $this->page('recovery_manage',$view);
        $this->csrf($r,'mfa_codes');
        $limit=$limiter->create('account:'.$actor->getId())->consume();
        if(!$limit->isAccepted())return $this->page('recovery_manage',$view+['error'=>'ลองใหม่ภายหลัง'],429,[
            'Retry-After'=>(string)max(1,$limit->getRetryAfter()->getTimestamp()-time())]);
        $pw=(string)$r->request->get('current_password');
        $secret=$vault->open($actor->getMfaSecret(),$actor->getId());
        $step=$secret!==null&&strlen($pw)<=4096&&!str_contains($pw,"\0")&&$hasher->isPasswordValid($actor,$pw)
            ?Totp::match($secret,(string)$r->request->get('code'),time()):null;
        $bundle=RecoveryCodes::generate($actor->getId());
        $ok=$step!==null&&$em->wrapInTransaction(function()use($em,$actor,$step,$bundle,$audit): bool {
            $changed=$em->createQuery('UPDATE App\\Entity\\Account a SET a.mfaLastStep = :step, a.mfaRecoveryHashes = :hashes WHERE a.id = :id AND a.mfaSecret = :sealed AND a.password = :password AND a.active = true AND (a.mfaLastStep IS NULL OR a.mfaLastStep < :step)')
                ->setParameter('step',$step)->setParameter('hashes',$bundle['hashes'])->setParameter('id',$actor->getId())
                ->setParameter('sealed',$actor->getMfaSecret())->setParameter('password',$actor->getPassword())->execute();
            if($changed!==1)return false;
            $audit->record($actor,'auth.recovery_codes_issued','account',$actor->getId());return true;
        });
        if(!$ok){
            $audit->record($actor,'auth.recovery_codes_failed','account',$actor->getId());$em->flush();
            return $this->page('recovery_manage',$view+['error'=>'รหัสผ่านหรือ OTP ไม่ถูกต้อง หรือ OTP เคยใช้แล้ว'],422);
        }
        $this->denied($r,$tokens);
        return $this->page('recovery_codes',['codes'=>$bundle['codes']]);
    }

    #[Route('/portal/mfa/challenge',name:'mfa_challenge',methods:['GET','POST'])]
    public function challenge(Request $r,MfaSecretVault $vault,EntityManagerInterface $em,AuditLogger $audit,
        TokenStorageInterface $tokens,#[Autowire(service:'limiter.mfa_challenge')] RateLimiterFactory $limiter): Response
    {
        $actor=$this->account();$session=$r->getSession();
        if(!$actor->mfaEnabled()||MfaSession::verified($session,$actor))return $this->redirectToRoute('portal',[],303);
        if(!MfaSession::pending($session))return $this->denied($r,$tokens);
        if(!$r->isMethod('POST'))return $this->page('mfa_challenge');
        $this->csrf($r,'mfa_challenge');
        $limit=$limiter->create('account:'.$actor->getId())->consume();
        if(!$limit->isAccepted())return $this->page('mfa_challenge',['error'=>'ลองใหม่ภายหลัง'],429,[
            'Retry-After'=>(string)max(1,$limit->getRetryAfter()->getTimestamp()-time())]);
        if($r->request->get('method')==='recovery'){
            $previous=$actor->getMfaRecoveryHashes();
            $next=RecoveryCodes::consume($actor->getId(),$previous,(string)$r->request->get('recovery_code'));
            $ok=$next!==null&&$em->wrapInTransaction(function()use($em,$actor,$previous,$next,$audit): bool {
                $changed=$em->createQuery('UPDATE App\\Entity\\Account a SET a.mfaRecoveryHashes = :next WHERE a.id = :id AND a.mfaRecoveryHashes = :previous AND a.mfaSecret = :secret AND a.password = :password AND a.active = true')
                    ->setParameter('next',$next)->setParameter('previous',$previous)->setParameter('id',$actor->getId())
                    ->setParameter('secret',$actor->getMfaSecret())->setParameter('password',$actor->getPassword())->execute();
                if($changed!==1)return false;
                $audit->record($actor,'auth.recovery_code_used','account',$actor->getId());return true;
            });
            if(!$ok){
                $audit->record($actor,'auth.recovery_code_failed','account',$actor->getId());$em->flush();
                return $this->page('mfa_challenge',['error'=>'รหัสกู้คืนไม่ถูกต้องหรือถูกใช้แล้ว'],422);
            }
            $session->migrate(true);$session->remove(MfaSession::LOGIN_AT);$session->remove(MfaSession::VERIFIED);$session->remove(MfaSession::SETUP);
            $session->set(MfaSession::RECOVERY,['at'=>time(),'fingerprint'=>MfaSession::recoveryFingerprint($actor,$next)]);
            return $this->redirectToRoute('mfa_recover',[],303);
        }
        $secret=$vault->open($actor->getMfaSecret(),$actor->getId());
        if($secret===null)return $this->page('mfa_challenge',['error'=>'ไม่สามารถยืนยัน MFA ได้ กรุณาติดต่อผู้ดูแลระบบ'],503);
        $step=Totp::match($secret,(string)$r->request->get('code'),time());
        $ok=$step!==null&&$em->wrapInTransaction(function()use($em,$actor,$step,$audit): bool {
            $changed=$em->createQuery('UPDATE App\\Entity\\Account a SET a.mfaLastStep = :step WHERE a.id = :id AND a.mfaSecret = :sealed AND a.password = :password AND a.active = true AND (a.mfaLastStep IS NULL OR a.mfaLastStep < :step)')
                ->setParameter('step',$step)->setParameter('id',$actor->getId())->setParameter('sealed',$actor->getMfaSecret())
                ->setParameter('password',$actor->getPassword())->execute();
            if($changed!==1)return false;
            $audit->record($actor,'auth.mfa_verified','account',$actor->getId());return true;
        });
        if(!$ok){
            $audit->record($actor,'auth.mfa_failed','account',$actor->getId());$em->flush();
            return $this->page('mfa_challenge',['error'=>'รหัสไม่ถูกต้องหรือเคยใช้แล้ว โปรดรอรหัสรอบใหม่'],422);
        }
        $session->migrate(true);$session->remove(MfaSession::LOGIN_AT);
        $session->set(MfaSession::VERIFIED,MfaSession::fingerprint($actor));
        return $this->redirectToRoute('portal',[],303);
    }
}
