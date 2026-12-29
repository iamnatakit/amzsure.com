<?php
declare(strict_types=1);
namespace App\Tests;
use App\Entity\{Account,Customer,PlanVersion,Policy,ProviderSubmission,ProviderWebhookEvent,Quotation,QuoteDetail,SalesOrder};
use App\Service\Insurance\{SandboxIntegration,LocalMotorSandboxAdapter};
use App\Service\SalesWorkflow;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class Phase7ProviderSandboxTest extends WebTestCase
{
    private function account(EntityManagerInterface $em,string $role): Account
    {
        $a=new Account('p7-'.bin2hex(random_bytes(8)).'@example.test','Sandbox '.$role,[$role]);$a->setPassword('browserkit-test-only');$em->persist($a);$em->flush();return $a;
    }
    private function order(EntityManagerInterface $em,Account $owner,string $code='HORIZON-MOTOR-V1'): SalesOrder
    {
        $p=$em->getRepository(PlanVersion::class)->findOneBy(['code'=>$code]);self::assertNotNull($p);
        $c=new Customer($owner,'Synthetic Sandbox Customer',$p->product->category);$em->persist($c);
        $q=new Quotation($owner,$c,$p->product->category,$p->name,$p->premiumSatang);$em->persist($q);$em->flush();
        $em->persist(new QuoteDetail($q,$p));$em->flush();
        self::getContainer()->get(SalesWorkflow::class)->submit($q,$owner);
        return $em->getRepository(SalesOrder::class)->findOneBy(['quotation'=>$q]);
    }
    public function testRetryExhaustionIdempotencyAndReconciliation(): void
    {
        self::bootKernel();
        $em=self::getContainer()->get(EntityManagerInterface::class);$svc=self::getContainer()->get(SandboxIntegration::class);
        $agent=$this->account($em,'ROLE_AGENT');$admin=$this->account($em,'ROLE_ADMIN');
        $o=$this->order($em,$agent);$s=$svc->queue($o,'TIMEOUT_ONCE',$agent);$key=$s->idempotencyKey;
        self::assertSame($s->id,$svc->queue($o,'TIMEOUT_ONCE',$agent)->id);
        try{$svc->queue($o,'SUCCESS',$agent);self::fail('Scenario conflict accepted');}catch(\DomainException){}
        $bad=$svc->queue($this->order($em,$agent,'LUMINA-MOTOR-V1'),'UNAVAILABLE',$agent);
        $reject=$svc->queue($this->order($em,$agent,'ATLAS-MOTOR-V1'),'REJECT',$agent);
        $health=$this->order($em,$agent,'HORIZON-HEALTH-V1');
        try{$svc->queue($health,'SUCCESS',$agent);self::fail('Unsupported product accepted');}catch(\DomainException){}
        $svc->dispatch(100);
        self::assertSame('RETRY_WAIT',$s->status);self::assertSame(1,$s->attempts);self::assertNull($s->providerReference);
        self::assertSame('RETRY_WAIT',$bad->status);self::assertSame('AWAITING_WEBHOOK',$reject->status);
        $svc->dispatch(100);self::assertSame(1,$s->attempts); // not due
        $s->nextAttemptAt=$bad->nextAttemptAt=new \DateTimeImmutable('-1 minute');$em->flush();
        $svc->dispatch(100);self::assertSame('AWAITING_WEBHOOK',$s->status);self::assertSame(2,$s->attempts);self::assertSame($key,$s->idempotencyKey);
        $adapter=self::getContainer()->get(LocalMotorSandboxAdapter::class);
        self::assertSame($s->providerReference,$adapter->submit($s->providerCode,$s->planCode,$s->premiumSatang,$key,'TIMEOUT_ONCE',3)['reference']);
        self::assertSame('RETRY_WAIT',$bad->status);$bad->nextAttemptAt=new \DateTimeImmutable('-1 minute');$em->flush();$svc->dispatch(100);
        self::assertSame('FAILED',$bad->status);self::assertSame(3,$bad->attempts);self::assertNull($bad->nextAttemptAt);
        $svc->dispatch(100);self::assertSame(3,$bad->attempts);
        self::assertSame('RECOVERED',$svc->reconcile($s,$admin));self::assertSame('ACCEPTED',$s->status);self::assertSame('MATCH',$svc->reconcile($s,$admin));
        self::assertSame('RECOVERED',$svc->reconcile($reject,$admin));self::assertSame('REJECTED',$reject->status);
        self::assertSame('DEMO_SUBMITTED',$o->status);self::assertSame('DEMO_PENDING',$em->getRepository(Policy::class)->findOneBy(['quotation'=>$o->quotation])->status);
    }
    public function testSignedWebhookReplayConflictAndAccess(): void
    {
        $secret=bin2hex(random_bytes(32));$oldEnv=$_ENV['APP_SANDBOX_WEBHOOK_SECRET']??null;$oldServer=$_SERVER['APP_SANDBOX_WEBHOOK_SECRET']??null;
        $_ENV['APP_SANDBOX_WEBHOOK_SECRET']=$_SERVER['APP_SANDBOX_WEBHOOK_SECRET']=$secret;
        try{
            $client=self::createClient();$em=self::getContainer()->get(EntityManagerInterface::class);$svc=self::getContainer()->get(SandboxIntegration::class);
            $a=$this->account($em,'ROLE_AGENT');$other=$this->account($em,'ROLE_AGENT');$viewer=$this->account($em,'ROLE_VIEWER');$admin=$this->account($em,'ROLE_ADMIN');
            $order=$this->order($em,$a);$orderId=$order->id;$aId=$a->getId();$otherId=$other->getId();$viewerId=$viewer->getId();$adminId=$admin->getId();
            $s=$svc->queue($order,'SUCCESS',$a);$conflict=$svc->queue($this->order($em,$a,'LUMINA-MOTOR-V1'),'SUCCESS',$a);$svc->dispatch(100);
            $body=$svc->eventBody($s);$id=$s->id;$ref=$s->providerReference;$conflictId=$conflict->id;
            $contradict=json_decode($svc->eventBody($conflict),true);$contradict['status']='REJECTED';$contradict=json_encode($contradict,JSON_THROW_ON_ERROR);
            $timestamp=(string)time();$sign=fn(string $b,string $t)=>hash_hmac('sha256',$t.'.'.$b,$secret);
            $send=function(string $raw,string $ts,string $signature)use($client){$client->request('POST','/webhooks/sandbox/insurance',[],[],['CONTENT_TYPE'=>'application/json','HTTP_X_SANDBOX_TIMESTAMP'=>$ts,'HTTP_X_SANDBOX_SIGNATURE'=>$signature],$raw);};
            $send($body,$timestamp,str_repeat('0',64));self::assertResponseStatusCodeSame(401);
            $stale=(string)(time()-600);$send($body,$stale,$sign($body,$stale));self::assertResponseStatusCodeSame(401);
            $send($body,$timestamp,$sign($body,$timestamp));self::assertResponseIsSuccessful();self::assertSame('APPLIED',json_decode($client->getResponse()->getContent(),true)['status']);
            $send($body,$timestamp,$sign($body,$timestamp));self::assertResponseIsSuccessful();self::assertSame('DUPLICATE',json_decode($client->getResponse()->getContent(),true)['status']);
            $mutated=json_decode($body,true);$mutated['status']='REJECTED';$mutated=json_encode($mutated,JSON_THROW_ON_ERROR);
            $send($mutated,$timestamp,$sign($mutated,$timestamp));self::assertResponseStatusCodeSame(409);
            $send($contradict,$timestamp,$sign($contradict,$timestamp));self::assertResponseIsSuccessful();
            $em=self::getContainer()->get(EntityManagerInterface::class);$s=$em->find(ProviderSubmission::class,$id);
            self::assertSame('ACCEPTED',$s->status);self::assertSame(1,$em->getRepository(ProviderWebhookEvent::class)->count(['submission'=>$s]));
            $wrong=$em->find(ProviderSubmission::class,$conflictId);
            self::assertSame('MISMATCH',self::getContainer()->get(SandboxIntegration::class)->reconcile($wrong,$em->find(Account::class,$adminId)));self::assertSame('REJECTED',$wrong->status);
            $client->loginUser($em->find(Account::class,$aId));$client->request('GET','/portal/provider-sandbox');self::assertResponseIsSuccessful();
            self::assertStringContainsString($ref,$client->getResponse()->getContent());
            $client->request('POST','/admin/provider-sandbox/dispatch');self::assertResponseStatusCodeSame(403);
            $em=self::getContainer()->get(EntityManagerInterface::class);$client->loginUser($em->find(Account::class,$otherId));
            $crawler=$client->request('GET','/portal/provider-sandbox');self::assertResponseIsSuccessful();self::assertStringNotContainsString($ref,$client->getResponse()->getContent());
            $token=$crawler->filter('form[action="/portal/provider-sandbox/queue"] input[name="_token"]')->attr('value');
            $client->request('POST','/portal/provider-sandbox/queue',['_token'=>$token,'order_id'=>$orderId,'scenario'=>'SUCCESS']);self::assertResponseStatusCodeSame(404);
            $client->request('POST','/portal/provider-sandbox/queue',['_token'=>'bad','order_id'=>$orderId,'scenario'=>'SUCCESS']);self::assertResponseStatusCodeSame(403);
            $em=self::getContainer()->get(EntityManagerInterface::class);$client->loginUser($em->find(Account::class,$viewerId));
            $client->request('POST','/portal/provider-sandbox/queue');self::assertResponseStatusCodeSame(403);
        }finally{
            if($oldEnv===null)unset($_ENV['APP_SANDBOX_WEBHOOK_SECRET']);else $_ENV['APP_SANDBOX_WEBHOOK_SECRET']=$oldEnv;
            if($oldServer===null)unset($_SERVER['APP_SANDBOX_WEBHOOK_SECRET']);else $_SERVER['APP_SANDBOX_WEBHOOK_SECRET']=$oldServer;
        }
    }
}
