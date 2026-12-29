<?php
declare(strict_types=1);
namespace App\Controller;
use App\Entity\{Account, Customer, Quotation, Policy};
use App\Service\DemoPremiumCalculator;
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
        if (!$user instanceof Account) throw $this->createAccessDeniedException();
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
        return $this->render('portal/index.html.twig', [
            'customers'=>$em->getRepository(Customer::class)->findBy($filter, ['id'=>'DESC'], 100),
            'quotes'=>$em->getRepository(Quotation::class)->findBy($filter, ['id'=>'DESC'], 100),
            'policies'=>$em->getRepository(Policy::class)->findBy($filter, ['id'=>'DESC'], 100),
            'products'=>DemoPremiumCalculator::PRODUCTS,
            'plans'=>DemoPremiumCalculator::PLANS
        ]);
    }
    #[Route('/portal/customers', name: 'customer_create', methods: ['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function createCustomer(Request $request, EntityManagerInterface $em): Response
    {
        $this->validateToken($request,'create_customer');
        $name = trim((string)$request->request->get('name'));
        $interest = (string)$request->request->get('interest');
        if ($name === '' || mb_strlen($name) > 120 || !isset(DemoPremiumCalculator::PRODUCTS[$interest])) {
            $this->addFlash('error','กรอกข้อมูลลูกค้าทดสอบให้ครบถ้วน'); return $this->redirectToRoute('portal');
        }
        $em->persist(new Customer($this->account(),$name,$interest)); $em->flush();
        $this->addFlash('success','เพิ่มลูกค้าทดสอบแล้ว'); return $this->redirectToRoute('portal');
    }
    #[Route('/portal/quotes', name: 'quote_create', methods: ['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function createQuote(Request $request, EntityManagerInterface $em, DemoPremiumCalculator $calc): Response
    {
        $this->validateToken($request,'create_quote');
        $customer = $em->find(Customer::class, $request->request->getInt('customer_id'));
        if (!$customer) throw $this->createNotFoundException();
        $this->assertOwner($customer->owner);
        $product = (string)$request->request->get('product'); $plan = (string)$request->request->get('plan');
        try { $premium = $calc->estimate($product,$plan); } catch (\InvalidArgumentException) {
            $this->addFlash('error','แผนตัวอย่างไม่ถูกต้อง'); return $this->redirectToRoute('portal');
        }
        $em->persist(new Quotation($customer->owner,$customer,$product,$plan,$premium)); $em->flush();
        $this->addFlash('success','บันทึกใบเสนอราคาตัวอย่างแล้ว'); return $this->redirectToRoute('portal');
    }
    #[Route('/portal/quotes/{id}/submit', name: 'quote_submit', requirements: ['id'=>'\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function submitQuote(int $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->validateToken($request,'submit_quote_'.$id);
        $quote = $em->find(Quotation::class,$id);
        if (!$quote) throw $this->createNotFoundException();
        $this->assertOwner($quote->owner);
        if ($quote->status === 'DRAFT') {
            $quote->status = 'DEMO_SUBMITTED'; $em->persist(new Policy($quote));
            try { $em->flush(); } catch (\Doctrine\DBAL\Exception\UniqueConstraintViolationException) {
                return $this->redirectToRoute('portal');
            }
            $this->addFlash('success','สร้างงานกรมธรรม์จำลองแล้ว');
        }
        return $this->redirectToRoute('portal');
    }
}
