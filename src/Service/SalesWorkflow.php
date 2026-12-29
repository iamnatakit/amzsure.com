<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\{Account,Quotation,QuoteDetail,SalesOrder,Policy,Renewal};
use Doctrine\ORM\EntityManagerInterface;

final class SalesWorkflow
{
    public function __construct(private EntityManagerInterface $em,private AuditLogger $audit) {}
    public function submit(Quotation $quote,Account $actor): void
    {
        // Existing submitted quote is idempotent; all orders are explicitly demo-only.
        if ($quote->status!=='DRAFT') return;
        $detail=$this->em->getRepository(QuoteDetail::class)->findOneBy(['quotation'=>$quote]);
        if ($detail && ($detail->expiresAt<=new \DateTimeImmutable() || !$detail->planVersion->isAvailable())) throw new \DomainException('Quotation expired or plan unavailable.');
        $this->em->wrapInTransaction(function(EntityManagerInterface $em) use($quote,$actor) {
            $quote->status='DEMO_SUBMITTED';
            $em->persist(new SalesOrder($quote)); $em->persist(new Policy($quote));
            $this->audit->record($actor,'quote.submitted_demo','quotation',$quote->id,['previous_status'=>'DRAFT','status'=>'DEMO_SUBMITTED']);
        });
    }
    public function transition(SalesOrder $order,string $status,Account $actor): void
    {
        $this->em->wrapInTransaction(function(EntityManagerInterface $em) use($order,$status,$actor) {
            $before=$order->status; $order->transition($status);
            $policy=$em->getRepository(Policy::class)->findOneBy(['quotation'=>$order->quotation]);
            if (!$policy) throw new \DomainException('Policy tracking record missing.');
            if ($status==='DEMO_ACCEPTED') {
                $policy->status='DEMO_ISSUED'; $policy->demoReference='DEMO-POL-'.$policy->id;
                $policy->effectiveAt=new \DateTimeImmutable('today'); $policy->expiresAt=$policy->effectiveAt->modify('+1 year');
                if (!$em->getRepository(Renewal::class)->findOneBy(['policy'=>$policy])) $em->persist(new Renewal($policy,$policy->expiresAt->modify('-30 days')));
            } elseif ($status==='DEMO_REJECTED') $policy->status='DEMO_REJECTED';
            $this->audit->record($actor,'order.status_changed','sales_order',$order->id,['previous_status'=>$before,'status'=>$status]);
        });
    }
}
