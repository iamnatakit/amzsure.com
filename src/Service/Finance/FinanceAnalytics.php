<?php
declare(strict_types=1);
namespace App\Service\Finance;
use App\Entity\{FinanceJournal,PaymentPlan,AgentProfile,RecruitApplication,SalesOrder};
use App\Service\OwnerScope;
use Doctrine\ORM\EntityManagerInterface;
final class FinanceAnalytics
{
    public function __construct(private EntityManagerInterface $em,private OwnerScope $scope) {}
    public function summary(): array
    {
        $qb=$this->em->getRepository(FinanceJournal::class)->createQueryBuilder('j')->select('j.eventType AS kind,SUM(j.amountSatang) AS amount')->groupBy('j.eventType');
        if ($this->scope->filter()) $qb->where('j.owner=:owner')->setParameter('owner',$this->scope->actor());
        $totals=['DEMO_RECEIPT'=>0,'DEMO_COMMISSION'=>0,'DEMO_PAYOUT'=>0];
        foreach($qb->getQuery()->getArrayResult() as $row) $totals[$row['kind']]=(int)$row['amount'];
        $p=$this->em->getRepository(PaymentPlan::class)->createQueryBuilder('p')->select('COUNT(p.id) AS plans,COALESCE(SUM(p.netSatang),0) AS net,COALESCE(SUM(p.paidSatang),0) AS paid,COALESCE(SUM(p.discountSatang),0) AS discount');
        if ($this->scope->filter()) $p->where('p.owner=:owner')->setParameter('owner',$this->scope->actor());
        $s=$p->getQuery()->getSingleResult();
        $wallet=$this->em->getRepository(AgentProfile::class)->createQueryBuilder('a')->select('COALESCE(SUM(a.walletSatang),0)');
        if ($this->scope->filter()) $wallet->where('a.owner=:owner')->setParameter('owner',$this->scope->actor());
        $balance=(int)$wallet->getQuery()->getSingleScalarResult();
        return ['plans'=>(int)$s['plans'],'net'=>(int)$s['net'],'receipts'=>$totals['DEMO_RECEIPT'],'paid'=>(int)$s['paid'],'outstanding'=>(int)$s['net']-(int)$s['paid'],'discount'=>(int)$s['discount'],
            'commission'=>$totals['DEMO_COMMISSION'],'payout'=>$totals['DEMO_PAYOUT'],'wallet'=>$balance,'reconciled'=>$balance===$totals['DEMO_COMMISSION']-$totals['DEMO_PAYOUT'] && (int)$s['paid']===$totals['DEMO_RECEIPT'],
            'agents'=>$this->em->getRepository(AgentProfile::class)->count($this->scope->filter()),'applications'=>$this->em->getRepository(RecruitApplication::class)->count($this->scope->filter()),
            'accepted'=>$this->em->getRepository(SalesOrder::class)->count(array_merge($this->scope->filter(),['status'=>'DEMO_ACCEPTED']))];
    }
}
