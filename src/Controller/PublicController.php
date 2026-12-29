<?php
declare(strict_types=1);
namespace App\Controller;
use App\Service\Operations\DeploymentSettings;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
final class PublicController extends AbstractController
{
    #[Route('/', name: 'home', methods: ['GET'])]
    public function home(): Response { return $this->render('home.html.twig'); }
    #[Route('/health', name: 'health', methods: ['GET'])]
    public function health(): Response { return $this->json(['status'=>'ok','version'=>DeploymentSettings::VERSION,'mode'=>'demo']); }
}
