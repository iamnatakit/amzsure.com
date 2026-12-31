<?php
declare(strict_types=1);
namespace App\Controller;

use App\Entity\Account;
use App\Security\PasswordPolicy;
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
final class AccountSecurityController extends AbstractController
{
    #[Route('/portal/security',name:'account_security',methods:['GET','POST'])]
    public function password(
        Request $request, EntityManagerInterface $em, UserPasswordHasherInterface $hasher,
        AuditLogger $audit, TokenStorageInterface $tokens,
        #[Autowire(service:'limiter.password_change')] RateLimiterFactory $limiter,
    ): Response {
        $actor=$this->getUser();
        if (!$actor instanceof Account || !$actor->isActive()) throw $this->createAccessDeniedException();
        if (!$request->isMethod('POST')) return $this->render('security/account.html.twig');
        if (!$this->isCsrfTokenValid('account_password_change',(string)$request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        $limit=$limiter->create('account:'.$actor->getId())->consume(1);
        if (!$limit->isAccepted()) {
            return $this->render('security/account.html.twig',['error'=>'กรุณารอสักครู่ก่อนลองใหม่'],new Response('',429,[
                'Retry-After'=>(string)max(1,$limit->getRetryAfter()->getTimestamp()-time()),
            ]));
        }
        $current=(string)$request->request->get('current_password');
        $new=(string)$request->request->get('new_password');
        $confirm=(string)$request->request->get('confirm_password');
        if (strlen($current)>4096 || str_contains($current,"\0") || !$hasher->isPasswordValid($actor,$current)) {
            $audit->record($actor,'auth.password_change_failed','account',$actor->getId()); $em->flush();
            return $this->render('security/account.html.twig',['error'=>'รหัสผ่านปัจจุบันไม่ถูกต้อง'],new Response('',422));
        }
        if (!PasswordPolicy::accepts($new) || $new!==$confirm || $hasher->isPasswordValid($actor,$new)) {
            return $this->render('security/account.html.twig',['error'=>'รหัสใหม่ต้องไม่ซ้ำเดิม ยืนยันให้ตรงกัน และมีอย่างน้อย 12 ตัวอักษร ไม่เกิน 72 ไบต์'],new Response('',422));
        }
        $previous=$actor->getPassword();
        $hash=$hasher->hashPassword($actor,$new);
        // Atomically compare the old hash and active flag to reject stale concurrent changes.
        $changed=$em->wrapInTransaction(function() use($em,$actor,$previous,$hash,$audit): bool {
            $affected=$em->createQuery('UPDATE App\\Entity\\Account a SET a.password = :hash, a.updatedAt = :now WHERE a.id = :id AND a.password = :previous AND a.active = :active')
                ->setParameter('hash',$hash)->setParameter('now',new \DateTimeImmutable())
                ->setParameter('id',$actor->getId())->setParameter('previous',$previous)->setParameter('active',true)
                ->execute();
            if ($affected!==1) return false;
            $audit->record($actor,'auth.password_changed','account',$actor->getId());
            return true;
        });
        // The account equality check rejects all other sessions on their next protected request.
        $tokens->setToken(null);
        $request->getSession()->invalidate();
        if ($changed) $this->addFlash('success','เปลี่ยนรหัสผ่านแล้ว กรุณาเข้าสู่ระบบใหม่');
        return $this->redirectToRoute('app_login');
    }
}
