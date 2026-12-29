<?php
declare(strict_types=1);
namespace App\Controller;
use App\Entity\{Policy,Renewal,Claim};
use App\Service\{OwnerScope,AuditLogger};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/portal/service')]
#[IsGranted('ROLE_VIEWER')]
final class PolicyServiceController extends AbstractController
{
    private const CLAIM_CATEGORIES=['MOTOR_DEMO','HEALTH_DEMO','LIFE_DEMO','BUSINESS_DEMO','OTHER_DEMO'];
    private const RENEWAL_TRANSITIONS=['OPEN'=>['CONTACTED','CANCELLED'],'CONTACTED'=>['COMPLETED','CANCELLED'],'COMPLETED'=>[],'CANCELLED'=>[]];
    private function token(Request $r,string $id): void
    { if (!$this->isCsrfTokenValid($id,(string)$r->request->get('_token'))) throw $this->createAccessDeniedException(); }
    #[Route('',name:'policy_service',methods:['GET'])]
    public function index(EntityManagerInterface $em,OwnerScope $scope): Response
    {
        $f=$scope->filter();
        return $this->render('service/index.html.twig',['policies'=>$em->getRepository(Policy::class)->findBy($f,['id'=>'DESC'],100),
            'renewals'=>$em->getRepository(Renewal::class)->findBy($f,['dueAt'=>'ASC'],100),'claims'=>$em->getRepository(Claim::class)->findBy($f,['id'=>'DESC'],100),
            'renewalTransitions'=>self::RENEWAL_TRANSITIONS,'claimCategories'=>self::CLAIM_CATEGORIES]);
    }
    #[Route('/renewals/{id}/state',name:'renewal_state',requirements:['id'=>'\d+'],methods:['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function renewalState(int $id,Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        $this->token($r,'renewal_state_'.$id);$renewal=$em->find(Renewal::class,$id);if (!$renewal) throw $this->createNotFoundException();$scope->assert($renewal->owner);
        $next=(string)$r->request->get('status');$old=$renewal->status;
        if (!in_array($next,self::RENEWAL_TRANSITIONS[$old]??[],true)) {$this->addFlash('error','สถานะต่ออายุไม่ถูกต้อง');return $this->redirectToRoute('policy_service');}
        $renewal->status=$next;$audit->record($scope->actor(),'renewal.status_changed','renewal',$id,['previous_status'=>$old,'status'=>$next]);$em->flush();
        return $this->redirectToRoute('policy_service');
    }
    #[Route('/claims',name:'claim_create',methods:['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function claim(Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        $this->token($r,'claim_create');$policy=$em->find(Policy::class,$r->request->getInt('policy_id'));if (!$policy) throw $this->createNotFoundException();$scope->assert($policy->owner);
        $category=(string)$r->request->get('category');$note=trim((string)$r->request->get('note'));
        $dateText=(string)$r->request->get('incident_date');$date=\DateTimeImmutable::createFromFormat('!Y-m-d',$dateText);
        if ($policy->status!=='DEMO_ISSUED' || !in_array($category,self::CLAIM_CATEGORIES,true) || mb_strlen($note)>500 || !$date || $date->format('Y-m-d')!==$dateText || $date>new \DateTimeImmutable('today')) {
            $this->addFlash('error','ข้อมูลสินไหมจำลองไม่ถูกต้อง');return $this->redirectToRoute('policy_service');
        }
        $claim=new Claim($policy,$category,$date,$note);$actor=$scope->actor();
        $em->wrapInTransaction(function(EntityManagerInterface $em) use($claim,$actor,$audit){$em->persist($claim);$em->flush();$audit->record($actor,'claim.created_demo','claim',$claim->id,['status'=>'DEMO_OPEN']);});
        return $this->redirectToRoute('policy_service');
    }
    #[Route('/claims/{id}/state',name:'claim_state',requirements:['id'=>'\d+'],methods:['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function claimState(int $id,Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        $this->token($r,'claim_state_'.$id);$claim=$em->find(Claim::class,$id);if (!$claim) throw $this->createNotFoundException();$scope->assert($claim->owner);
        $next=(string)$r->request->get('status');$old=$claim->status;
        if (!in_array($next,$claim->allowedTransitions(),true)) {$this->addFlash('error','สถานะสินไหมไม่ถูกต้อง');return $this->redirectToRoute('policy_service');}
        $claim->status=$next;$audit->record($scope->actor(),'claim.status_changed_demo','claim',$id,['previous_status'=>$old,'status'=>$next]);$em->flush();
        return $this->redirectToRoute('policy_service');
    }
}
