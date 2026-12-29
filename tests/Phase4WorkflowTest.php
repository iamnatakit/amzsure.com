<?php
declare(strict_types=1);
namespace App\Tests;
use App\Entity\{Account,Customer,Lead,LearningCourse,LearningLesson,LearningEnrollment,LessonCompletion,SeminarEvent,SeminarRegistration,MarketingTemplate,MarketingCampaign,ChannelMessage,ContactPreference,ConsentEvent,PrivacyRequest,AiRun,LeadQualification};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class Phase4WorkflowTest extends WebTestCase
{
    private function em(): EntityManagerInterface {return self::getContainer()->get(EntityManagerInterface::class);}
    private function account(string $name,string $role): Account {
        $a=new Account('phase4-'.bin2hex(random_bytes(8)).'@example.test',$name,[$role]);$a->setPassword('browserkit-test-only');$this->em()->persist($a);return $a;
    }
    private function login($client,int $id): void {$client->loginUser($this->em()->find(Account::class,$id));}
    public function testLearningProgressAndSeminarCapacity(): void
    {
        $client=self::createClient();$tag=strtoupper(bin2hex(random_bytes(5)));$admin=$this->account('Academy Admin','ROLE_ADMIN');$agent=$this->account('Academy Agent','ROLE_AGENT');$other=$this->account('Other Learning Agent','ROLE_AGENT');
        $this->em()->flush();$aid=$admin->getId();$uid=$agent->getId();$oid=$other->getId();
        $this->login($client,$aid);$crawler=$client->request('GET','/admin/learning');self::assertResponseIsSuccessful();
        $client->submit($crawler->selectButton('สร้างหลักสูตร')->form(['code'=>'COURSE-'.$tag,'title'=>'Synthetic Course '.$tag,'description'=>'Training exercise only']));self::assertResponseRedirects('/admin/learning');$crawler=$client->followRedirect();
        $course=$this->em()->getRepository(LearningCourse::class)->findOneBy(['code'=>'COURSE-'.$tag]);self::assertNotNull($course);$cid=$course->id;
        for($i=1;$i<=2;$i++){$client->submit($crawler->selectButton('เพิ่มบทเรียน')->form(['course_id'=>(string)$cid,'title'=>'Lesson '.$i,'position'=>(string)$i,'content'=>'Synthetic lesson content '.$i]));$crawler=$client->followRedirect();}
        $client->submit($crawler->filter('form[action="/admin/learning/courses/'.$cid.'/publish"]')->form());self::assertResponseRedirects('/admin/learning');$crawler=$client->followRedirect();
        self::assertSame('PUBLISHED',$this->em()->find(LearningCourse::class,$cid)->status);
        $client->submit($crawler->selectButton('สร้างสัมมนา')->form(['title'=>'Synthetic Seminar '.$tag,'venue'=>'Demo venue','starts'=>(new \DateTimeImmutable('+2 days'))->format('Y-m-d\TH:i'),'capacity'=>'1','description'=>'Synthetic event']));
        $client->followRedirect();$event=$this->em()->getRepository(SeminarEvent::class)->findOneBy(['title'=>'Synthetic Seminar '.$tag]);self::assertNotNull($event);$eid=$event->id;
        $this->login($client,$uid);$crawler=$client->request('GET','/portal/learning/courses/'.$cid);self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Synthetic lesson content 1',$client->getResponse()->getContent());
        $client->submit($crawler->selectButton('เริ่มเรียนหลักสูตรจำลอง')->form());$crawler=$client->followRedirect();
        self::assertStringContainsString('Synthetic lesson content 1',$client->getResponse()->getContent());
        $lessons=$this->em()->getRepository(LearningLesson::class)->findBy(['course'=>$cid],['position'=>'ASC']);self::assertCount(2,$lessons);$lids=array_map(fn($l)=>$l->id,$lessons);
        foreach($lids as $i=>$lid){$form=$crawler->filter('form[action="/portal/learning/lessons/'.$lid.'/complete"]')->form();$client->submit($form);$crawler=$client->followRedirect();if($i===0){$client->submit($form);$crawler=$client->followRedirect();}}
        $e=$this->em()->getRepository(LearningEnrollment::class)->findOneBy(['owner'=>$uid,'course'=>$cid]);self::assertSame('COMPLETED',$e->status);self::assertSame(2,$e->completedCount);self::assertSame(2,$this->em()->getRepository(LessonCompletion::class)->count(['enrollment'=>$e]));
        $this->login($client,$oid);$otherCrawler=$client->request('GET','/portal/learning');
        $otherToken=$otherCrawler->filter('form[action="/portal/learning/seminars/'.$eid.'/register"] input[name="_token"]')->attr('value');
        $this->login($client,$uid);
        $crawler=$client->request('GET','/portal/learning');$form=$crawler->filter('form[action="/portal/learning/seminars/'.$eid.'/register"]')->form();
        $client->submit($form);$client->followRedirect();$client->submit($form);$client->followRedirect();
        self::assertSame(1,$this->em()->find(SeminarEvent::class,$eid)->registeredCount);
        $reg=$this->em()->getRepository(SeminarRegistration::class)->findOneBy(['owner'=>$uid,'event'=>$eid]);self::assertNotNull($reg);$rid=$reg->id;
        $this->login($client,$oid);$client->request('POST','/portal/learning/seminars/'.$eid.'/register',['_token'=>$otherToken]);self::assertResponseRedirects('/portal/learning');$client->followRedirect();
        self::assertSame(1,$this->em()->find(SeminarEvent::class,$eid)->registeredCount);self::assertSame(0,$this->em()->getRepository(SeminarRegistration::class)->count(['owner'=>$oid,'event'=>$eid]));
        $client->request('GET','/portal/learning/courses/'.$cid);self::assertStringNotContainsString('Synthetic lesson content 1',$client->getResponse()->getContent());
        $client->request('GET','/admin/learning');self::assertResponseStatusCodeSame(403);
        $this->login($client,$aid);$crawler=$client->request('GET','/admin/learning');
        $client->submit($crawler->filter('form[action="/admin/learning/seminars/registrations/'.$rid.'/checkin"]')->form());$client->followRedirect();
        self::assertSame('DEMO_CHECKED_IN',$this->em()->find(SeminarRegistration::class,$rid)->status);
    }
    public function testMarketingConsentAutomationAndPrivacyRequests(): void
    {
        $client=self::createClient();$tag=strtoupper(bin2hex(random_bytes(5)));$admin=$this->account('Marketing Admin','ROLE_ADMIN');$agent=$this->account('Marketing Agent','ROLE_AGENT');$other=$this->account('Other Marketing Agent','ROLE_AGENT');
        $customer=new Customer($agent,'Synthetic Marketing '.$tag,'motor');$this->em()->persist($customer);$this->em()->flush();$aid=$admin->getId();$uid=$agent->getId();$oid=$other->getId();$cid=$customer->id;
        $this->login($client,$uid);$crawler=$client->request('GET','/portal/marketing');self::assertResponseIsSuccessful();
        $client->submit($crawler->selectButton('สร้างเทมเพลต')->form(['title'=>'Template '.$tag,'channel'=>'EMAIL','subject'=>'Synthetic Subject','body'=>'Synthetic message only']));$crawler=$client->followRedirect();
        $template=$this->em()->getRepository(MarketingTemplate::class)->findOneBy(['title'=>'Template '.$tag]);self::assertNotNull($template);$tid=$template->id;
        $campaignIds=[];
        foreach(['MANUAL','CONSENT_GRANTED','INBOUND_REPLY'] as $trigger){
            $client->submit($crawler->selectButton('สร้างแคมเปญ Draft')->form(['template_id'=>(string)$tid,'name'=>$trigger.' '.$tag,'trigger'=>$trigger,'delay'=>'0']));$crawler=$client->followRedirect();
            $c=$this->em()->getRepository(MarketingCampaign::class)->findOneBy(['name'=>$trigger.' '.$tag]);self::assertNotNull($c);$campaignIds[$trigger]=$c->id;
        }
        $this->login($client,$aid);$crawler=$client->request('GET','/portal/marketing');
        foreach($campaignIds as $id){$client->submit($crawler->filter('form[action="/admin/marketing/campaigns/'.$id.'/state"]')->form(['status'=>'ACTIVE']));$crawler=$client->followRedirect();}
        $this->login($client,$uid);$crawler=$client->request('GET','/portal/marketing');
        $manual=$crawler->selectButton('ตั้งคิวจำลอง')->form(['customer_id'=>(string)$cid,'campaign_id'=>(string)$campaignIds['MANUAL']]);
        $client->submit($manual);$client->followRedirect();
        self::assertSame(0,$this->em()->getRepository(ChannelMessage::class)->count(['customer'=>$cid,'direction'=>'OUTBOUND']));
        $crawler=$client->request('GET','/portal/privacy');self::assertResponseIsSuccessful();
        $consent=$crawler->selectButton('บันทึกสิทธิจำลอง')->form(['customer_id'=>(string)$cid,'channel'=>'EMAIL','consent'=>'GRANTED','dnc'=>'0']);
        $client->submit($consent);$client->followRedirect();$client->submit($consent);$client->followRedirect();
        self::assertSame(1,$this->em()->getRepository(ChannelMessage::class)->count(['customer'=>$cid,'status'=>'QUEUED']));
        self::assertSame(2,$this->em()->getRepository(ConsentEvent::class)->count(['customer'=>$cid]));
        $crawler=$client->request('GET','/portal/marketing');$manual=$crawler->selectButton('ตั้งคิวจำลอง')->form(['customer_id'=>(string)$cid,'campaign_id'=>(string)$campaignIds['MANUAL']]);
        $client->submit($manual);$client->followRedirect();$client->submit($manual);$crawler=$client->followRedirect();
        $client->submit($crawler->selectButton('บันทึกข้อความเข้า')->form(['customer_id'=>(string)$cid,'channel'=>'EMAIL','body'=>'Synthetic incoming']));$client->followRedirect();
        self::assertSame(3,$this->em()->getRepository(ChannelMessage::class)->count(['customer'=>$cid,'status'=>'QUEUED']));
        $client->request('POST','/admin/marketing/dispatch');self::assertResponseStatusCodeSame(403);
        $this->login($client,$aid);$crawler=$client->request('GET','/portal/marketing');$dispatch=$crawler->selectButton('ประมวลผลคิวจำลอง')->form();
        $client->submit($dispatch);$client->followRedirect();$client->submit($dispatch);$client->followRedirect();
        self::assertSame(3,$this->em()->getRepository(ChannelMessage::class)->count(['customer'=>$cid,'status'=>'DEMO_SENT']));
        $this->login($client,$uid);$crawler=$client->request('GET','/portal/marketing');
        $client->submit($crawler->selectButton('บันทึกข้อความเข้า')->form(['customer_id'=>(string)$cid,'channel'=>'EMAIL','body'=>'Second synthetic inbound']));$client->followRedirect();
        self::assertSame(1,$this->em()->getRepository(ChannelMessage::class)->count(['customer'=>$cid,'status'=>'QUEUED']));
        $crawler=$client->request('GET','/portal/privacy');
        $client->submit($crawler->selectButton('สร้างคำขอจำลอง')->form(['customer_id'=>(string)$cid,'kind'=>'WITHDRAW']));$crawler=$client->followRedirect();
        self::assertTrue($this->em()->getRepository(ContactPreference::class)->findOneBy(['customer'=>$cid,'channel'=>'ALL'])->dnc);
        self::assertSame(1,$this->em()->getRepository(ChannelMessage::class)->count(['customer'=>$cid,'status'=>'SUPPRESSED']));
        $client->submit($crawler->selectButton('สร้างคำขอจำลอง')->form(['customer_id'=>(string)$cid,'kind'=>'ERASE']));$client->followRedirect();
        $request=$this->em()->getRepository(PrivacyRequest::class)->findOneBy(['customer'=>$cid,'kind'=>'ERASE']);self::assertNotNull($request);$rid=$request->id;
        $this->login($client,$aid);$crawler=$client->request('GET','/portal/privacy');
        $f='form[action="/admin/privacy/requests/'.$rid.'/state"]';
        $client->submit($crawler->filter($f)->form(['status'=>'REVIEW']));$crawler=$client->followRedirect();$client->submit($crawler->filter($f)->form(['status'=>'DEMO_CLOSED']));$client->followRedirect();
        self::assertSame('DEMO_CLOSED',$this->em()->find(PrivacyRequest::class,$rid)->status);
        $crawler=$client->request('GET','/portal/marketing');$client->submit($crawler->selectButton('ประมวลผลคิวจำลอง')->form());$client->followRedirect();
        self::assertSame(3,$this->em()->getRepository(ChannelMessage::class)->count(['customer'=>$cid,'status'=>'DEMO_SENT']));
        $this->login($client,$oid);$crawler=$client->request('GET','/portal/privacy');self::assertStringNotContainsString('Synthetic Marketing '.$tag,$client->getResponse()->getContent());
        $token=$crawler->filter('form[action="/portal/privacy/preferences"] input[name="_token"]')->attr('value');
        $client->request('POST','/portal/privacy/preferences',['_token'=>$token,'customer_id'=>$cid,'channel'=>'EMAIL','consent'=>'GRANTED','dnc'=>'0']);self::assertResponseStatusCodeSame(404);
    }
    public function testDispatcherRechecksPausedConsentAndFutureSchedule(): void
    {
        $client=self::createClient();$admin=$this->account('Queue Admin','ROLE_ADMIN');$agent=$this->account('Queue Agent','ROLE_AGENT');
        $c=new Customer($agent,'Synthetic Queue Customer','motor');$em=$this->em();$em->persist($c);
        $pref=new ContactPreference($c,'EMAIL');$pref->consent='GRANTED';$pref->dnc=false;$em->persist($pref);
        $email=new MarketingTemplate($agent,'EMAIL','Synthetic Mail','Subject','Body');$sms=new MarketingTemplate($agent,'SMS','Synthetic SMS','','Body');$em->persist($email);$em->persist($sms);
        $active=new MarketingCampaign($email,'Active','MANUAL',0);$active->status='ACTIVE';$paused=new MarketingCampaign($email,'Paused','MANUAL',0);$paused->status='PAUSED';$denied=new MarketingCampaign($sms,'SMS campaign','MANUAL',0);$denied->status='ACTIVE';
        foreach([$active,$paused,$denied] as $camp)$em->persist($camp);
        $tag=bin2hex(random_bytes(8));$past=new \DateTimeImmutable('-2 minutes');$future=new \DateTimeImmutable('+1 day');$ids=[];
        foreach([[$active,'EMAIL',$future],[$paused,'EMAIL',$past],[$denied,'SMS',$past],[$active,'EMAIL',$past]] as $i=>[$camp,$channel,$due]){
            $m=new ChannelMessage($c,$channel,'OUTBOUND','TEST-'.$tag.'-'.$i,'Synthetic','Synthetic',$camp,$due);$em->persist($m);$ids[]=$m;
        }
        $em->flush();$uid=$admin->getId();$ids=array_map(fn($m)=>$m->id,$ids);
        $this->login($client,$uid);$crawler=$client->request('GET','/portal/marketing');self::assertResponseIsSuccessful();
        $client->submit($crawler->selectButton('ประมวลผลคิวจำลอง')->form());$client->followRedirect();
        $states=array_map(fn($id)=>$this->em()->find(ChannelMessage::class,$id)->status,$ids);
        self::assertSame(['QUEUED','SUPPRESSED','SUPPRESSED','DEMO_SENT'],$states);
    }
    public function testAiRoutingLeadQualificationAndOwnerScope(): void
    {
        $client=self::createClient();$agent=$this->account('AI Agent','ROLE_AGENT');$other=$this->account('Other AI Agent','ROLE_AGENT');$lead=new Lead($agent,'Synthetic Lead AI','WEB_DEMO','motor');$lead->changeStatus('CONTACTED');$this->em()->persist($lead);$this->em()->flush();
        $uid=$agent->getId();$oid=$other->getId();$lid=$lead->id;$this->login($client,$uid);$crawler=$client->request('GET','/portal/ai');self::assertResponseIsSuccessful();
        $client->submit($crawler->selectButton('ทดสอบ Intent Routing')->form(['question'=>'PDPA consent ต้องทำอย่างไร']));$crawler=$client->followRedirect();
        $run=$this->em()->getRepository(AiRun::class)->findOneBy(['owner'=>$uid]);self::assertNotNull($run);self::assertSame('COMPLIANCE',$run->intent);self::assertSame('STRONG',$run->modelTier);self::assertSame(0,$run->actualCostMicrousd);
        $client->submit($crawler->selectButton('คำนวณคะแนนจำลอง')->form(['lead_id'=>(string)$lid]));$crawler=$client->followRedirect();
        $q=$this->em()->getRepository(LeadQualification::class)->findOneBy(['lead'=>$lid]);self::assertNotNull($q);self::assertSame(80,$q->score);self::assertSame('HIGH',$q->priority);$qid=$q->id;
        $client->submit($crawler->filter('form[action="/portal/ai/qualifications/'.$qid.'/review"]')->form(['decision'=>'REVIEWED']));$client->followRedirect();
        self::assertSame('REVIEWED',$this->em()->find(LeadQualification::class,$qid)->decision);self::assertSame('CONTACTED',$this->em()->find(Lead::class,$lid)->status);
        $this->login($client,$oid);$crawler=$client->request('GET','/portal/ai');self::assertStringNotContainsString('Synthetic Lead AI',$client->getResponse()->getContent());
        $token=$crawler->filter('form[action="/portal/ai/qualify"] input[name="_token"]')->attr('value');
        $client->request('POST','/portal/ai/qualify',['_token'=>$token,'lead_id'=>$lid]);self::assertResponseStatusCodeSame(404);
    }
}
