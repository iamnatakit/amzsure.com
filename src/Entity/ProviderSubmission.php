<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name:'provider_submissions')]
#[ORM\Index(name:'idx_provider_due',columns:['status','next_attempt_at'])]
class ProviderSubmission
{
    public const SCENARIOS=['SUCCESS','TIMEOUT_ONCE','REJECT','UNAVAILABLE'];
    public const FINAL=['ACCEPTED','REJECTED'];
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id=null;
    #[ORM\OneToOne(targetEntity:SalesOrder::class)]
    #[ORM\JoinColumn(name:'order_id',nullable:false,unique:true)]
    public SalesOrder $order;
    #[ORM\ManyToOne(targetEntity:Account::class)]
    #[ORM\JoinColumn(name:'owner_id',nullable:false)]
    public Account $owner;
    #[ORM\Column(name:'provider_code',length:40)]
    public string $providerCode;
    #[ORM\Column(name:'plan_code',length:70)]
    public string $planCode;
    #[ORM\Column(name:'premium_satang')]
    public int $premiumSatang;
    #[ORM\Column(name:'idempotency_key',length:32,unique:true)]
    public string $idempotencyKey;
    #[ORM\Column(name:'provider_reference',length:48,nullable:true,unique:true)]
    public ?string $providerReference=null;
    #[ORM\Column(length:24)]
    public string $scenario;
    #[ORM\Column(length:24)]
    public string $status='QUEUED';
    #[ORM\Column]
    public int $attempts=0;
    #[ORM\Column(name:'last_code',length:40)]
    public string $lastCode='QUEUED';
    #[ORM\Column(name:'next_attempt_at',type:'datetime_immutable',nullable:true)]
    public ?\DateTimeImmutable $nextAttemptAt;
    #[ORM\Column(name:'reconciliation_status',length:24)]
    public string $reconciliationStatus='NOT_CHECKED';
    #[ORM\Column(name:'reconciled_at',type:'datetime_immutable',nullable:true)]
    public ?\DateTimeImmutable $reconciledAt=null;
    #[ORM\Version, ORM\Column(type:'integer',options:['default'=>1])]
    public int $revision=1;
    #[ORM\Column(name:'created_at',type:'datetime_immutable')]
    public \DateTimeImmutable $createdAt;
    #[ORM\Column(name:'updated_at',type:'datetime_immutable')]
    public \DateTimeImmutable $updatedAt;

    public function __construct(SalesOrder $order,QuoteDetail $detail,string $scenario)
    {
        if(!in_array($scenario,self::SCENARIOS,true))throw new \InvalidArgumentException('Invalid sandbox scenario.');
        $this->order=$order;$this->owner=$order->owner;$this->providerCode=$detail->planVersion->product->insurer->code;
        $this->planCode=$detail->planVersion->code;$this->premiumSatang=$detail->premiumSatang;
        $this->scenario=$scenario;$this->idempotencyKey=bin2hex(random_bytes(16));
        $this->createdAt=$this->updatedAt=$this->nextAttemptAt=new \DateTimeImmutable();
    }
    public function isDue(\DateTimeImmutable $now): bool
    {
        return in_array($this->status,['QUEUED','RETRY_WAIT'],true)&&$this->nextAttemptAt!==null&&$this->nextAttemptAt<=$now;
    }
}
