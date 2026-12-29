<?php
declare(strict_types=1);
namespace App\Controller;
use App\Entity\{Customer,MarketingTemplate,MarketingCampaign,ChannelMessage,ContactPreference,ConsentEvent,PrivacyRequest};
use App\Service\{OwnerScope,AuditLogger};
use App\Service\Marketing\MarketingAutomation;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
#[IsGranted('ROLE_VIEWER')]
final class MarketingController extends AbstractController
{
    private const REQUESTS=['ACCESS','CORRECT','ERASE','WITHDRAW'];
    private function token(Request $r,string $key): void {if(!$this->isCsrfTokenValid($key,(string)$r->request->get('_token')))throw $this->createAccessDeniedException();}
    private function error(string $message,string $route='marketing'): Response {$this->addFlash('error',$message);return $this->redirectToRoute($route);}
    private function customer(int $id,EntityManagerInterface $em,OwnerScope $scope): Customer
    {$c=$em->find(Customer::class,$id);if(!$c)throw $this->createNotFoundException();$scope->assert($c->owner);return $c;}
    #[Route('/portal/marketing',name:'marketing',methods:['GET'])]
    public function index(EntityManagerInterface $em,OwnerScope $scope): Response
    {
        $f=$scope->filter();return $this->render('marketing/index.html.twig',[
            'customers'=>$em->getRepository(Customer::class)->findBy($f,['id'=>'DESC'],100),
            'templates'=>$em->getRepository(MarketingTemplate::class)->findBy($f,['id'=>'DESC'],100),
            'campaigns'=>$em->getRepository(MarketingCampaign::class)->findBy($f,['id'=>'DESC'],100),
            'messages'=>$em->getRepository(ChannelMessage::class)->findBy($f,['id'=>'DESC'],100),
            'channels'=>MarketingAutomation::CHANNELS,'triggers'=>MarketingAutomation::TRIGGERS]);
    }
    #[Route('/portal/marketing/templates',name:'marketing_template',methods:['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function template(Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        $this->token($r,'marketing_template');$channel=(string)$r->request->get('channel');$title=trim((string)$r->request->get('title'));$subject=trim((string)$r->request->get('subject'));$body=trim((string)$r->request->get('body'));
        if(!in_array($channel,MarketingAutomation::CHANNELS,true)||$title===''||mb_strlen($title)>120||mb_strlen($subject)>160||$body===''||mb_strlen($body)>1600)return $this->error('ข้อมูลเทมเพลตไม่ถูกต้อง');
        $actor=$scope->actor();$t=new MarketingTemplate($actor,$channel,$title,$subject,$body);
        $em->wrapInTransaction(function(EntityManagerInterface $em)use($t,$actor,$audit){$em->persist($t);$em->flush();$audit->record($actor,'marketing.template_created_demo','marketing_template',$t->id);});
        return $this->redirectToRoute('marketing');
    }
    #[Route('/portal/marketing/campaigns',name:'marketing_campaign',methods:['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function campaign(Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        $this->token($r,'marketing_campaign');$t=$em->find(MarketingTemplate::class,$r->request->getInt('template_id'));if(!$t)throw $this->createNotFoundException();$scope->assert($t->owner);
        $name=trim((string)$r->request->get('name'));$trigger=(string)$r->request->get('trigger');$delay=$r->request->getInt('delay');
        if($name===''||mb_strlen($name)>120||!in_array($trigger,MarketingAutomation::TRIGGERS,true)||$delay<0||$delay>10080)return $this->error('ข้อมูลแคมเปญไม่ถูกต้อง');
        $c=new MarketingCampaign($t,$name,$trigger,$delay);$actor=$scope->actor();
        $em->wrapInTransaction(function(EntityManagerInterface $em)use($c,$actor,$audit){$em->persist($c);$em->flush();$audit->record($actor,'marketing.campaign_created_demo','marketing_campaign',$c->id,['status'=>$c->status]);});
        return $this->redirectToRoute('marketing');
    }
    #[Route('/admin/marketing/campaigns/{id}/state',name:'campaign_state',requirements:['id'=>'\d+'],methods:['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function state(int $id,Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        $this->token($r,'campaign_state_'.$id);$c=$em->find(MarketingCampaign::class,$id);if(!$c)throw $this->createNotFoundException();$next=(string)$r->request->get('status');$old=$c->status;
        if(!in_array($next,$c->allowedTransitions(),true))return $this->error('สถานะแคมเปญไม่ถูกต้อง');
        $c->status=$next;$audit->record($scope->actor(),'marketing.campaign_state_demo','marketing_campaign',$id,['previous_status'=>$old,'status'=>$next]);try{$em->flush();}catch(OptimisticLockException){return $this->error('ข้อมูลมีการเปลี่ยนแปลง กรุณาลองใหม่');}
        return $this->redirectToRoute('marketing');
    }
    #[Route('/portal/marketing/queue',name:'marketing_queue',methods:['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function queue(Request $r,EntityManagerInterface $em,OwnerScope $scope,MarketingAutomation $automation): Response
    {
        $this->token($r,'marketing_queue');$customer=$this->customer($r->request->getInt('customer_id'),$em,$scope);$campaign=$em->find(MarketingCampaign::class,$r->request->getInt('campaign_id'));
        if(!$campaign)throw $this->createNotFoundException();$scope->assert($campaign->owner);
        try{$automation->manual($campaign,$customer,$scope->actor());}catch(\DomainException|UniqueConstraintViolationException){return $this->error('ไม่สามารถตั้งคิว: ต้องเปิดแคมเปญ MANUAL และมี Consent โดยไม่ติด DNC');}
        return $this->redirectToRoute('marketing');
    }
    #[Route('/portal/marketing/inbound',name:'marketing_inbound',methods:['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function inbound(Request $r,EntityManagerInterface $em,OwnerScope $scope,MarketingAutomation $automation): Response
    {
        $this->token($r,'marketing_inbound');$customer=$this->customer($r->request->getInt('customer_id'),$em,$scope);
        try{$automation->inbound($customer,(string)$r->request->get('channel'),trim((string)$r->request->get('body')),$scope->actor());}catch(\DomainException|UniqueConstraintViolationException){return $this->error('ข้อมูลข้อความเข้าจำลองไม่ถูกต้อง');}
        return $this->redirectToRoute('marketing');
    }
    #[Route('/admin/marketing/dispatch',name:'marketing_dispatch',methods:['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function dispatch(Request $r,OwnerScope $scope,MarketingAutomation $automation): Response
    {
        $this->token($r,'marketing_dispatch');
        try{$result=$automation->dispatch(100,$scope->actor());$this->addFlash('success','จำลองส่ง '.$result['sent'].' · ระงับ '.$result['suppressed'].' · ส่งจริง 0');}
        catch(OptimisticLockException|UniqueConstraintViolationException){return $this->error('คิวมีการเปลี่ยนแปลง กรุณาตรวจสอบและลองใหม่');}
        return $this->redirectToRoute('marketing');
    }
    #[Route('/portal/privacy',name:'privacy',methods:['GET'])]
    public function privacy(EntityManagerInterface $em,OwnerScope $scope): Response
    {
        $f=$scope->filter();$customers=$em->getRepository(Customer::class)->findBy($f,['id'=>'DESC'],100);$prefs=[];
        foreach($customers as $c)$prefs[$c->id]=$em->getRepository(ContactPreference::class)->findBy(['customer'=>$c],['channel'=>'ASC']);
        return $this->render('marketing/privacy.html.twig',['customers'=>$customers,'preferences'=>$prefs,'channels'=>[...MarketingAutomation::CHANNELS,'ALL'],'kinds'=>self::REQUESTS,
            'events'=>$em->getRepository(ConsentEvent::class)->findBy($f,['id'=>'DESC'],100),'requests'=>$em->getRepository(PrivacyRequest::class)->findBy($f,['id'=>'DESC'],100)]);
    }
    #[Route('/portal/privacy/preferences',name:'privacy_preference',methods:['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function preference(Request $r,EntityManagerInterface $em,OwnerScope $scope,MarketingAutomation $automation): Response
    {
        $this->token($r,'privacy_preference');$customer=$this->customer($r->request->getInt('customer_id'),$em,$scope);$dnc=(string)$r->request->get('dnc');
        if(!in_array($dnc,['0','1'],true))return $this->error('สถานะ DNC ไม่ถูกต้อง','privacy');
        try{$automation->updatePreference($customer,(string)$r->request->get('channel'),(string)$r->request->get('consent'),$dnc==='1',$scope->actor());}
        catch(\DomainException|OptimisticLockException|UniqueConstraintViolationException){return $this->error('ข้อมูล Consent ไม่ถูกต้องหรือมีการแก้ไขพร้อมกัน','privacy');}
        return $this->redirectToRoute('privacy');
    }
    #[Route('/portal/privacy/requests',name:'privacy_request',methods:['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function createRequest(Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit,MarketingAutomation $automation): Response
    {
        $this->token($r,'privacy_request');$customer=$this->customer($r->request->getInt('customer_id'),$em,$scope);$kind=(string)$r->request->get('kind');
        if(!in_array($kind,self::REQUESTS,true))return $this->error('ประเภทคำขอไม่ถูกต้อง','privacy');
        $actor=$scope->actor();if($kind==='WITHDRAW'){try{$automation->updatePreference($customer,'ALL','WITHDRAWN',true,$actor);}catch(OptimisticLockException|UniqueConstraintViolationException){return $this->error('ข้อมูลมีการเปลี่ยนแปลง กรุณาลองใหม่','privacy');}}
        $item=new PrivacyRequest($customer,$kind);$em->wrapInTransaction(function(EntityManagerInterface $em)use($item,$actor,$audit){$em->persist($item);$em->flush();$audit->record($actor,'privacy.request_created_demo','privacy_request',$item->id,['status'=>$item->status]);});
        return $this->redirectToRoute('privacy');
    }
    #[Route('/admin/privacy/requests/{id}/state',name:'privacy_state',requirements:['id'=>'\d+'],methods:['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function privacyState(int $id,Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        $this->token($r,'privacy_state_'.$id);$item=$em->find(PrivacyRequest::class,$id);if(!$item)throw $this->createNotFoundException();$new=(string)$r->request->get('status');$old=$item->status;
        if(!in_array($new,$item->allowedTransitions(),true))return $this->error('สถานะคำขอไม่ถูกต้อง','privacy');
        $item->status=$new;$item->updatedAt=new \DateTimeImmutable();$audit->record($scope->actor(),'privacy.request_state_demo','privacy_request',$id,['previous_status'=>$old,'status'=>$new]);
        try{$em->flush();}catch(OptimisticLockException){return $this->error('ข้อมูลมีการเปลี่ยนแปลง','privacy');}
        return $this->redirectToRoute('privacy');
    }
}
