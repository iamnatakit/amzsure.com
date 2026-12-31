<?php
declare(strict_types=1);
namespace App\Tests;

use App\Entity\{Account,AuditEvent};
use App\Security\{MfaSecretVault,Totp};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class Phase82MfaTest extends WebTestCase
{
    public function testTotpVectorsAndEncryption(): void
    {
        $secret='12345678901234567890';
        self::assertSame('287082',Totp::code($secret,intdiv(59,30)));
        self::assertSame('081804',Totp::code($secret,intdiv(1111111109,30)));
        self::assertSame(1,Totp::match($secret,'287082',59));
        self::assertNull(Totp::match($secret,'nototp',59));
        self::assertSame('MZXW6',Totp::base32('foo'));
        $vault=new MfaSecretVault('synthetic test key');
        $sealed=$vault->seal($secret,12);
        self::assertStringNotContainsString($secret,$sealed);
        self::assertSame($secret,$vault->open($sealed,12));
        self::assertNull($vault->open($sealed,13));
        self::assertNull((new MfaSecretVault('other synthetic key'))->open($sealed,12));
        self::assertNull($vault->open('v1.invalid',12));
    }
    private function seed(): Account
    {
        $em=self::getContainer()->get(EntityManagerInterface::class);
        $a=new Account('mfa-'.bin2hex(random_bytes(8)).'@example.test','MFA Test',['ROLE_ADMIN']);
        $a->setPassword(self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($a,'mfa-demo-password-1234'));
        $em->persist($a);$em->flush();return $a;
    }
    public function testEnrollChallengeReplayAndRateLimit(): void
    {
        $client=self::createClient();$account=$this->seed();$id=$account->getId();$email=$account->getUserIdentifier();
        $client->loginUser($account);
        $client->request('POST','/portal/security/mfa',['action'=>'start']);self::assertResponseStatusCodeSame(403);
        $page=$client->request('GET','/portal/security/mfa');
        $client->submit($page->selectButton('เริ่มตั้งค่า MFA')->form(['current_password'=>'mfa-demo-password-1234','acknowledge'=>'1']));
        self::assertResponseRedirects('/portal/security/mfa',303);
        $page=$client->followRedirect();self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store',$client->getResponse()->headers->get('Cache-Control'));
        $session=self::getContainer()->get('session.factory')->createSession();
        $cookie=$client->getCookieJar()->get($session->getName());self::assertNotNull($cookie);
        $session->setId($cookie->getValue());$session->start();$pending=$session->get('_mfa_setup');$session->save();
        $vault=self::getContainer()->get(MfaSecretVault::class);$secret=$vault->open($pending['sealed'],$id);
        self::assertNotNull($secret);self::assertSame(Totp::base32($secret),$page->filter('#mfa-secret')->text());
        $step=intdiv(time(),30);
        $client->submit($page->selectButton('เปิดใช้งาน MFA')->form(['code'=>Totp::code($secret,$step)]));
        self::assertResponseIsSuccessful();
        self::assertCount(10,$client->getCrawler()->filter('#recovery-codes li code'));
        $em=self::getContainer()->get(EntityManagerInterface::class);$em->clear();
        $fresh=$em->find(Account::class,$id);self::assertTrue($fresh->mfaEnabled());self::assertNotSame($secret,$fresh->getMfaSecret());
        $page=$client->request('GET','/login');
        $client->submit($page->selectButton('เข้าสู่ระบบ')->form(['_username'=>$email,'_password'=>'mfa-demo-password-1234']));
        self::assertResponseRedirects('/portal');
        $client->request('GET','/admin');self::assertResponseRedirects('/portal/mfa/challenge',303);
        $client->request('GET','/%61dmin');self::assertResponseRedirects('/portal/mfa/challenge',303);
        $client->request('POST','/portal/security',[]);self::assertResponseRedirects('/portal/mfa/challenge',303);
        $client->request('POST','/portal/mfa/challenge',[]);self::assertResponseStatusCodeSame(403);
        $page=$client->request('GET','/portal/mfa/challenge');
        $page=$client->submit($page->selectButton('ยืนยัน OTP')->form(['code'=>Totp::code($secret,$step)]));self::assertResponseStatusCodeSame(422);
        $code=Totp::code($secret,$step+1);
        $client->submit($page->selectButton('ยืนยัน OTP')->form(['code'=>$code]));self::assertResponseRedirects('/portal',303);
        $page=$client->followRedirect();self::assertResponseIsSuccessful();
        $client->request('GET','/admin');self::assertResponseIsSuccessful();
        $em=self::getContainer()->get(EntityManagerInterface::class);
        self::assertNotNull($em->getRepository(AuditEvent::class)->findOneBy(['subjectId'=>$id,'action'=>'auth.mfa_enabled']));
        self::assertNotNull($em->getRepository(AuditEvent::class)->findOneBy(['subjectId'=>$id,'action'=>'auth.mfa_verified']));
        $client->getCookieJar()->clear();
        $page=$client->request('GET','/login');
        $client->submit($page->selectButton('เข้าสู่ระบบ')->form(['_username'=>$email,'_password'=>'mfa-demo-password-1234']));
        $page=$client->request('GET','/portal/mfa/challenge');self::assertResponseIsSuccessful();
        for($i=0;$i<4;$i++){
            $page=$client->submit($page->selectButton('ยืนยัน OTP')->form(['code'=>$code]));
            self::assertResponseStatusCodeSame($i<3?422:429);
        }
        self::assertNotNull($client->getResponse()->headers->get('Retry-After'));
    }
}
