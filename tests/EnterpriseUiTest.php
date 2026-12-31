<?php
declare(strict_types=1);
namespace App\Tests;

use App\Entity\{Account,Customer,Quotation,Policy};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class EnterpriseUiTest extends WebTestCase
{
    public function testPublicLandingSectionsAndLocalAssets(): void
    {
        $client=self::createClient();
        $home=$client->request('GET','/');
        self::assertResponseIsSuccessful();
        self::assertCount(10,$home->filter('[data-home-section]'));
        self::assertSame(1,$home->filter('#menu-toggle[aria-controls="site-menu"]')->count());
        self::assertCount(1,$home->filter('script[src="/navigation.js"]'));
        self::assertCount(1,$home->filter('.enterprise-hero img[src="/images/corporate-advisory.webp"]'));
        self::assertFileExists(dirname(__DIR__).'/public/images/corporate-advisory.webp');
        self::assertFileExists(dirname(__DIR__).'/public/navigation.js');
        self::assertStringContainsString("style-src 'self'",$client->getResponse()->headers->get('Content-Security-Policy'));
        self::assertSame(0,$home->filter('[style], [onclick]')->count());
        $corporate=$client->request('GET','/corporate-insurance');
        self::assertResponseIsSuccessful();
        self::assertCount(13,$corporate->filter('.corporate-categories li a'));
        self::assertCount(1,$corporate->filter('.corporate-hero img'));
    }

    public function testScopedKpiAndAdminNavigation(): void
    {
        $client=self::createClient();$em=self::getContainer()->get(EntityManagerInterface::class);
        $suffix=bin2hex(random_bytes(6));
        $agent=new Account('ui-agent-'.$suffix.'@example.test','UI Agent',['ROLE_AGENT']);
        $other=new Account('ui-other-'.$suffix.'@example.test','UI Other',['ROLE_AGENT']);
        $admin=new Account('ui-admin-'.$suffix.'@example.test','UI Admin',['ROLE_ADMIN']);
        foreach([$agent,$other,$admin] as $account){$account->setPassword('test-browserkit');$em->persist($account);}
        $mine=new Customer($agent,'UI Owned '.$suffix,'motor');$mine->stage='QUALIFIED';
        $foreign=new Customer($other,'UI Private '.$suffix,'motor');$foreign->stage='NEW';
        $em->persist($mine);$em->persist($foreign);
        $q=new Quotation($agent,$mine,'motor','horizon',10000);$em->persist($q);
        $em->flush();$adminId=$admin->getId();
        $client->loginUser($agent);
        $portal=$client->request('GET','/portal');self::assertResponseIsSuccessful();
        self::assertCount(8,$portal->filter('.dashboard-charts meter'));
        self::assertCount(1,$portal->filter('meter[aria-label="QUALIFIED 1 ราย"][value="1"]'));
        self::assertCount(1,$portal->filter('meter[aria-label="NEW 0 ราย"][value="0"]'));
        self::assertStringNotContainsString('UI Private '.$suffix,$client->getResponse()->getContent());
        self::assertCount(0,$portal->filter('.sidebar a[href="/admin/security-monitor"]'));
        self::assertCount(1,$portal->filter('.sidebar a[href="/portal"][aria-current="page"]'));
        $client->request('GET','/admin/security-monitor');self::assertResponseStatusCodeSame(403);
        $client->loginUser(self::getContainer()->get(EntityManagerInterface::class)->find(Account::class,$adminId));
        $page=$client->request('GET','/admin');self::assertResponseIsSuccessful();
        self::assertCount(1,$page->filter('.sidebar a[href="/admin/security-monitor"]'));
        $page=$client->request('GET','/admin/security-monitor');self::assertResponseIsSuccessful();
        self::assertGreaterThanOrEqual(5,$page->filter('.dashboard-charts meter')->count());
        self::assertStringContainsString('no-store',$client->getResponse()->headers->get('Cache-Control'));
    }
}
