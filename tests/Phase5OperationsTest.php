<?php
declare(strict_types=1);
namespace App\Tests;
use App\Entity\Account;
use App\Service\Operations\DeploymentSettings;
use App\Command\ReleasePreflightCommand;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class Phase5OperationsTest extends WebTestCase
{
    public function testProductionSettingsFailClosed(): void
    {
        $invalid=new DeploymentSettings('prod',true,'live','production','test-only','sqlite:///bad.db','*','0.0.0.0',false);
        $errors=$invalid->errors();
        foreach(['LIVE_MODE_UNSUPPORTED','LIVE_DEPLOYMENT_UNSUPPORTED','EXPLICIT_STAGING_REQUIRED','DEBUG_MUST_BE_OFF','STRONG_SECRET_REQUIRED','MYSQL_NONROOT_REQUIRED','INVALID_HOST_ALLOWLIST','INVALID_TRUSTED_PROXY'] as $error)self::assertContains($error,$errors);
        $valid=new DeploymentSettings('prod',false,'demo','staging',bin2hex(random_bytes(32)),'mysql://staging:synthetic@localhost:3306/demo','staging.example.test','127.0.0.1',false);
        self::assertSame([],$valid->errors());self::assertTrue($valid->stagingReady());self::assertTrue($valid->hostAllowed('STAGING.EXAMPLE.TEST'));self::assertFalse($valid->hostAllowed('evil.example.test'));
        $wrongRuntime=new DeploymentSettings('dev',false,'demo','staging',bin2hex(random_bytes(32)),'mysql://staging:synthetic@localhost/demo','staging.example.test','',false);self::assertContains('STAGING_REQUIRES_PROD_RUNTIME',$wrongRuntime->errors());
    }
    public function testHealthReadinessAndLiveBlock(): void
    {
        $client=self::createClient();
        $client->request('GET','/health');self::assertResponseIsSuccessful();self::assertResponseHeaderSame('x-robots-tag','noindex, nofollow, noarchive');
        self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/D',$client->getResponse()->headers->get('X-Request-ID'));
        self::assertSame('demo',json_decode($client->getResponse()->getContent(),true)['mode']);
        $id=$client->getResponse()->headers->get('X-Request-ID');
        $client->request('GET','/ready');self::assertResponseIsSuccessful();self::assertSame('ready',json_decode($client->getResponse()->getContent(),true)['status']);self::assertNotSame($id,$client->getResponse()->headers->get('X-Request-ID'));
        $command=self::getContainer()->get(ReleasePreflightCommand::class);$tester=new CommandTester($command);
        self::assertSame(1,$tester->execute(['--target'=>'live']));self::assertStringContainsString('"result": "BLOCKED"',$tester->getDisplay());
        self::assertSame(0,$tester->execute(['--target'=>'demo']));self::assertStringContainsString('READY_FOR_DEMO',$tester->getDisplay());
    }
    public function testOperationsRbacAndSessionExpiry(): void
    {
        $client=self::createClient();$em=self::getContainer()->get(EntityManagerInterface::class);
        $admin=new Account('ops-admin-'.bin2hex(random_bytes(5)).'@example.test','Operations Admin',['ROLE_ADMIN']);$agent=new Account('ops-agent-'.bin2hex(random_bytes(5)).'@example.test','Operations Agent',['ROLE_AGENT']);
        foreach([$admin,$agent] as $a){$a->setPassword('browserkit-test-only');$em->persist($a);}$em->flush();$aid=$admin->getId();
        $client->loginUser($agent);$client->request('GET','/admin/operations');self::assertResponseStatusCodeSame(403);
        $client->loginUser(self::getContainer()->get(EntityManagerInterface::class)->find(Account::class,$aid));
        $client->request('GET','/admin/operations');self::assertResponseIsSuccessful();self::assertStringContainsString('Live release blockers',$client->getResponse()->getContent());
        $session=self::getContainer()->get('session.factory')->createSession();
        $cookie=$client->getCookieJar()->get($session->getName());self::assertNotNull($cookie);$session->setId($cookie->getValue());$session->start();
        $session->set('_ops_session_started',time()-29000);$session->set('_ops_session_seen',time()-29000);$session->save();
        $client->request('GET','/admin/operations');self::assertResponseRedirects('/login');
        $client->request('GET','/portal');self::assertResponseRedirects('/login');
    }
    public function testOversizedRequestRejected(): void
    {
        $client=self::createClient();$client->request('POST','/login',[],[],['CONTENT_LENGTH'=>'6291457']);
        self::assertResponseStatusCodeSame(413);
    }
}
