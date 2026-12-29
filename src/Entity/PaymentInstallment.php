<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'payment_installments')]
#[ORM\UniqueConstraint(name: 'uniq_payment_sequence', columns: ['plan_id','sequence_no'])]
class PaymentInstallment
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\ManyToOne(targetEntity: PaymentPlan::class)]
    #[ORM\JoinColumn(name: 'plan_id', nullable: false)]
    public PaymentPlan $plan;
    #[ORM\Column(name: 'sequence_no')]
    public int $sequenceNo;
    #[ORM\Column(name: 'amount_satang')]
    public int $amountSatang;
    #[ORM\Column(name: 'status', length: 24)]
    public string $status;
    #[ORM\Column(name: 'due_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $dueAt;
    #[ORM\Column(name: 'settled_at', type: 'datetime_immutable', nullable: true)]
    public ?\DateTimeImmutable $settledAt = null;
    public function __construct(PaymentPlan $plan,int $sequenceNo,int $amountSatang,\DateTimeImmutable $dueAt) {
        $this->plan=$plan;$this->sequenceNo=$sequenceNo;$this->amountSatang=$amountSatang;$this->dueAt=$dueAt;$this->status='DEMO_DUE';
    }
}
