<?php
declare(strict_types=1);
namespace App\Tests;
use App\Entity\{Account,Customer,Insurer,InsuranceProduct,PlanVersion,SalesOrder,OrderDocument};
use App\Service\Insurance\InsuranceGateway;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class Phase2WorkflowTest extends WebTestCase
{
    private function accounts(): array
    {
        $em=self::getContainer()->get(EntityManagerInterface::class);
        $s=bin2hex(random_bytes(6));
        $a=new Account("phase2-$s@example.test",'Phase 2 Agent',['ROLE_AGENT']);
        $b=new Account("foreign-$s@example.test",'Other Agent',['ROLE_AGENT']);
        $a->setPassword('not-used-for-browserkit-login');
        $b->setPassword('not-used-for-browserkit-login');
        $em->persist($a);$em->persist($b);$em->flush();
        return [$a,$b,$s];
    }
    public function testMarketplaceCompareAndInvalidSelection(): void
    {
        $client=self::createClient();
        $em=self::getContainer()->get(EntityManagerInterface::class);
        $repo=$em->getRepository(PlanVersion::class);
        $a=$repo->findOneBy(['code'=>'HORIZON-MOTOR-V1']);
        $b=$repo->findOneBy(['code'=>'LUMINA-MOTOR-V1']);
        $c=$repo->findOneBy(['code'=>'LUMINA-HEALTH-V1']);
        self::assertNotNull($a); self::assertNotNull($b); self::assertNotNull($c);
        $client->request('GET','/marketplace?category=motor');
        self::assertResponseIsSuccessful();
        $client->request('GET','/marketplace/compare?'.http_build_query(['plans'=>[$a->id,$b->id]]));
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Horizon Demo',$client->getResponse()->getContent());
        $client->request('GET','/marketplace/compare?'.http_build_query(['plans'=>[$a->id,$c->id]]));
        self::assertResponseRedirects('/marketplace');
    }
    public function testLeadThroughPolicyAndPrivateDocument(): void
    {
        $client=self::createClient();
        [$a,$b,$s]=$this->accounts();
        $em=self::getContainer()->get(EntityManagerInterface::class);
        $plan=$em->getRepository(PlanVersion::class)->findOneBy(['code'=>'HORIZON-MOTOR-V1']);
        self::assertNotNull($plan);$planId=$plan->id;$otherId=$b->getId();
        $client->loginUser($a);
        $crawler=$client->request('GET','/portal/crm');
        self::assertResponseIsSuccessful();
        $client->submit($crawler->selectButton('เพิ่ม Lead ตัวอย่าง')->form(['name'=>"Synthetic Lead $s",'source'=>'WEB_DEMO','interest'=>'motor']));
        self::assertResponseRedirects('/portal/crm');
        $crawler=$client->followRedirect();
        self::assertStringContainsString("Synthetic Lead $s",$client->getResponse()->getContent());
        $client->submit($crawler->selectButton('แปลงเป็นลูกค้า')->form());
        self::assertResponseRedirects();
        $crawler=$client->followRedirect();
        self::assertResponseIsSuccessful();
        $client->submit($crawler->selectButton('บันทึกกิจกรรม')->form(['note'=>'Synthetic contact note']));
        $client->followRedirect();
        self::assertStringContainsString('Synthetic contact note',$client->getResponse()->getContent());
        $crawler=$client->request('GET','/portal/catalog-quote/'.$planId);
        self::assertResponseIsSuccessful();
        $client->submit($crawler->selectButton('บันทึกใบเสนอราคา Catalog')->form());
        self::assertResponseRedirects();
        $quotePath=$client->getResponse()->headers->get('Location');
        $crawler=$client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Horizon Demo',$client->getResponse()->getContent());
        $client->submit($crawler->selectButton('ส่งงานจำลอง')->form());
        self::assertResponseRedirects('/portal');
        $em=self::getContainer()->get(EntityManagerInterface::class);
        $fresh=$em->find(Account::class,$a->getId());
        $order=$em->getRepository(SalesOrder::class)->findOneBy(['owner'=>$fresh]);
        self::assertNotNull($order); $id=$order->id;
        $crawler=$client->request('GET','/portal/orders/'.$id);
        self::assertResponseIsSuccessful();
        $client->submit($crawler->selectButton('อัปเดตสถานะงาน')->form(['status'=>'DEMO_REVIEW']));
        $crawler=$client->followRedirect();
        self::assertStringContainsString('DEMO_REVIEW',$client->getResponse()->getContent());
        $client->submit($crawler->selectButton('อัปเดตสถานะงาน')->form(['status'=>'DEMO_ACCEPTED']));
        $crawler=$client->followRedirect();
        self::assertStringContainsString('DEMO_ACCEPTED',$client->getResponse()->getContent());
        $file=sys_get_temp_dir().'/amzsure-demo-'.bin2hex(random_bytes(12)).'.pdf';
        file_put_contents($file, "%PDF-1.4\n% Synthetic test document\n%%EOF\n");
        try {
            $form=$crawler->selectButton('อัปโหลดเอกสารทดสอบ')->form();
            $form['document']->upload($file);
            $client->submit($form);
            self::assertResponseRedirects('/portal/orders/'.$id);
            $client->followRedirect();
            self::assertStringContainsString('จัดเก็บเอกสารทดสอบแล้ว',$client->getResponse()->getContent());
            $em=self::getContainer()->get(EntityManagerInterface::class);
            $document=$em->getRepository(OrderDocument::class)->findOneBy(['order'=>$id]);
            self::assertNotNull($document);$docId=$document->id;
            self::assertSame('gcm1',$document->encryptionVersion);
            self::assertSame('DEMO_CHECKED',$document->scanStatus);
            $path=self::getContainer()->get(\App\Service\PrivateDocumentStorage::class)->path($document->storageKey);
            self::assertStringNotContainsString('%PDF-',file_get_contents($path));
            $client->request('GET','/portal/documents/'.$docId.'/download');
            self::assertResponseIsSuccessful();
            self::assertResponseHeaderSame('content-type','application/pdf');
            self::assertStringContainsString('Synthetic test document',$client->getResponse()->getContent());
            self::assertStringContainsString('no-store',$client->getResponse()->headers->get('Cache-Control'));
        } finally { if(is_file($file)) unlink($file); }
        $crawler=$client->request('GET','/portal/service');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('DEMO_ISSUED',$client->getResponse()->getContent());
        $client->submit($crawler->selectButton('สร้างรายการสินไหมจำลอง')->form(['category'=>'MOTOR_DEMO','incident_date'=>(new \DateTimeImmutable('today'))->format('Y-m-d'),'note'=>'Synthetic event']));
        $crawler=$client->followRedirect();
        self::assertStringContainsString('DEMO_OPEN',$client->getResponse()->getContent());
        $client->submit($crawler->selectButton('อัปเดตสินไหม')->form(['status'=>'DEMO_REVIEW']));
        $crawler=$client->followRedirect();
        self::assertStringContainsString('DEMO_REVIEW',$client->getResponse()->getContent());
        $client->submit($crawler->selectButton('อัปเดตต่ออายุ')->form(['status'=>'CONTACTED']));
        $client->followRedirect();
        self::assertStringContainsString('CONTACTED',$client->getResponse()->getContent());
        $em=self::getContainer()->get(EntityManagerInterface::class);
        $client->loginUser($em->find(Account::class,$otherId));
        foreach ([$quotePath,'/portal/orders/'.$id,'/portal/documents/'.$docId.'/download'] as $url) {
            $client->request('GET',$url);self::assertResponseStatusCodeSame(404);
        }
    }
    public function testAdminCatalogAndHistoricalQuoteSnapshot(): void
    {
        $client=self::createClient();
        $em=self::getContainer()->get(EntityManagerInterface::class);
        $s=strtoupper(bin2hex(random_bytes(5)));
        $admin=new Account("catalog-$s@example.test",'Catalog Demo Admin',['ROLE_ADMIN']);
        $admin->setPassword('browserkit-login-only');
        $em->persist($admin);
        $customer=new Customer($admin,'Synthetic Catalog Customer','motor');
        $em->persist($customer);$em->flush();
        $customerId=$customer->id;
        $client->loginUser($admin);
        $crawler=$client->request('GET','/admin/catalog');
        self::assertResponseIsSuccessful();
        $client->submit($crawler->selectButton('เพิ่มบริษัท')->form(['code'=>'TEST-'.$s,'name'=>'Synthetic Insurer '.$s]));
        self::assertResponseRedirects('/admin/catalog');
        $crawler=$client->followRedirect();
        $em=self::getContainer()->get(EntityManagerInterface::class);
        $insurer=$em->getRepository(Insurer::class)->findOneBy(['code'=>'TEST-'.$s]);
        self::assertNotNull($insurer);
        $client->submit($crawler->selectButton('เพิ่มผลิตภัณฑ์')->form(['insurer_id'=>(string)$insurer->id,'code'=>'PRODUCT-'.$s,'name'=>'Synthetic Product '.$s,'category'=>'motor','description'=>'Synthetic test']));
        self::assertResponseRedirects('/admin/catalog');
        $crawler=$client->followRedirect();
        $em=self::getContainer()->get(EntityManagerInterface::class);
        $product=$em->getRepository(InsuranceProduct::class)->findOneBy(['code'=>'PRODUCT-'.$s]);
        self::assertNotNull($product);
        $client->submit($crawler->selectButton('สร้างแผน')->form(['product_id'=>(string)$product->id,'code'=>'PLAN-'.$s,'name'=>'Synthetic Plan '.$s,'version'=>'1','premium'=>'1234.50','coverage'=>'100000','terms'=>'Synthetic terms']));
        self::assertResponseRedirects('/admin/catalog');
        $client->followRedirect();
        $em=self::getContainer()->get(EntityManagerInterface::class);
        $plan=$em->getRepository(PlanVersion::class)->findOneBy(['code'=>'PLAN-'.$s]);
        self::assertNotNull($plan);$planId=$plan->id;
        self::assertSame(123450,$plan->premiumSatang);
        $crawler=$client->request('GET','/portal/catalog-quote/'.$planId);
        $client->submit($crawler->selectButton('บันทึกใบเสนอราคา Catalog')->form(['customer_id'=>(string)$customerId]));
        self::assertResponseRedirects();
        $quotePath=$client->getResponse()->headers->get('Location');
        $client->followRedirect();
        self::assertStringContainsString('1,234.50',$client->getResponse()->getContent());
        // Retiring the quoted version hides it from public sales but retains the quote snapshot.
        $crawler=$client->request('GET','/admin/catalog');
        $form=$crawler->filter('form[action="/admin/catalog/plan/'.$planId.'/toggle"]')->form();
        $client->submit($form);self::assertResponseRedirects('/admin/catalog');
        $client->request('GET','/portal/catalog-quote/'.$planId);
        self::assertResponseStatusCodeSame(404);
        $client->request('GET',$quotePath);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('1,234.50',$client->getResponse()->getContent());
        self::assertStringContainsString('Synthetic terms',$client->getResponse()->getContent());
    }
    public function testCurrencyParsing(): void
    {
        self::assertSame(123450,InsuranceGateway::parseBaht('1234.50'));
        self::expectException(\InvalidArgumentException::class);
        InsuranceGateway::parseBaht('12.345');
    }
}
