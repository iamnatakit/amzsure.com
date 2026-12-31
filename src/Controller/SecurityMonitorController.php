<?php
declare(strict_types=1);
namespace App\Controller;
use App\Service\Operations\SecurityMonitor;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class SecurityMonitorController extends AbstractController
{
    #[Route('/admin/security-monitor',name:'security_monitor',methods:['GET'])]
    public function index(SecurityMonitor $monitor): Response
    {
        $snapshot=$monitor->snapshot();
        return $this->render('operations/security_monitor.html.twig',['snapshot'=>$snapshot],new Response('',$snapshot['status']==='UNAVAILABLE'?503:200,['Cache-Control'=>'no-store, private']));
    }
}
