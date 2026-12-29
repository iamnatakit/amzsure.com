<?php
declare(strict_types=1);
namespace App\Controller;
use App\Entity\{ProviderSubmission,SalesOrder};
use App\Service\OwnerScope;
use App\Service\Insurance\{InsuranceGateway,SandboxIntegration,SandboxWebhookSigner};
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\{EntityManagerInterface,OptimisticLockException};
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse,Request,Response};
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class ProviderSandboxController extends AbstractController
{
    #[Route('/portal/provider-sandbox',name:'provider_sandbox',methods:['GET'])]
    #[IsGranted('ROLE_VIEWER')]
    public function index(EntityManagerInterface $em,OwnerScope $scope,InsuranceGateway $catalog,SandboxIntegration $sandbox,SandboxWebhookSigner $signer): Response
    {
        $submissions=$em->getRepository(ProviderSubmission::class)->findBy($scope->filter(),['id'=>'DESC'],100);
        $plans=array_filter($catalog->availablePlans('motor'),$sandbox->supportsPlan(...));
        $eligible=[];
        if($this->isGranted('ROLE_AGENT')){
            foreach($em->getRepository(SalesOrder::class)->findBy($scope->filter()+['status'=>'DEMO_SUBMITTED'],['id'=>'DESC'],100) as $order){
                if($sandbox->eligible($order)&&!$em->getRepository(ProviderSubmission::class)->findOneBy(['order'=>$order]))$eligible[]=$order;
            }
        }
        return $this->render('provider_sandbox/index.html.twig',['submissions'=>$submissions,'plans'=>$plans,'eligible'=>$eligible,'scenarios'=>ProviderSubmission::SCENARIOS,'webhookEnabled'=>$signer->enabled()]);
    }
    #[Route('/portal/provider-sandbox/queue',name:'provider_sandbox_queue',methods:['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function queue(Request $request,EntityManagerInterface $em,OwnerScope $scope,SandboxIntegration $sandbox): Response
    {
        if(!$this->isCsrfTokenValid('provider_queue',(string)$request->request->get('_token')))throw $this->createAccessDeniedException();
        $order=$em->find(SalesOrder::class,$request->request->getInt('order_id'));if(!$order)throw $this->createNotFoundException();
        $scope->assert($order->owner);
        try{$sandbox->queue($order,(string)$request->request->get('scenario'),$scope->actor());$this->addFlash('success','บันทึกคำขอ Sandbox แล้ว (ไม่ส่งออกภายนอก)');}
        catch(\DomainException|UniqueConstraintViolationException|OptimisticLockException){$this->addFlash('error','ไม่สามารถสร้างคำขอ Sandbox หรือมีรายการเดิมอยู่แล้ว');}
        return $this->redirectToRoute('provider_sandbox');
    }
    #[Route('/admin/provider-sandbox/dispatch',name:'provider_sandbox_dispatch',methods:['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function dispatch(Request $request,SandboxIntegration $sandbox): Response
    {
        if(!$this->isCsrfTokenValid('provider_dispatch',(string)$request->request->get('_token')))throw $this->createAccessDeniedException();
        try{$r=$sandbox->dispatch(50);$this->addFlash('success','Received '.$r['received'].' · Retry '.$r['retry'].' · Failed '.$r['failed']);}
        catch(\DomainException|OptimisticLockException){$this->addFlash('error','Sandbox dispatch blocked or concurrently updated');}
        return $this->redirectToRoute('provider_sandbox');
    }
    #[Route('/admin/provider-sandbox/{id}/{action}',name:'provider_sandbox_action',requirements:['id'=>'\d+','action'=>'webhook|reconcile'],methods:['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function action(int $id,string $action,Request $request,EntityManagerInterface $em,OwnerScope $scope,SandboxIntegration $sandbox): Response
    {
        if(!$this->isCsrfTokenValid('provider_'.$action.'_'.$id,(string)$request->request->get('_token')))throw $this->createAccessDeniedException();
        $s=$em->find(ProviderSubmission::class,$id);if(!$s)throw $this->createNotFoundException();
        try{$result=$action==='webhook'?$sandbox->simulateWebhook($s):$sandbox->reconcile($s,$scope->actor());$this->addFlash('success',$result);}
        catch(\DomainException|HttpException|UniqueConstraintViolationException|OptimisticLockException){$this->addFlash('error','Sandbox action blocked, conflicted or unavailable');}
        return $this->redirectToRoute('provider_sandbox');
    }
    #[Route('/webhooks/sandbox/insurance',name:'provider_sandbox_webhook',methods:['POST'])]
    public function webhook(Request $request,SandboxIntegration $sandbox): JsonResponse
    {
        if($request->getContentTypeFormat()!=='json')return $this->json(['status'=>'rejected'],415);
        try{$status=$sandbox->ingest((string)$request->headers->get('X-Sandbox-Timestamp'),(string)$request->headers->get('X-Sandbox-Signature'),$request->getContent());return $this->json(['status'=>$status],200);}
        catch(HttpException $ex){return $this->json(['status'=>'rejected'],$ex->getStatusCode());}
        catch(\DomainException){return $this->json(['status'=>'unavailable'],503);}
        catch(UniqueConstraintViolationException|OptimisticLockException){return $this->json(['status'=>'conflict_retry'],409);}
    }
}
