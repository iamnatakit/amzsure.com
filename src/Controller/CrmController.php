<?php
declare(strict_types=1);
namespace App\Controller;
use App\Entity\{Account,Customer,CustomerActivity,Lead};
use App\Service\{OwnerScope,AuditLogger};
use App\Service\Insurance\InsuranceGateway;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/portal/crm')]
#[IsGranted('ROLE_VIEWER')]
final class CrmController extends AbstractController
{
    private const SOURCES=['WEB_DEMO','REFERRAL_DEMO','WALK_IN_DEMO','CAMPAIGN_DEMO','OTHER_DEMO'];
    private function token(Request $r,string $id): void
    { if (!$this->isCsrfTokenValid($id,(string)$r->request->get('_token'))) throw $this->createAccessDeniedException(); }
    #[Route('',name:'crm',methods:['GET'])]
    public function index(Request $r,EntityManagerInterface $em,OwnerScope $scope): Response
    {
        $q=mb_substr(trim((string)$r->query->get('q','')),0,120);
        $qb=$em->getRepository(Customer::class)->createQueryBuilder('c')->orderBy('c.id','DESC')->setMaxResults(100);
        if ($scope->filter()) $qb->andWhere('c.owner=:owner')->setParameter('owner',$scope->actor());
        if ($q!=='') $qb->andWhere('LOWER(c.name) LIKE :q')->setParameter('q','%'.mb_strtolower($q).'%');
        $assignees=[];
        if($this->isGranted('ROLE_ADMIN')) $assignees=array_filter($em->getRepository(Account::class)->findBy(['active'=>true],['id'=>'DESC'],100),fn(Account $a)=>in_array($a->getPrimaryRole(),['ROLE_AGENT','ROLE_MANAGER','ROLE_ADMIN'],true));
        return $this->render('crm/index.html.twig',[
            'customers'=>$qb->getQuery()->getResult(),'leads'=>$em->getRepository(Lead::class)->findBy($scope->filter(),['id'=>'DESC'],100),
            'categories'=>InsuranceGateway::CATEGORIES,'sources'=>self::SOURCES,'query'=>$q,'assignees'=>$assignees]);
    }
    #[Route('/customers/{id}',name:'crm_customer',requirements:['id'=>'\d+'],methods:['GET','POST'])]
    public function customer(int $id,Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        $customer=$em->find(Customer::class,$id); if (!$customer) throw $this->createNotFoundException(); $scope->assert($customer->owner);
        if ($r->isMethod('POST')) {
            $this->denyAccessUnlessGranted('ROLE_AGENT'); $this->token($r,'crm_customer_'.$id);
            $name=trim((string)$r->request->get('name')); $stage=(string)$r->request->get('stage');
            $email=trim((string)$r->request->get('email')); $phone=trim((string)$r->request->get('phone'));
            if ($name==='' || mb_strlen($name)>120 || !in_array($stage,Customer::STAGES,true) || ($email!=='' && (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>180)) || mb_strlen($phone)>40) {
                $this->addFlash('error','ข้อมูลทดสอบไม่ถูกต้อง'); return $this->redirectToRoute('crm_customer',['id'=>$id]);
            }
            $old=$customer->stage; $customer->name=$name; $customer->stage=$stage; $customer->email=$email?:null; $customer->phone=$phone?:null; $customer->updatedAt=new \DateTimeImmutable();
            $em->persist(new CustomerActivity($customer,$scope->actor(),'PROFILE_UPDATED','Status: '.$old.' → '.$stage));
            $audit->record($scope->actor(),'customer.updated','customer',$id,['previous_status'=>$old,'status'=>$stage]);$em->flush();
            return $this->redirectToRoute('crm_customer',['id'=>$id]);
        }
        return $this->render('crm/customer.html.twig',['customer'=>$customer,'stages'=>Customer::STAGES,'activities'=>$em->getRepository(CustomerActivity::class)->findBy(['customer'=>$customer],['id'=>'DESC'],100)]);
    }
    #[Route('/customers/{id}/note',name:'crm_note',requirements:['id'=>'\d+'],methods:['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function note(int $id,Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        $this->token($r,'crm_note_'.$id); $customer=$em->find(Customer::class,$id); if (!$customer) throw $this->createNotFoundException(); $scope->assert($customer->owner);
        $note=trim((string)$r->request->get('note')); if ($note==='' || mb_strlen($note)>500) { $this->addFlash('error','ข้อความต้องไม่เกิน 500 ตัวอักษร');return $this->redirectToRoute('crm_customer',['id'=>$id]); }
        $em->persist(new CustomerActivity($customer,$scope->actor(),'NOTE',$note));$audit->record($scope->actor(),'customer.note_added','customer',$id);$em->flush();
        return $this->redirectToRoute('crm_customer',['id'=>$id]);
    }
    #[Route('/leads',name:'lead_create',methods:['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function lead(Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        $this->token($r,'lead_create');$actor=$scope->actor();$owner=$actor;
        if ($this->isGranted('ROLE_ADMIN') && $r->request->getInt('owner_id')>0) {
            $owner=$em->find(Account::class,$r->request->getInt('owner_id'));
            if (!$owner || !$owner->isActive() || !in_array($owner->getPrimaryRole(),['ROLE_AGENT','ROLE_MANAGER','ROLE_ADMIN'],true)) throw $this->createNotFoundException();
        }
        $name=trim((string)$r->request->get('name'));$source=(string)$r->request->get('source');$interest=(string)$r->request->get('interest');
        if ($name==='' || mb_strlen($name)>120 || !in_array($source,self::SOURCES,true) || !isset(InsuranceGateway::CATEGORIES[$interest])) {
            $this->addFlash('error','ข้อมูล Lead ไม่ถูกต้อง');return $this->redirectToRoute('crm');
        }
        $lead=new Lead($owner,$name,$source,$interest);
        $em->wrapInTransaction(function(EntityManagerInterface $em) use($lead,$actor,$audit){$em->persist($lead);$em->flush();$audit->record($actor,'lead.created','lead',$lead->id,['status'=>'NEW']);});
        return $this->redirectToRoute('crm');
    }
    #[Route('/leads/{id}/state',name:'lead_state',requirements:['id'=>'\d+'],methods:['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function leadState(int $id,Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        $this->token($r,'lead_state_'.$id); $lead=$em->find(Lead::class,$id);if (!$lead) throw $this->createNotFoundException();$scope->assert($lead->owner);
        $old=$lead->status;try{$lead->changeStatus((string)$r->request->get('status'));}catch(\DomainException){$this->addFlash('error','สถานะไม่ถูกต้อง');return $this->redirectToRoute('crm');}
        $audit->record($scope->actor(),'lead.status_changed','lead',$id,['previous_status'=>$old,'status'=>$lead->status]);
        try{$em->flush();}catch(\Doctrine\ORM\OptimisticLockException){$this->addFlash('error','มีการแก้ไขข้อมูลพร้อมกัน กรุณาลองอีกครั้ง');}
        return $this->redirectToRoute('crm');
    }
    #[Route('/leads/{id}/convert',name:'lead_convert',requirements:['id'=>'\d+'],methods:['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function convert(int $id,Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        $this->token($r,'lead_convert_'.$id);$lead=$em->find(Lead::class,$id);if (!$lead) throw $this->createNotFoundException();$scope->assert($lead->owner);
        if ($lead->customer) return $this->redirectToRoute('crm_customer',['id'=>$lead->customer->id]);
        if ($lead->status==='CLOSED') {$this->addFlash('error','Lead ปิดแล้ว');return $this->redirectToRoute('crm');}
        $actor=$scope->actor();$customer=new Customer($lead->owner,$lead->name,$lead->interest);
        try{$em->wrapInTransaction(function(EntityManagerInterface $em) use($lead,$customer,$actor,$audit) {
            $em->persist($customer);$old=$lead->status;$lead->status='CONVERTED';$lead->customer=$customer;$lead->updatedAt=new \DateTimeImmutable();$em->flush();
            $em->persist(new CustomerActivity($customer,$actor,'LEAD_CONVERTED','Converted from demo lead #'.$lead->id));
            $audit->record($actor,'lead.converted','lead',$lead->id,['previous_status'=>$old,'status'=>'CONVERTED']);
        });}catch(\Doctrine\ORM\OptimisticLockException){$this->addFlash('error','Lead ถูกเปลี่ยนแล้ว กรุณาโหลดใหม่');return $this->redirectToRoute('crm');}
        return $this->redirectToRoute('crm_customer',['id'=>$customer->id]);
    }
}
