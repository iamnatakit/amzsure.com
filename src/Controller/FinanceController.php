<?php
declare(strict_types=1);
namespace App\Controller;
use App\Entity\{AgentProfile,SalesOrder,PaymentPlan,PaymentInstallment,Promotion,WalletPayout,FinanceJournal};
use App\Service\{OwnerScope,AuditLogger};
use App\Service\Finance\{FinanceWorkflow,FinanceAnalytics};
use App\Service\Insurance\InsuranceGateway;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,Response,StreamedResponse};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_VIEWER')]
final class FinanceController extends AbstractController
{
    private function token(Request $r,string $key): void { if (!$this->isCsrfTokenValid($key,(string)$r->request->get('_token'))) throw $this->createAccessDeniedException(); }
    private function error(string $message,string $route='finance'): Response { $this->addFlash('error',$message);return $this->redirectToRoute($route); }
    #[Route('/portal/finance',name:'finance',methods:['GET'])]
    public function index(EntityManagerInterface $em,OwnerScope $scope,FinanceAnalytics $analytics): Response
    {
        $filter=$scope->filter();$plans=$em->getRepository(PaymentPlan::class)->findBy($filter,['id'=>'DESC'],100);
        $items=[];foreach($plans as $plan) $items[$plan->id]=$em->getRepository(PaymentInstallment::class)->findBy(['plan'=>$plan],['sequenceNo'=>'ASC']);
        $orders=$em->getRepository(SalesOrder::class)->createQueryBuilder('o')->leftJoin(PaymentPlan::class,'p','WITH','p.order=o')
            ->where('o.status=:accepted AND p.id IS NULL')->setParameter('accepted','DEMO_ACCEPTED')->orderBy('o.id','DESC')->setMaxResults(100);
        if($filter) $orders->andWhere('o.owner=:owner')->setParameter('owner',$scope->actor());
        $promos=array_filter($em->getRepository(Promotion::class)->findBy(['active'=>true],['id'=>'DESC'],100),fn(Promotion $p)=>$p->isAvailable());
        return $this->render('finance/index.html.twig',[
            'summary'=>$analytics->summary(),'orders'=>$orders->getQuery()->getResult(),'plans'=>$plans,'items'=>$items,'promotions'=>$promos,
            'profile'=>$em->getRepository(AgentProfile::class)->findOneBy(['owner'=>$scope->actor()]),
            'payouts'=>$em->getRepository(WalletPayout::class)->findBy($filter,['id'=>'DESC'],100),
            'journal'=>$em->getRepository(FinanceJournal::class)->findBy($filter,['id'=>'DESC'],100)]);
    }
    #[Route('/portal/finance/plans',name:'finance_plan',methods:['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function plan(Request $r,EntityManagerInterface $em,OwnerScope $scope,FinanceWorkflow $workflow): Response
    {
        $this->token($r,'finance_plan');$order=$em->find(SalesOrder::class,$r->request->getInt('order_id'));
        if (!$order) throw $this->createNotFoundException();$scope->assert($order->owner);
        $promoId=$r->request->getInt('promotion_id');$promo=$promoId?$em->find(Promotion::class,$promoId):null;
        if($promoId && !$promo) return $this->error('ไม่พบโปรโมชั่น');
        try{$workflow->createPlan($order,$r->request->getInt('count'),$promo,$scope->actor());}
        catch(\DomainException|UniqueConstraintViolationException){return $this->error('ไม่สามารถสร้างแผนชำระจำลองได้: ตรวจสอบสถานะงาน โปรไฟล์ จำนวนงวด และโปรโมชั่น');}
        return $this->redirectToRoute('finance');
    }
    #[Route('/portal/finance/installments/{id}/settle',name:'finance_settle',requirements:['id'=>'\d+'],methods:['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function settle(int $id,Request $r,EntityManagerInterface $em,OwnerScope $scope,FinanceWorkflow $workflow): Response
    {
        $this->token($r,'finance_settle_'.$id);$item=$em->find(PaymentInstallment::class,$id);if (!$item) throw $this->createNotFoundException();
        try{$workflow->settle($item,$scope->actor());}catch(\DomainException|UniqueConstraintViolationException|OptimisticLockException){return $this->error('ไม่สามารถบันทึกรายรับจำลองได้ หรือรายการถูกดำเนินการแล้ว');}
        return $this->redirectToRoute('finance');
    }
    #[Route('/portal/finance/payouts',name:'finance_payout',methods:['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function payout(Request $r,EntityManagerInterface $em,OwnerScope $scope,FinanceWorkflow $workflow): Response
    {
        $this->token($r,'finance_payout');$actor=$scope->actor();$profile=$em->getRepository(AgentProfile::class)->findOneBy(['owner'=>$actor]);
        if (!$profile) return $this->error('ไม่พบโปรไฟล์ตัวแทน');
        try{$workflow->requestPayout($profile,InsuranceGateway::parseBaht((string)$r->request->get('amount')),$actor);}
        catch(\DomainException|\InvalidArgumentException){return $this->error('ยอดคำขอไม่ถูกต้องหรือเกินยอดจำลอง');}
        return $this->redirectToRoute('finance');
    }
    #[Route('/portal/finance/payouts/{id}/decide',name:'finance_payout_decide',requirements:['id'=>'\d+'],methods:['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function decide(int $id,Request $r,EntityManagerInterface $em,OwnerScope $scope,FinanceWorkflow $workflow): Response
    {
        $this->token($r,'finance_payout_decide_'.$id);$payout=$em->find(WalletPayout::class,$id);if (!$payout) throw $this->createNotFoundException();
        $action=(string)$r->request->get('decision');if(!in_array($action,['approve','reject'],true)) return $this->error('คำสั่งไม่ถูกต้อง');
        try{$workflow->decidePayout($payout,$action==='approve',$scope->actor());}
        catch(\DomainException|UniqueConstraintViolationException|OptimisticLockException){return $this->error('ยอดจำลองไม่เพียงพอหรือรายการถูกแก้ไขแล้ว');}
        return $this->redirectToRoute('finance');
    }
    #[Route('/portal/finance/ledger.csv',name:'finance_csv',methods:['GET'])]
    public function csv(EntityManagerInterface $em,OwnerScope $scope): Response
    {
        $qb=$em->getRepository(FinanceJournal::class)->createQueryBuilder('j')->orderBy('j.id','ASC');
        if($scope->filter()) $qb->where('j.owner=:owner')->setParameter('owner',$scope->actor());
        $response=new StreamedResponse(function()use($qb){
            $out=fopen('php://output','w');fputcsv($out,['event_key','event_type','debit','credit','amount_satang','created_at'],';', '"', '');
            foreach($qb->getQuery()->toIterable() as $row) fputcsv($out,[$row->eventKey,$row->eventType,$row->debitAccount,$row->creditAccount,$row->amountSatang,$row->createdAt->format('c')],';','"','');
            fclose($out);
        });
        $response->headers->set('Content-Type','text/csv; charset=utf-8');$response->headers->set('Content-Disposition','attachment; filename="demo-ledger.csv"');
        return $response;
    }
    #[Route('/admin/promotions',name:'admin_promotions',methods:['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function promotions(EntityManagerInterface $em): Response {return $this->render('finance/promotions.html.twig',['promotions'=>$em->getRepository(Promotion::class)->findBy([],['id'=>'DESC'],100)]);}
    #[Route('/admin/promotions',name:'promotion_create',methods:['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function promotion(Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        $this->token($r,'promotion_create');$code=strtoupper(trim((string)$r->request->get('code')));$name=trim((string)$r->request->get('name'));
        $rate=$r->request->getInt('discount_bps');$startText=(string)$r->request->get('starts');$endText=(string)$r->request->get('ends');
        $start=\DateTimeImmutable::createFromFormat('!Y-m-d',$startText);$end=\DateTimeImmutable::createFromFormat('!Y-m-d',$endText);
        if(!preg_match('/^[A-Z0-9_-]{1,40}$/D',$code)||$name===''||mb_strlen($name)>120||$rate<1||$rate>5000||!$start||!$end||$start->format('Y-m-d')!==$startText||$end->format('Y-m-d')!==$endText||$end<=$start||$em->getRepository(Promotion::class)->findOneBy(['code'=>$code]))return $this->error('ข้อมูลโปรโมชั่นไม่ถูกต้องหรือรหัสซ้ำ','admin_promotions');
        $promo=new Promotion($code,$name,$rate,$start,$end);$actor=$scope->actor();
        try{$em->wrapInTransaction(function(EntityManagerInterface $em)use($promo,$actor,$audit){$em->persist($promo);$em->flush();$audit->record($actor,'promotion.created_demo','promotion',$promo->id,['active'=>true]);});}
        catch(UniqueConstraintViolationException){return $this->error('รหัสโปรโมชั่นซ้ำ','admin_promotions');}
        return $this->redirectToRoute('admin_promotions');
    }
    #[Route('/admin/promotions/{id}/toggle',name:'promotion_toggle',requirements:['id'=>'\d+'],methods:['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function toggle(int $id,Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        $this->token($r,'promotion_toggle_'.$id);$promo=$em->find(Promotion::class,$id);if(!$promo)throw $this->createNotFoundException();
        $old=$promo->active;$promo->active=!$old;$audit->record($scope->actor(),'promotion.status_changed_demo','promotion',$id,['previous_active'=>$old,'active'=>$promo->active]);$em->flush();
        return $this->redirectToRoute('admin_promotions');
    }
}
