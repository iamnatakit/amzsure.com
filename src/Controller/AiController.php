<?php
declare(strict_types=1);
namespace App\Controller;
use App\Entity\{Lead,AiRun,LeadQualification};
use App\Service\{OwnerScope,AuditLogger};
use App\Service\AI\{IntentRouter,QualificationScorer};
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
#[Route('/portal/ai')]
#[IsGranted('ROLE_VIEWER')]
final class AiController extends AbstractController
{
    private function token(Request $r,string $key): void {if(!$this->isCsrfTokenValid($key,(string)$r->request->get('_token')))throw $this->createAccessDeniedException();}
    private function error(string $message): Response {$this->addFlash('error',$message);return $this->redirectToRoute('ai_workspace');}
    #[Route('',name:'ai_workspace',methods:['GET'])]
    public function index(EntityManagerInterface $em,OwnerScope $scope): Response
    {
        $f=$scope->filter();$qb=$em->getRepository(AiRun::class)->createQueryBuilder('a')->select('COUNT(a.id) AS runs,COALESCE(SUM(a.estimatedTokens),0) AS tokens,COALESCE(SUM(a.actualCostMicrousd),0) AS cost');
        if($f)$qb->where('a.owner=:owner')->setParameter('owner',$scope->actor());
        return $this->render('ai/index.html.twig',[
            'runs'=>$em->getRepository(AiRun::class)->findBy($f,['id'=>'DESC'],100),
            'leads'=>$em->getRepository(Lead::class)->findBy($f,['id'=>'DESC'],100),
            'qualifications'=>$em->getRepository(LeadQualification::class)->findBy($f,['id'=>'DESC'],100),'summary'=>$qb->getQuery()->getSingleResult()]);
    }
    #[Route('/ask',name:'ai_ask',methods:['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function ask(Request $r,EntityManagerInterface $em,OwnerScope $scope,IntentRouter $router,AuditLogger $audit): Response
    {
        $this->token($r,'ai_ask');try{$result=$router->route((string)$r->request->get('question'));}catch(\DomainException){return $this->error('กรุณาระบุคำถามสมมติไม่เกิน 500 ตัวอักษร');}
        $actor=$scope->actor();$run=new AiRun($actor,$result);
        $em->wrapInTransaction(function(EntityManagerInterface $em)use($run,$actor,$audit){$em->persist($run);$em->flush();$audit->record($actor,'ai.route_demo','ai_run',$run->id);});
        return $this->redirectToRoute('ai_workspace');
    }
    #[Route('/qualify',name:'ai_qualify',methods:['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function qualify(Request $r,EntityManagerInterface $em,OwnerScope $scope,QualificationScorer $scorer,AuditLogger $audit): Response
    {
        $this->token($r,'ai_qualify');$lead=$em->find(Lead::class,$r->request->getInt('lead_id'));if(!$lead)throw $this->createNotFoundException();$scope->assert($lead->owner);
        $item=new LeadQualification($lead,$scorer->score($lead));$actor=$scope->actor();
        $em->wrapInTransaction(function(EntityManagerInterface $em)use($item,$actor,$audit){$em->persist($item);$em->flush();$audit->record($actor,'ai.lead_scored_demo','lead_qualification',$item->id,['status'=>'PENDING']);});
        return $this->redirectToRoute('ai_workspace');
    }
    #[Route('/qualifications/{id}/review',name:'ai_review',requirements:['id'=>'\d+'],methods:['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function review(int $id,Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        $this->token($r,'ai_review_'.$id);$item=$em->find(LeadQualification::class,$id);if(!$item)throw $this->createNotFoundException();$scope->assert($item->owner);
        $decision=(string)$r->request->get('decision');if($item->decision!=='PENDING'||!in_array($decision,['REVIEWED','DEFERRED'],true))return $this->error('สถานะการตรวจสอบไม่ถูกต้อง');
        $item->decision=$decision;$audit->record($scope->actor(),'ai.lead_reviewed_demo','lead_qualification',$id,['status'=>$decision]);try{$em->flush();}catch(OptimisticLockException){return $this->error('ข้อมูลมีการเปลี่ยนแปลง');}
        return $this->redirectToRoute('ai_workspace');
    }
}
