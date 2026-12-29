<?php
declare(strict_types=1);
namespace App\Controller;
use App\Entity\{Customer,Quotation,QuoteDetail,SalesOrder,OrderDocument};
use App\Service\{OwnerScope,AuditLogger,SalesWorkflow};
use App\Service\Insurance\InsuranceGateway;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/portal')]
#[IsGranted('ROLE_VIEWER')]
final class SalesController extends AbstractController
{
    #[Route('/catalog-quote/{id}',name:'catalog_quote',requirements:['id'=>'\d+'],methods:['GET','POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function catalogQuote(int $id,Request $r,InsuranceGateway $gateway,OwnerScope $scope,EntityManagerInterface $em,AuditLogger $audit): Response
    {
        $plan=$gateway->getPlan($id); if (!$plan) throw $this->createNotFoundException();
        $customers=$em->getRepository(Customer::class)->findBy($scope->filter(),['id'=>'DESC'],100);
        if ($r->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('catalog_quote_'.$id,(string)$r->request->get('_token'))) throw $this->createAccessDeniedException();
            $customer=$em->find(Customer::class,$r->request->getInt('customer_id')); if (!$customer) throw $this->createNotFoundException();
            $scope->assert($customer->owner); $actor=$scope->actor();
            $premium=$gateway->premium($plan);
            $quote=new Quotation($customer->owner,$customer,$plan->product->category,$plan->name,$premium);
            $em->wrapInTransaction(function(EntityManagerInterface $em) use($quote,$plan,$actor,$audit) {
                $em->persist($quote); $em->flush(); $em->persist(new QuoteDetail($quote,$plan));
                $audit->record($actor,'quote.catalog_created','quotation',$quote->id,['status'=>'DRAFT']);
            });
            return $this->redirectToRoute('quote_detail',['id'=>$quote->id]);
        }
        return $this->render('sales/create_quote.html.twig',['plan'=>$plan,'customers'=>$customers]);
    }
    #[Route('/quotation/{id}',name:'quote_detail',requirements:['id'=>'\d+'],methods:['GET'])]
    public function quotation(int $id,EntityManagerInterface $em,OwnerScope $scope): Response
    {
        $quote=$em->find(Quotation::class,$id); if (!$quote) throw $this->createNotFoundException(); $scope->assert($quote->owner);
        return $this->render('sales/quote.html.twig',['quote'=>$quote,'detail'=>$em->getRepository(QuoteDetail::class)->findOneBy(['quotation'=>$quote])]);
    }
    #[Route('/orders',name:'orders',methods:['GET'])]
    public function orders(EntityManagerInterface $em,OwnerScope $scope): Response
    {
        return $this->render('sales/orders.html.twig',['orders'=>$em->getRepository(SalesOrder::class)->findBy($scope->filter(),['id'=>'DESC'],100)]);
    }
    #[Route('/orders/{id}',name:'order_detail',requirements:['id'=>'\d+'],methods:['GET'])]
    public function order(int $id,EntityManagerInterface $em,OwnerScope $scope): Response
    {
        $order=$em->find(SalesOrder::class,$id); if (!$order) throw $this->createNotFoundException(); $scope->assert($order->owner);
        return $this->render('sales/order.html.twig',['order'=>$order,'documents'=>$em->getRepository(OrderDocument::class)->findBy(['order'=>$order],['id'=>'DESC'],100)]);
    }
    #[Route('/orders/{id}/state',name:'order_state',requirements:['id'=>'\d+'],methods:['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function orderState(int $id,Request $r,EntityManagerInterface $em,OwnerScope $scope,SalesWorkflow $workflow): Response
    {
        if (!$this->isCsrfTokenValid('order_state_'.$id,(string)$r->request->get('_token'))) throw $this->createAccessDeniedException();
        $order=$em->find(SalesOrder::class,$id); if (!$order) throw $this->createNotFoundException(); $scope->assert($order->owner);
        try { $workflow->transition($order,(string)$r->request->get('status'),$scope->actor()); $this->addFlash('success','สถานะจำลองได้รับการอัปเดต'); }
        catch (\DomainException|\Doctrine\ORM\OptimisticLockException) { $this->addFlash('error','สถานะไม่ถูกต้องหรือมีการเปลี่ยนแปลงแล้ว'); }
        return $this->redirectToRoute('order_detail',['id'=>$id]);
    }
}
