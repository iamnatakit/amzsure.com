<?php
declare(strict_types=1);
namespace App\Tests;

use App\Entity\{Account,AuditEvent};
use App\Security\PasswordPolicy;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class Phase8AccountSecurityTest extends WebTestCase
{
    private function seed(): Account
    {
        $em=self::getContainer()->get(EntityManagerInterface::class);
        $account=new Account('security-'.bin2hex(random_bytes(8)).'@example.test','Security Test',['ROLE_VIEWER']);
        $account->setPassword(self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($account,'original-password-1234'));
        $em->persist($account); $em->flush(); return $account;
    }
    public function testPasswordBounds(): void
    {
        self::assertFalse(PasswordPolicy::accepts('short'));
        self::assertFalse(PasswordPolicy::accepts(str_repeat('x',73)));
        self::assertFalse(PasswordPolicy::accepts("abcdefghijkl\0"));
        self::assertTrue(PasswordPolicy::accepts(str_repeat('x',72)));
        self::assertTrue(PasswordPolicy::accepts(str_repeat('ก',12)));
        self::assertFalse(PasswordPolicy::accepts(str_repeat('ก',25)));
    }
    public function testAuthenticatedChangeAndAudit(): void
    {
        $client=self::createClient();
        $client->request('GET','/portal/security');self::assertResponseRedirects('/login');
        $account=$this->seed();$id=$account->getId();$email=$account->getUserIdentifier();
        $client->loginUser($account);
        $client->request('POST','/portal/security',['new_password'=>'new-password-123456']);
        self::assertResponseStatusCodeSame(403);
        $crawler=$client->request('GET','/portal/security');self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store',$client->getResponse()->headers->get('Cache-Control'));
        $crawler=$client->submit($crawler->selectButton('เปลี่ยนรหัสผ่าน')->form([
            'current_password'=>'wrong-password','new_password'=>'new-password-123456','confirm_password'=>'new-password-123456'
        ]));self::assertResponseStatusCodeSame(422);
        $crawler=$client->submit($crawler->selectButton('เปลี่ยนรหัสผ่าน')->form([
            'current_password'=>'original-password-1234','new_password'=>'original-password-1234','confirm_password'=>'original-password-1234'
        ]));self::assertResponseStatusCodeSame(422);
        $crawler=$client->submit($crawler->selectButton('เปลี่ยนรหัสผ่าน')->form([
            'current_password'=>'original-password-1234','new_password'=>'new-password-123456','confirm_password'=>'new-password-123456'
        ]));self::assertResponseRedirects('/login');
        $client->request('GET','/portal');self::assertResponseRedirects('/login');
        $em=self::getContainer()->get(EntityManagerInterface::class);
        $fresh=$em->find(Account::class,$id);
        $hasher=self::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertFalse($hasher->isPasswordValid($fresh,'original-password-1234'));
        self::assertTrue($hasher->isPasswordValid($fresh,'new-password-123456'));
        $events=$em->getRepository(AuditEvent::class);
        self::assertNotNull($events->findOneBy(['subjectId'=>$id,'action'=>'auth.password_change_failed']));
        $event=$events->findOneBy(['subjectId'=>$id,'action'=>'auth.password_changed']);
        self::assertNotNull($event);self::assertSame([],$event->getMetadata());
        $crawler=$client->request('GET','/login');
        $client->submit($crawler->selectButton('เข้าสู่ระบบ')->form(['_username'=>$email,'_password'=>'new-password-123456']));
        self::assertResponseRedirects('/portal');
        $client->followRedirect();self::assertResponseIsSuccessful();
    }
    public function testChangeRateLimit(): void
    {
        $client=self::createClient();$client->loginUser($this->seed());
        $crawler=$client->request('GET','/portal/security');
        for($i=0;$i<6;$i++){
            $crawler=$client->submit($crawler->selectButton('เปลี่ยนรหัสผ่าน')->form([
                'current_password'=>'wrong-password','new_password'=>'new-password-123456','confirm_password'=>'new-password-123456'
            ]));
            self::assertResponseStatusCodeSame($i<5?422:429);
        }
        self::assertNotNull($client->getResponse()->headers->get('Retry-After'));
    }
}
