<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'sales_orders')]
class SalesOrder
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\Version]
    #[ORM\Column(type: 'integer', options: ['default'=>1])]
    public int $revision = 1;
    #[ORM\OneToOne(targetEntity: Quotation::class)]
    #[ORM\JoinColumn(name: 'quotation_id', nullable: false, unique: true)]
    public Quotation $quotation;
    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false)]
    public Account $owner;
    #[ORM\Column(length: 24)]
    public string $status = 'DEMO_SUBMITTED';
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;
    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $updatedAt;
    public const TRANSITIONS = ['DEMO_SUBMITTED'=>['DEMO_REVIEW','DEMO_REJECTED'],'DEMO_REVIEW'=>['DEMO_ACCEPTED','DEMO_REJECTED'],'DEMO_ACCEPTED'=>[],'DEMO_REJECTED'=>[]];
    public function __construct(Quotation $quote) {
        $this->quotation=$quote; $this->owner=$quote->owner; $this->createdAt=$this->updatedAt=new \DateTimeImmutable();
    }
    public function transition(string $status): void {
        if (!in_array($status,self::TRANSITIONS[$this->status]??[],true)) throw new \DomainException('Invalid order transition.');
        $this->status=$status; $this->updatedAt=new \DateTimeImmutable();
    }
    public function allowedTransitions(): array { return self::TRANSITIONS[$this->status]??[]; }
}
