<?php
declare(strict_types=1);
namespace App\Tests;
use App\Entity\{Account,AuditEvent};
use App\Service\Operations\SecurityMonitor;
use App\Command\SecurityMonitorCommand;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class Phase85SecurityMonitorTest extends WebTestCase
{
    public function testMonitorCountsThresholdsAndRoleAccess(): void
    {
        $client=self::createClient();$em=self::getContainer()->get(EntityManagerInterface::class);
        $monitor=self::getContainer()->get(SecurityMonitor::class);
        $before=$monitor->snapshot();
        self::assertNotSame('UNAVAILABLE',$before['status']);
        self::assertSame('DEMO_ONLY',$before['scanner']);
        $agent=new Account('monitor-agent-'.bin2hex(random_bytes(5)).'@example.test','Monitor Agent',['ROLE_AGENT']);
        $admin=new Account('monitor-admin-'.bin2hex(random_bytes(5)).'@example.test','Monitor Admin',['ROLE_ADMIN']);
        foreach([$agent,$admin] as $account){$account->setPassword('browserkit-demo');$em->persist($account);}
        for($i=0;$i<5;$i++)$em->persist(new AuditEvent(null,'auth.login_failure','account',null,['private_fixture'=>'do-not-display-this']));
        $em->persist(new AuditEvent(null,'document.malware_detected','sales_order',null));
        $old=new AuditEvent(null,'auth.login_failure','account',null);$em->persist($old);$em->flush();
        $em->getConnection()->executeStatement('UPDATE audit_events SET occurred_at = ? WHERE id = ?',[(new \DateTimeImmutable('-48 hours'))->format('Y-m-d H:i:s'),$old->getId()]);
        $after=$monitor->snapshot();
        self::assertSame('ALERT',$after['status']);
        self::assertSame($before['counts']['auth.login_failure']['last_15m']+5,$after['counts']['auth.login_failure']['last_15m']);
        self::assertSame($before['counts']['auth.login_failure']['last_24h']+5,$after['counts']['auth.login_failure']['last_24h']);
        $alerts=array_column($after['alerts'],'severity','code');
        self::assertSame('WARNING',$alerts['LOGIN_FAILURE_BURST']);
        self::assertSame('CRITICAL',$alerts['DOCUMENT_MALWARE_DETECTED']);
        self::assertStringNotContainsString('do-not-display-this',json_encode($after));
        $command=new CommandTester(self::getContainer()->get(SecurityMonitorCommand::class));
        self::assertSame(1,$command->execute([]));
        self::assertSame('ALERT',json_decode($command->getDisplay(),true)['status']);
        $id=$admin->getId();
        $client->loginUser($agent);$client->request('GET','/admin/security-monitor');self::assertResponseStatusCodeSame(403);
        $client->loginUser(self::getContainer()->get(EntityManagerInterface::class)->find(Account::class,$id));
        $client->request('GET','/admin/security-monitor');self::assertResponseIsSuccessful();
        self::assertStringContainsString('DOCUMENT_MALWARE_DETECTED',$client->getResponse()->getContent());
        self::assertStringNotContainsString('do-not-display-this',$client->getResponse()->getContent());
        self::assertStringContainsString('no-store',$client->getResponse()->headers->get('Cache-Control'));
    }
}
