<?php
declare(strict_types=1);
namespace App\Tests;
use App\Entity\{Account, Customer};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class PortalWorkflowTest extends WebTestCase
{
    public function testAgentWorkflow(): void
    {
        $client = self::createClient();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $suffix = bin2hex(random_bytes(6));
        $agent = new Account("agent-$suffix@example.test", 'Demo Agent', ['ROLE_AGENT']);
        $other = new Account("other-$suffix@example.test", 'Other Agent', ['ROLE_AGENT']);
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        $agent->setPassword($hasher->hashPassword($agent, 'test-password-123'));
        $other->setPassword($hasher->hashPassword($other, 'test-password-123'));
        $em->persist($agent); $em->persist($other);
        $foreign = new Customer($other, "Other Demo $suffix", 'motor');
        $em->persist($foreign); $em->flush();
        $client->loginUser($agent);
        $crawler = $client->request('GET','/portal');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString("Other Demo $suffix", $client->getResponse()->getContent());
        $customerName = "My Demo $suffix";
        $client->submit($crawler->selectButton('บันทึกลูกค้า')->form(['name'=>$customerName, 'interest'=>'motor']));
        self::assertResponseRedirects('/portal');
        $crawler = $client->followRedirect();
        self::assertStringContainsString($customerName, $client->getResponse()->getContent());
        $client->submit($crawler->selectButton('บันทึกใบเสนอราคา')->form(['product'=>'motor','plan'=>'horizon']));
        self::assertResponseRedirects('/portal');
        $crawler = $client->followRedirect();
        self::assertStringContainsString('DRAFT', $client->getResponse()->getContent());
        $client->submit($crawler->selectButton('ส่งงานจำลอง')->form());
        self::assertResponseRedirects('/portal');
        $client->followRedirect();
        self::assertStringContainsString('DEMO_SUBMITTED', $client->getResponse()->getContent());
        self::assertStringContainsString('DEMO_PENDING', $client->getResponse()->getContent());
    }
    public function testViewerCannotWrite(): void
    {
        $client = self::createClient();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $viewer = new Account('viewer-'.bin2hex(random_bytes(6)).'@example.test','Demo Viewer',['ROLE_VIEWER']);
        $viewer->setPassword(self::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($viewer,'test-password-123'));
        $em->persist($viewer); $em->flush();
        $client->loginUser($viewer);
        $client->request('POST','/portal/customers',['name'=>'Forbidden Demo','interest'=>'motor']);
        self::assertResponseStatusCodeSame(403);
    }
}
