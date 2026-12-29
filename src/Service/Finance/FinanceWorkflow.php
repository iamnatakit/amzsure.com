<?php
declare(strict_types=1);
namespace App\Service\Finance;
use App\Entity\{Account,AgentProfile,SalesOrder,PaymentPlan,PaymentInstallment,Promotion,FinanceJournal,WalletPayout};
use App\Service\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;

final class FinanceWorkflow
{
    private const MAX_AMOUNT=2000000000;
    public function __construct(private EntityManagerInterface $em,private AuditLogger $audit,private DemoPaymentGateway $gateway) {}
    public function createPlan(SalesOrder $order,int $count,?Promotion $promo,Account $actor): PaymentPlan
    {
        if (!$actor->isActive() || !in_array($actor->getPrimaryRole(),['ROLE_AGENT','ROLE_MANAGER','ROLE_ADMIN'],true) || ($actor->getPrimaryRole()!=='ROLE_ADMIN' && $order->owner->getId()!==$actor->getId())) throw new \DomainException('Invalid actor.');
        if ($order->status!=='DEMO_ACCEPTED' || !$order->owner->isActive() || $count<1 || $count>12 || $order->quotation->premiumSatang<=0)
            throw new \DomainException('Order must be accepted and schedule valid.');
        if ($this->em->getRepository(PaymentPlan::class)->findOneBy(['order'=>$order])) throw new \DomainException('Schedule already exists.');
        if ($promo && !$promo->isAvailable()) throw new \DomainException('Promotion unavailable.');
        $profile=$this->em->getRepository(AgentProfile::class)->findOneBy(['owner'=>$order->owner]);
        if (!$profile) throw new \DomainException('Agent profile must exist.');
        $plan=new PaymentPlan($order,$profile,$count,$promo);
        if ($plan->netSatang<$count || $plan->netSatang>self::MAX_AMOUNT) throw new \DomainException('Invalid net amount.');
        return $this->em->wrapInTransaction(function(EntityManagerInterface $em) use($plan,$count,$actor) {
            $em->persist($plan);$em->flush();
            $base=intdiv($plan->netSatang,$count);$remainder=$plan->netSatang%$count;
            $today=new \DateTimeImmutable('today');
            for ($i=0;$i<$count;$i++) { // calendar-month schedule, clamp month-end dates
                $month=$today->modify('first day of this month')->modify('+'.$i.' months');
                $day=min((int)$today->format('j'),(int)$month->format('t'));
                $due=$month->setDate((int)$month->format('Y'),(int)$month->format('n'),$day);
                $em->persist(new PaymentInstallment($plan,$i+1,$base+($i<$remainder?1:0),$due));
            }
            $this->audit->record($actor,'finance.plan_created_demo','payment_plan',$plan->id,['status'=>$plan->status]);
            return $plan;
        });
    }
    public function settle(PaymentInstallment $item,Account $actor): void
    {
        // No external calls or money movement. Every receipt has a deterministic unique journal key.
        if ($item->status==='DEMO_SETTLED') return;
        $plan=$item->plan;$profile=$plan->profile;
        if ($item->status!=='DEMO_DUE' || $plan->status!=='DEMO_OPEN' || !$plan->owner->isActive() || $plan->paidSatang+$item->amountSatang>$plan->netSatang)
            throw new \DomainException('Invalid payment state.');
        if ($plan->paidSatang+$item->amountSatang===$plan->netSatang && $profile->walletSatang+$plan->commissionSatang>self::MAX_AMOUNT)
            throw new \DomainException('Demo wallet limit exceeded.');
        // Validate admin even if invoked outside controller.
        $this->assertAdmin($actor);
        $this->em->wrapInTransaction(function(EntityManagerInterface $em) use($item,$plan,$profile,$actor) {
            $item->status='DEMO_SETTLED';$item->settledAt=new \DateTimeImmutable();$plan->paidSatang+=$item->amountSatang;
            $em->persist(new FinanceJournal($plan->owner,$this->gateway->receiptKey($item),'DEMO_RECEIPT','DEMO_CLEARING','DEMO_PREMIUM_PAYABLE',$item->amountSatang));
            if ($plan->paidSatang===$plan->netSatang) {
                $plan->status='DEMO_PAID';
                if ($plan->commissionSatang>0) {
                    $profile->walletSatang+=$plan->commissionSatang;$profile->updatedAt=new \DateTimeImmutable();
                    $em->persist(new FinanceJournal($plan->owner,'DEMO-COMMISSION-'.$plan->id,'DEMO_COMMISSION','DEMO_COMMISSION_EXPENSE','DEMO_AGENT_PAYABLE',$plan->commissionSatang));
                }
            }
            $this->audit->record($actor,'finance.receipt_demo','payment_installment',$item->id,['status'=>$item->status]);
        });
    }
    public function requestPayout(AgentProfile $profile,int $amount,Account $actor): WalletPayout
    {
        if ($profile->owner->getId()!==$actor->getId() || !$actor->isActive() || $amount<=0 || $amount>$profile->walletSatang) throw new \DomainException('Invalid payout amount.');
        // Requests do not reserve funds; approval independently checks the current balance.
        $payout=new WalletPayout($profile,$amount);
        return $this->em->wrapInTransaction(function(EntityManagerInterface $em)use($payout,$actor){
            $em->persist($payout);$em->flush();$this->audit->record($actor,'finance.payout_requested_demo','wallet_payout',$payout->id,['status'=>$payout->status]);return $payout;
        });
    }
    public function decidePayout(WalletPayout $payout,bool $approve,Account $actor): void
    {
        $this->assertAdmin($actor);
        if ($payout->status!=='DEMO_REQUESTED') return;
        $profile=$payout->profile;
        if ($approve && (!$payout->owner->isActive() || $payout->amountSatang>$profile->walletSatang)) throw new \DomainException('Insufficient demo wallet balance.');
        $this->em->wrapInTransaction(function(EntityManagerInterface $em)use($payout,$profile,$approve,$actor) {
            $payout->status=$approve?'DEMO_PAID':'DEMO_REJECTED';$payout->decidedAt=new \DateTimeImmutable();
            if($approve){
                $profile->walletSatang-=$payout->amountSatang;$profile->updatedAt=new \DateTimeImmutable();
                $em->persist(new FinanceJournal($payout->owner,'DEMO-PAYOUT-'.$payout->id,'DEMO_PAYOUT','DEMO_AGENT_PAYABLE','DEMO_CLEARING',$payout->amountSatang));
            }
            $this->audit->record($actor,'finance.payout_decided_demo','wallet_payout',$payout->id,['status'=>$payout->status]);
        });
    }
    private function assertAdmin(Account $actor): void
    {
        if (!$actor->isActive() || $actor->getPrimaryRole()!=='ROLE_ADMIN') throw new \DomainException('Demo settlement requires admin.');
    }
}
