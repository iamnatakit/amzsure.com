<?php
declare(strict_types=1);
namespace App\Tests;
use App\Entity\{Account,AuditEvent};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AdminSecurityTest extends WebTestCase
{
    private function seed(string $role, bool $active=true): Account
    {
        $em=self::getContainer()->get(EntityManagerInterface::class);
        $account=new Account('demo-'.bin2hex(random_bytes(6)).'@example.test','Demo Account',[$role]);
        $account->setPassword(self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($account,'demo-password-1234'));
        if (!$active) $account->changeManagedProfile('Demo Account',$role,false);
        $em->persist($account); $em->flush();
        return $account;
    }
    public function testAdminLifecycleAndAudit(): void
    {
        $client=self::createClient(); $admin=$this->seed('ROLE_ADMIN');
        $client->loginUser($admin); $crawler=$client->request('GET','/admin'); self::assertResponseIsSuccessful();
        $email='managed-'.bin2hex(random_bytes(6)).'@example.test';
        $client->submit($crawler->selectButton('สร้างบัญชี')->form(['name'=>'Managed Example','email'=>$email,'role'=>'ROLE_AGENT','password'=>'operation-test-1234']));
        self::assertResponseRedirects('/admin');
        $crawler=$client->followRedirect(); self::assertStringContainsString($email,$client->getResponse()->getContent());
        $em=self::getContainer()->get(EntityManagerInterface::class);
        $account=$em->getRepository(Account::class)->findOneBy(['email'=>$email]); self::assertNotNull($account);
        $id=$account->getId(); self::assertSame('ROLE_AGENT',$account->getPrimaryRole()); self::assertNotSame('operation-test-1234',$account->getPassword());
        $event=$em->getRepository(AuditEvent::class)->findOneBy(['subjectId'=>$id,'action'=>'account.created']); self::assertNotNull($event);
        $crawler=$client->request('GET','/admin/accounts/'.$id); self::assertResponseIsSuccessful();
        $client->submit($crawler->selectButton('บันทึกการเปลี่ยนแปลง')->form(['name'=>'Managed Updated','role'=>'ROLE_VIEWER','active'=>'0']));
        self::assertResponseRedirects('/admin'); $client->followRedirect();
        $em=self::getContainer()->get(EntityManagerInterface::class); $account=$em->find(Account::class,$id);
        self::assertFalse($account->isActive()); self::assertSame('ROLE_VIEWER',$account->getPrimaryRole()); self::assertSame([],$account->getRoles());
        $event=$em->getRepository(AuditEvent::class)->findOneBy(['subjectId'=>$id,'action'=>'account.updated']);
        self::assertNotNull($event); self::assertSame(false,$event->getMetadata()['active']);
    }
    public function testAgentCannotAccessAdmin(): void
    {
        $client=self::createClient(); $client->loginUser($this->seed('ROLE_AGENT'));
        $client->request('GET','/admin'); self::assertResponseStatusCodeSame(403);
    }
    public function testProtectedAdminAndMissingCsrf(): void
    {
        $client=self::createClient(); $admin=$this->seed('ROLE_ADMIN'); $client->loginUser($admin);
        $client->request('GET','/admin/accounts/'.$admin->getId()); self::assertResponseStatusCodeSame(403);
        $client->request('POST','/admin/accounts',['name'=>'Forbidden','email'=>'forbidden@example.test','role'=>'ROLE_AGENT','password'=>'demo-password-1234']);
        self::assertResponseStatusCodeSame(403);
    }
    public function testDisabledUserCannotLogin(): void
    {
        $client=self::createClient(); $inactive=$this->seed('ROLE_AGENT',false);
        $crawler=$client->request('GET','/login');
        $client->submit($crawler->selectButton('เข้าสู่ระบบ')->form(['_username'=>$inactive->getUserIdentifier(),'_password'=>'demo-password-1234']));
        self::assertResponseRedirects('/login');
        $client->followRedirect(); self::assertStringContainsString('เข้าสู่ระบบไม่สำเร็จ',$client->getResponse()->getContent());
        $client->request('GET','/portal'); self::assertResponseRedirects('/login');
        $em=self::getContainer()->get(EntityManagerInterface::class);
        self::assertNotNull($em->getRepository(AuditEvent::class)->findOneBy(['action'=>'auth.login_failure']));
    }
    public function testRealLoginProducesAuditAndHeaders(): void
    {
        $client=self::createClient(); $account=$this->seed('ROLE_AGENT'); $id=$account->getId();
        $crawler=$client->request('GET','/login');
        self::assertResponseHeaderSame('X-Frame-Options','DENY');
        self::assertResponseHeaderSame('X-Content-Type-Options','nosniff');
        self::assertStringContainsString("frame-ancestors 'none'",$client->getResponse()->headers->get('Content-Security-Policy'));
        $client->submit($crawler->selectButton('เข้าสู่ระบบ')->form(['_username'=>$account->getUserIdentifier(),'_password'=>'demo-password-1234']));
        self::assertResponseRedirects('/portal'); $client->followRedirect(); self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store',$client->getResponse()->headers->get('Cache-Control'));
        $em=self::getContainer()->get(EntityManagerInterface::class);
        self::assertNotNull($em->getRepository(AuditEvent::class)->findOneBy(['action'=>'auth.login_success','subjectId'=>$id]));
    }
    public function testAccountChangeInvalidatesExistingSession(): void
    {
        $client=self::createClient(); $account=$this->seed('ROLE_AGENT'); $id=$account->getId();
        $client->loginUser($account); $client->request('GET','/portal'); self::assertResponseIsSuccessful();
        $em=self::getContainer()->get(EntityManagerInterface::class); $fresh=$em->find(Account::class,$id);
        $fresh->changeManagedProfile('Demo Account','ROLE_AGENT',false); $em->flush();
        $client->request('GET','/portal'); self::assertResponseRedirects('/login');
    }
}
