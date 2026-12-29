<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'payment_plans')]
class PaymentPlan
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\OneToOne(targetEntity: SalesOrder::class)]
    #[ORM\JoinColumn(name: 'order_id', nullable: false, unique: true)]
    public SalesOrder $order;
    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false)]
    public Account $owner;
    #[ORM\ManyToOne(targetEntity: AgentProfile::class)]
    #[ORM\JoinColumn(name: 'profile_id', nullable: false)]
    public AgentProfile $profile;
    #[ORM\Column(name: 'gross_satang')]
    public int $grossSatang;
    #[ORM\Column(name: 'discount_satang')]
    public int $discountSatang;
    #[ORM\Column(name: 'net_satang')]
    public int $netSatang;
    #[ORM\Column(name: 'paid_satang')]
    public int $paidSatang;
    #[ORM\Column(name: 'promotion_code', length: 40, nullable: true)]
    public ?string $promotionCode = null;
    #[ORM\Column(name: 'commission_rate_bps')]
    public int $commissionRateBps;
    #[ORM\Column(name: 'commission_satang')]
    public int $commissionSatang;
    #[ORM\Column(name: 'number_of_payments')]
    public int $numberOfPayments;
    #[ORM\Column(name: 'status', length: 24)]
    public string $status;
    #[ORM\Version]
    #[ORM\Column(name: 'revision', type: 'integer', options: ['default'=>1])]
    public int $revision = 1;
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;
    public function __construct(SalesOrder $order,AgentProfile $profile,int $count,?Promotion $promo) {
        $this->order=$order;$this->owner=$order->owner;$this->profile=$profile;
        $this->grossSatang=$order->quotation->premiumSatang;
        $this->discountSatang=$promo?intdiv($this->grossSatang*$promo->discountBps,10000):0;
        $this->netSatang=$this->grossSatang-$this->discountSatang;$this->paidSatang=0;
        $this->promotionCode=$promo?->code;$this->commissionRateBps=$profile->rateBps;
        $this->commissionSatang=intdiv($this->netSatang*$this->commissionRateBps,10000);
        $this->numberOfPayments=$count;$this->status='DEMO_OPEN';$this->createdAt=new \DateTimeImmutable();
    }
}
