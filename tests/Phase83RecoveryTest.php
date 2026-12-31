<?php
declare(strict_types=1);
namespace App\Tests;

use App\Entity\{Account,AuditEvent};
use App\Security\{MfaSecretVault,RecoveryCodes,Totp};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class Phase83RecoveryTest extends WebTestCase
{
    public function testCodeDigestAndConsumption(): void
    {
        $bundle=RecoveryCodes::generate(10);
        self::assertCount(10,array_unique($bundle['codes']));
        self::assertSame(10,RecoveryCodes::count($bundle['hashes']));
        $code=$bundle['codes'][0];
        self::assertStringNotContainsString($code,$bundle['hashes']);
        self::assertNull(RecoveryCodes::consume(11,$bundle['hashes'],$code));
        $next=RecoveryCodes::consume(10,$bundle['hashes'],strtolower($code));
        self::assertSame(9,RecoveryCodes::count($next));
        self::assertNull(RecoveryCodes::consume(10,$next,$code));
        self::assertNull(RecoveryCodes::consume(10,'invalid',$code));
    }
    public function testRegenerateExistingCodesWithFreshOtp(): void
    {
        $client=self::createClient();$em=self::getContainer()->get(EntityManagerInterface::class);
        $actor=new Account('regenerate-'.bin2hex(random_bytes(6)).'@example.test','Regenerate Demo',['ROLE_AGENT']);
        $pw='regenerate-demo-password-123';
        $actor->setPassword(self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($actor,$pw));
        $em->persist($actor);$em->flush();$id=$actor->getId();$email=$actor->getUserIdentifier();
        $secret=random_bytes(20);$vault=self::getContainer()->get(MfaSecretVault::class);
        $bundle=RecoveryCodes::generate($id);
        $em->getConnection()->executeStatement('UPDATE app_user SET mfa_secret = ?, mfa_recovery_hashes = ? WHERE id = ?',[$vault->seal($secret,$id),$bundle['hashes'],$id]);
        $em->clear();
        $page=$client->request('GET','/login');
        $client->submit($page->selectButton('เข้าสู่ระบบ')->form(['_username'=>$email,'_password'=>$pw]));
        $page=$client->request('GET','/portal/mfa/challenge');
        $step=intdiv(time(),30);
        $client->submit($page->selectButton('ยืนยัน OTP')->form(['code'=>Totp::code($secret,$step-1)]));
        self::assertResponseRedirects('/portal',303);
        $page=$client->request('GET','/portal/security/mfa/codes');
        $page=$client->submit($page->selectButton('สร้างรหัสกู้คืนชุดใหม่')->form(['current_password'=>$pw,'code'=>Totp::code($secret,$step)]));
        self::assertResponseIsSuccessful();self::assertCount(10,$page->filter('#recovery-codes li code'));
        $client->request('GET','/portal');self::assertResponseRedirects('/login');
        $fresh=self::getContainer()->get(EntityManagerInterface::class)->find(Account::class,$id);
        self::assertSame(10,RecoveryCodes::count($fresh->getMfaRecoveryHashes()));
        self::assertNull(RecoveryCodes::consume($id,$fresh->getMfaRecoveryHashes(),$bundle['codes'][0]));
    }
    public function testRecoveryRestrictedRotationAndRevocation(): void
    {
        $client=self::createClient();$em=self::getContainer()->get(EntityManagerInterface::class);
        $actor=new Account('recovery-'.bin2hex(random_bytes(6)).'@example.test','Recovery Demo',['ROLE_ADMIN']);
        $pw='recovery-demo-password-123';
        $actor->setPassword(self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($actor,$pw));
        $em->persist($actor);$em->flush();$id=$actor->getId();$email=$actor->getUserIdentifier();
        $secret=random_bytes(20);$vault=self::getContainer()->get(MfaSecretVault::class);
        $bundle=RecoveryCodes::generate($id);
        $em->getConnection()->executeStatement('UPDATE app_user SET mfa_secret = ?, mfa_recovery_hashes = ? WHERE id = ?',[$vault->seal($secret,$id),$bundle['hashes'],$id]);
        $em->clear();
        $page=$client->request('GET','/login');
        $client->submit($page->selectButton('เข้าสู่ระบบ')->form(['_username'=>$email,'_password'=>$pw]));
        $page=$client->request('GET','/portal/mfa/challenge');
        $client->request('POST','/portal/mfa/challenge',['method'=>'recovery','recovery_code'=>$bundle['codes'][0]]);
        self::assertResponseStatusCodeSame(403);
        $page=$client->request('GET','/portal/mfa/challenge');
        $client->submit($page->selectButton('กู้คืน MFA')->form(['recovery_code'=>$bundle['codes'][0]]));
        self::assertResponseRedirects('/portal/security/mfa/recover',303);
        $client->request('GET','/admin');self::assertResponseRedirects('/portal/security/mfa/recover',303);
        $client->request('POST','/portal/security',[]);self::assertResponseRedirects('/portal/security/mfa/recover',303);
        $client->request('GET','/portal/security/mfa/codes');self::assertResponseRedirects('/portal/security/mfa/recover',303);
        $page=$client->request('GET','/portal/security/mfa/recover');
        $client->submit($page->selectButton('เริ่มตั้งค่า MFA')->form(['current_password'=>$pw,'acknowledge'=>'1']));
        self::assertResponseRedirects('/portal/security/mfa/recover',303);
        $page=$client->followRedirect();self::assertResponseIsSuccessful();
        $session=self::getContainer()->get('session.factory')->createSession();
        $cookie=$client->getCookieJar()->get($session->getName());self::assertNotNull($cookie);
        $session->setId($cookie->getValue());$session->start();$pending=$session->get('_mfa_setup');$session->save();
        $newSecret=self::getContainer()->get(MfaSecretVault::class)->open($pending['sealed'],$id);
        self::assertNotSame($secret,$newSecret);
        $step=intdiv(time(),30);
        $page=$client->submit($page->selectButton('เปิดใช้งาน MFA')->form(['code'=>Totp::code($newSecret,$step)]));
        self::assertResponseIsSuccessful();self::assertCount(10,$page->filter('#recovery-codes li code'));
        self::assertStringContainsString('no-store',$client->getResponse()->headers->get('Cache-Control'));
        $client->request('GET','/portal');self::assertResponseRedirects('/login');
        $em=self::getContainer()->get(EntityManagerInterface::class);$fresh=$em->find(Account::class,$id);
        self::assertSame(10,RecoveryCodes::count($fresh->getMfaRecoveryHashes()));
        self::assertNull(RecoveryCodes::consume($id,$fresh->getMfaRecoveryHashes(),$bundle['codes'][1]));
        self::assertNotNull($em->getRepository(AuditEvent::class)->findOneBy(['subjectId'=>$id,'action'=>'auth.mfa_recovered']));
        $page=$client->request('GET','/login');
        $client->submit($page->selectButton('เข้าสู่ระบบ')->form(['_username'=>$email,'_password'=>$pw]));
        $page=$client->request('GET','/portal/mfa/challenge');
        $page=$client->submit($page->selectButton('กู้คืน MFA')->form(['recovery_code'=>$bundle['codes'][0]]));
        self::assertResponseStatusCodeSame(422);
        $client->submit($page->selectButton('ยืนยัน OTP')->form(['code'=>Totp::code($newSecret,$step+1)]));
        self::assertResponseRedirects('/portal',303);
        $client->request('GET','/admin');self::assertResponseIsSuccessful();
        $page=$client->request('GET','/portal/security/mfa/codes');self::assertResponseIsSuccessful();
        $client->submit($page->selectButton('สร้างรหัสกู้คืนชุดใหม่')->form(['current_password'=>$pw,'code'=>Totp::code($newSecret,$step+1)]));
        self::assertResponseStatusCodeSame(422); // a used OTP cannot reissue codes
    }
}
