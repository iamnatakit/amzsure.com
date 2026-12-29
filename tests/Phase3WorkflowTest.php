<?php
declare(strict_types=1);
namespace App\Tests;
use App\Entity\{Account,AgentTeam,AgentProfile,RecruitApplication,Customer,Quotation,SalesOrder,Promotion,PaymentPlan,PaymentInstallment,FinanceJournal,WalletPayout};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class Phase3WorkflowTest extends WebTestCase
{
    private function user(string $name,string $role): Account {
        $a=new Account(strtolower(str_replace(' ','-',$name)).'-'.bin2hex(random_bytes(5)).'@example.test',$name,[$role]);
        $a->setPassword('browserkit-test-only');self::getContainer()->get(EntityManagerInterface::class)->persist($a);return $a;
    }
    private function em(): EntityManagerInterface {return self::getContainer()->get(EntityManagerInterface::class);}
    private function login($client,int $id): void {$client->loginUser($this->em()->find(Account::class,$id));}
    public function testTeamProfileReferralAndRecruitment(): void
    {
        $client=self::createClient();$tag=strtoupper(bin2hex(random_bytes(5)));
        $admin=$this->user('Network Admin','ROLE_ADMIN');$manager=$this->user('Team Manager','ROLE_MANAGER');$agent=$this->user('Team Agent '.$tag,'ROLE_AGENT');$other=$this->user('Outside Agent','ROLE_AGENT');
        $this->em()->flush();$adminId=$admin->getId();$managerId=$manager->getId();$agentId=$agent->getId();$otherId=$other->getId();
        $this->login($client,$adminId);$crawler=$client->request('GET','/admin/network');self::assertResponseIsSuccessful();
        $client->submit($crawler->selectButton('สร้างทีมจำลอง')->form(['code'=>'TEAM-'.$tag,'name'=>'Synthetic Team '.$tag,'manager_id'=>(string)$managerId]));
        self::assertResponseRedirects('/admin/network');$crawler=$client->followRedirect();
        $team=$this->em()->getRepository(AgentTeam::class)->findOneBy(['code'=>'TEAM-'.$tag]);self::assertNotNull($team);$teamId=$team->id;
        $client->submit($crawler->selectButton('บันทึกโปรไฟล์ตัวแทน')->form(['account_id'=>(string)$agentId,'team_id'=>(string)$teamId,'rate_bps'=>'500']));
        self::assertResponseRedirects('/admin/network');$client->followRedirect();
        $profile=$this->em()->getRepository(AgentProfile::class)->findOneBy(['owner'=>$agentId]);self::assertNotNull($profile);$ref=$profile->referralCode;
        self::assertSame(500,$profile->rateBps);
        $this->login($client,$agentId);$crawler=$client->request('GET','/portal/agents');self::assertResponseIsSuccessful();self::assertStringContainsString($ref,$client->getResponse()->getContent());
        $client->submit($crawler->selectButton('ส่งใบสมัครจำลอง')->form(['name'=>'Synthetic Candidate '.$tag,'source'=>'REFERRAL_DEMO','referral'=>$ref]));
        self::assertResponseRedirects('/portal/agents');$client->followRedirect();
        $application=$this->em()->getRepository(RecruitApplication::class)->findOneBy(['owner'=>$agentId]);self::assertNotNull($application);$appId=$application->id;self::assertSame($ref,$application->referralCode);
        $client->request('GET','/admin/network');self::assertResponseStatusCodeSame(403);
        $this->login($client,$adminId);$crawler=$client->request('GET','/admin/network');
        $selector='form[action="/admin/network/applications/'.$appId.'/state"]';
        $client->submit($crawler->filter($selector)->form(['status'=>'REVIEW']));$crawler=$client->followRedirect();
        $client->submit($crawler->filter($selector)->form(['status'=>'APPROVED_DEMO']));$client->followRedirect();
        self::assertSame('APPROVED_DEMO',$this->em()->find(RecruitApplication::class,$appId)->status);
        $this->login($client,$managerId);$client->request('GET','/portal/agents');self::assertResponseIsSuccessful();
        self::assertStringContainsString('Team Agent '.$tag,$client->getResponse()->getContent());
        self::assertStringNotContainsString('Synthetic Candidate '.$tag,$client->getResponse()->getContent());
        $this->login($client,$otherId);$client->request('GET','/portal/agents');self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Team Agent '.$tag,$client->getResponse()->getContent());
    }
    public function testPaymentInstallmentCommissionWalletAndLedger(): void
    {
        $client=self::createClient();$tag=strtoupper(bin2hex(random_bytes(5)));
        $admin=$this->user('Finance Admin','ROLE_ADMIN');$agent=$this->user('Finance Agent '.$tag,'ROLE_AGENT');$other=$this->user('Foreign Agent','ROLE_AGENT');
        $em=$this->em();$profile=new AgentProfile($agent,null,500);$em->persist($profile);
        $customer=new Customer($agent,'Synthetic Finance '.$tag,'motor');$em->persist($customer);
        $quote=new Quotation($agent,$customer,'motor','test',100001);$quote->status='DEMO_SUBMITTED';$em->persist($quote);
        $order=new SalesOrder($quote);$order->transition('DEMO_REVIEW');$order->transition('DEMO_ACCEPTED');$em->persist($order);
        $em->flush();$adminId=$admin->getId();$agentId=$agent->getId();$otherId=$other->getId();$orderId=$order->id;$profileId=$profile->id;
        $this->login($client,$adminId);$crawler=$client->request('GET','/admin/promotions');self::assertResponseIsSuccessful();
        $client->submit($crawler->selectButton('สร้างโปรโมชั่นจำลอง')->form(['code'=>'PROMO-'.$tag,'name'=>'Synthetic Promo','discount_bps'=>'1000','starts'=>(new \DateTimeImmutable('-1 day'))->format('Y-m-d'),'ends'=>(new \DateTimeImmutable('+2 days'))->format('Y-m-d')]));
        self::assertResponseRedirects('/admin/promotions');$client->followRedirect();
        $promo=$this->em()->getRepository(Promotion::class)->findOneBy(['code'=>'PROMO-'.$tag]);self::assertNotNull($promo);$promoId=$promo->id;
        $this->login($client,$agentId);$crawler=$client->request('GET','/portal/finance');self::assertResponseIsSuccessful();
        $form=$crawler->selectButton('สร้างแผนชำระ')->form(['order_id'=>(string)$orderId,'count'=>'3','promotion_id'=>(string)$promoId]);
        $client->submit($form);self::assertResponseRedirects('/portal/finance');$client->followRedirect();
        $plan=$this->em()->getRepository(PaymentPlan::class)->findOneBy(['order'=>$orderId]);self::assertNotNull($plan);$planId=$plan->id;
        self::assertSame(10000,$plan->discountSatang);self::assertSame(90001,$plan->netSatang);self::assertSame(4500,$plan->commissionSatang);
        $items=$this->em()->getRepository(PaymentInstallment::class)->findBy(['plan'=>$planId],['sequenceNo'=>'ASC']);
        self::assertSame([30001,30000,30000],array_map(fn($i)=>$i->amountSatang,$items));$ids=array_map(fn($i)=>$i->id,$items);
        $client->submit($form);self::assertResponseRedirects('/portal/finance');$client->followRedirect();
        self::assertSame(1,$this->em()->getRepository(PaymentPlan::class)->count(['order'=>$orderId]));
        $client->request('POST','/portal/finance/installments/'.$ids[0].'/settle');self::assertResponseStatusCodeSame(403);
        $this->login($client,$otherId);$crawler=$client->request('GET','/portal/finance');self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('DEMO-PAY-'.$planId,$client->getResponse()->getContent());
        $token=$crawler->filter('form[action="/portal/finance/plans"] input[name="_token"]')->attr('value');
        $client->request('POST','/portal/finance/plans',['_token'=>$token,'order_id'=>$orderId,'count'=>1,'promotion_id'=>0]);self::assertResponseStatusCodeSame(404);
        $this->login($client,$adminId);
        $crawler=$client->request('GET','/admin/promotions');$client->submit($crawler->filter('form[action="/admin/promotions/'.$promoId.'/toggle"]')->form());
        self::assertResponseRedirects('/admin/promotions');
        $crawler=$client->request('GET','/portal/finance');self::assertResponseIsSuccessful();
        foreach($ids as $idx=>$id){
            $form=$crawler->filter('form[action="/portal/finance/installments/'.$id.'/settle"]')->form();
            $client->submit($form);self::assertResponseRedirects('/portal/finance');$crawler=$client->followRedirect();
            if($idx===0){$client->submit($form);self::assertResponseRedirects('/portal/finance');$crawler=$client->followRedirect();}
            self::assertSame($idx===2?4500:0,$this->em()->find(AgentProfile::class,$profileId)->walletSatang);
        }
        $plan=$this->em()->find(PaymentPlan::class,$planId);self::assertSame('DEMO_PAID',$plan->status);self::assertSame(90001,$plan->paidSatang);
        self::assertSame(3,$this->em()->getRepository(FinanceJournal::class)->count(['owner'=>$agentId,'eventType'=>'DEMO_RECEIPT']));
        self::assertSame(1,$this->em()->getRepository(FinanceJournal::class)->count(['owner'=>$agentId,'eventType'=>'DEMO_COMMISSION']));
        $this->login($client,$agentId);$crawler=$client->request('GET','/portal/finance');self::assertStringContainsString('DEMO RECONCILED',$client->getResponse()->getContent());
        $client->submit($crawler->selectButton('ขอเบิกจำลอง')->form(['amount'=>'99.00']));$crawler=$client->followRedirect();
        self::assertSame(0,$this->em()->getRepository(WalletPayout::class)->count(['owner'=>$agentId]));
        $client->submit($crawler->selectButton('ขอเบิกจำลอง')->form(['amount'=>'20.01']));$client->followRedirect();
        $payout=$this->em()->getRepository(WalletPayout::class)->findOneBy(['owner'=>$agentId]);self::assertNotNull($payout);$payoutId=$payout->id;
        $this->login($client,$adminId);$crawler=$client->request('GET','/portal/finance');
        $form=$crawler->filter('form[action="/portal/finance/payouts/'.$payoutId.'/decide"]')->form(['decision'=>'approve']);
        $client->submit($form);$client->followRedirect();$client->submit($form);$client->followRedirect();
        self::assertSame('DEMO_PAID',$this->em()->find(WalletPayout::class,$payoutId)->status);self::assertSame(2499,$this->em()->find(AgentProfile::class,$profileId)->walletSatang);
        self::assertSame(1,$this->em()->getRepository(FinanceJournal::class)->count(['owner'=>$agentId,'eventType'=>'DEMO_PAYOUT']));
        $this->login($client,$agentId);$client->request('GET','/portal/finance');self::assertStringContainsString('DEMO RECONCILED',$client->getResponse()->getContent());
        $client->request('GET','/portal/finance/ledger.csv');self::assertResponseIsSuccessful();self::assertResponseHeaderSame('content-disposition','attachment; filename="demo-ledger.csv"');
    }
}
