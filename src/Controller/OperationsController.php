<?php
declare(strict_types=1);
namespace App\Controller;
use App\Command\ReleasePreflightCommand;
use App\Service\Operations\{ReadinessChecker,DeploymentSettings};
use App\Entity\{ChannelMessage,PrivacyRequest,AuditEvent,Account,PaymentPlan};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class OperationsController extends AbstractController
{
    #[Route('/ready',name:'readiness',methods:['GET'])]
    public function readiness(ReadinessChecker $checker): Response
    {
        $ready=ReadinessChecker::ready($checker->checks());
        return $this->json(['status'=>$ready?'ready':'not_ready'],$ready?200:503);
    }
    #[Route('/admin/operations',name:'operations',methods:['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function operations(ReadinessChecker $checker,DeploymentSettings $settings,EntityManagerInterface $em): Response
    {
        $checks=$checker->checks();$metrics=[];
        if($checks['database']&&$checks['schema']){
            $metrics=['queued'=>$em->getRepository(ChannelMessage::class)->count(['status'=>'QUEUED']),
                'suppressed'=>$em->getRepository(ChannelMessage::class)->count(['status'=>'SUPPRESSED']),
                'openPrivacy'=>$em->getRepository(PrivacyRequest::class)->count(['status'=>'OPEN'])+$em->getRepository(PrivacyRequest::class)->count(['status'=>'REVIEW']),
                'activeAccounts'=>$em->getRepository(Account::class)->count(['active'=>true]),
                'openPaymentPlans'=>$em->getRepository(PaymentPlan::class)->count(['status'=>'DEMO_OPEN']),
                'auditEvents'=>$em->getRepository(AuditEvent::class)->count([])];
        }
        return $this->render('operations/index.html.twig',['checks'=>$checks,'metrics'=>$metrics,'release'=>DeploymentSettings::VERSION,'environment'=>$settings->environment,'deployment'=>$settings->deployment,'blockers'=>ReleasePreflightCommand::LIVE_BLOCKERS]);
    }
}
