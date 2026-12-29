<?php
namespace App\Tests;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
final class PortalAccessTest extends WebTestCase
{
    public function testAnonymousCannotAccessPortal(): void
    {
        $client = self::createClient();
        $client->request('GET','/portal');
        self::assertResponseRedirects('/login');
    }
    public function testHealth(): void
    {
        $client = self::createClient();
        $client->request('GET','/health');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('"status":"ok"', $client->getResponse()->getContent());
    }
}
