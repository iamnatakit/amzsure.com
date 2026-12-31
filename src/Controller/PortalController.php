<?php
declare(strict_types=1);
namespace App\Controller;
use App\Entity\{Account, Customer, Quotation, Policy};
use App\Service\{DemoPremiumCalculator, AuditLogger, SalesWorkflow};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
final class PortalController extends AbstractController
{
    private function account(): Account
    {
        $user = $this->getUser();
        if (!$user instanceof Account || !$user->isActive()) throw $this->createAccessDeniedException();
        return $user;
    }
    private function assertOwner(Account $owner): void
    {
        if (!$this->isGranted('ROLE_ADMIN') && $owner->getId() !== $this->account()->getId()) throw $this->createNotFoundException();
    }
    private function validateToken(Request $request, string $id): void
    {
        if (!$this->isCsrfTokenValid($id, (string)$request->request->get('_token'))) throw $this->createAccessDeniedException('Invalid CSRF token.');
    }
    #[Route('/portal', name: 'portal', methods: ['GET'])]
    public function index(EntityManagerInterface $em): Response
    {
        $filter = $this->isGranted('ROLE_ADMIN') ? [] : ['owner'=>$this->account()];
        // Reuse the existing owner-filtered, bounded results. KPI charts are samples, not lifetime totals.
        $customers=$em->getRepository(Customer::class)->findBy($filter,['id'=>'DESC'],100);
        $quotes=$em->getRepository(Quotation::class)->findBy($filter,['id'=>'DESC'],100);
        $policies=$em->getRepository(Policy::class)->findBy($filter,['id'=>'DESC'],100);
        $pipeline=array_fill_keys(Customer::STAGES,0);
        foreach($customers as $customer) if(isset($pipeline[$customer->stage])) ++$pipeline[$customer->stage];
        $draft=count(array_filter($quotes,static fn(Quotation $q)=>$q->status==='DRAFT'));
        $submitted=count(array_filter($quotes,static fn(Quotation $q)=>$q->status==='DEMO_SUBMITTED'));
        return $this->render('portal/index.html.twig', [
            'customers'=>$customers,'quotes'=>$quotes,'policies'=>$policies,
            'pipeline'=>$pipeline,'salesActivity'=>['ใบเสนอราคาร่าง'=>$draft,'ใบเสนอราคาส่งงาน'=>$submitted,'รายการกรมธรรม์จำลอง'=>count($policies)],
            'products'=>DemoPremiumCalculator::PRODUCTS,
            'plans'=>DemoPremiumCalculator::PLANS
        ]);
    }
    #[Route('/portal/customers', name: 'customer_create', methods: ['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function createCustomer(Request $request, EntityManagerInterface $em, AuditLogger $audit): Response
    {
        $this->validateToken($request,'create_customer');
        $name = trim((string)$request->request->get('name'));
        $interest = (string)$request->request->get('interest');
        if ($name === '' || mb_strlen($name) > 120 || !isset(DemoPremiumCalculator::PRODUCTS[$interest])) {
            $this->addFlash('error','กรอกข้อมูลลูกค้าทดสอบให้ครบถ้วน'); return $this->redirectToRoute('portal');
        }
        $actor=$this->account();
        $em->wrapInTransaction(function(EntityManagerInterface $em) use($actor,$name,$interest,$audit) {
            $customer=new Customer($actor,$name,$interest); $em->persist($customer); $em->flush();
            $audit->record($actor,'customer.created','customer',$customer->id);
        });
        $this->addFlash('success','เพิ่มลูกค้าทดสอบแล้ว'); return $this->redirectToRoute('portal');
    }
    #[Route('/portal/quotes', name: 'quote_create', methods: ['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function createQuote(Request $request, EntityManagerInterface $em, DemoPremiumCalculator $calc, AuditLogger $audit): Response
    {
        $this->validateToken($request,'create_quote');
        $customer = $em->find(Customer::class, $request->request->getInt('customer_id'));
        if (!$customer) throw $this->createNotFoundException();
        $this->assertOwner($customer->owner);
        $product = (string)$request->request->get('product'); $plan = (string)$request->request->get('plan');
        try { $premium = $calc->estimate($product,$plan); } catch (\InvalidArgumentException) {
            $this->addFlash('error','แผนตัวอย่างไม่ถูกต้อง'); return $this->redirectToRoute('portal');
        }
        $actor=$this->account();
        $em->wrapInTransaction(function(EntityManagerInterface $em) use($actor,$customer,$product,$plan,$premium,$audit) {
            $quote=new Quotation($customer->owner,$customer,$product,$plan,$premium); $em->persist($quote); $em->flush();
            $audit->record($actor,'quote.created','quotation',$quote->id,['status'=>'DRAFT']);
        });
        $this->addFlash('success','บันทึกใบเสนอราคาตัวอย่างแล้ว'); return $this->redirectToRoute('portal');
    }
    #[Route('/portal/quotes/{id}/submit', name: 'quote_submit', requirements: ['id'=>'\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function submitQuote(int $id, Request $request, EntityManagerInterface $em, SalesWorkflow $workflow): Response
    {
        $this->validateToken($request,'submit_quote_'.$id);
        $quote=$em->find(Quotation::class,$id); if (!$quote) throw $this->createNotFoundException();
        $this->assertOwner($quote->owner);
        try { $workflow->submit($quote,$this->account()); }
        catch (\DomainException) { $this->addFlash('error','ใบเสนอราคาหมดอายุหรือแผนไม่พร้อมใช้งาน'); return $this->redirectToRoute('portal'); }
        catch (\Doctrine\DBAL\Exception\UniqueConstraintViolationException) { return $this->redirectToRoute('portal'); }
        $this->addFlash('success','สร้างรายการส่งงานจำลองแล้ว'); return $this->redirectToRoute('portal');
    }
}
