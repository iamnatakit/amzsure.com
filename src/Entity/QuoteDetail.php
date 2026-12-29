<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'quote_details')]
class QuoteDetail
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\OneToOne(targetEntity: Quotation::class)]
    #[ORM\JoinColumn(name: 'quotation_id', nullable: false, unique: true)]
    public Quotation $quotation;
    #[ORM\ManyToOne(targetEntity: PlanVersion::class)]
    #[ORM\JoinColumn(name: 'plan_version_id', nullable: false)]
    public PlanVersion $planVersion;
    #[ORM\Column(length: 120, name: 'insurer_name')]
    public string $insurerName;
    #[ORM\Column(length: 120, name: 'product_name')]
    public string $productName;
    #[ORM\Column(length: 100, name: 'plan_name')]
    public string $planName;
    #[ORM\Column(name: 'premium_satang')]
    public int $premiumSatang;
    #[ORM\Column(name: 'coverage_satang')]
    public int $coverageSatang;
    #[ORM\Column(length: 500)]
    public string $terms;
    #[ORM\Column(name: 'expires_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $expiresAt;
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;
    public function __construct(Quotation $quotation,PlanVersion $plan) {
        $this->quotation=$quotation; $this->planVersion=$plan; $this->insurerName=$plan->product->insurer->name;
        $this->productName=$plan->product->name; $this->planName=$plan->name; $this->premiumSatang=$quotation->premiumSatang;
        $this->coverageSatang=$plan->coverageSatang; $this->terms=$plan->terms; $this->createdAt=new \DateTimeImmutable(); $this->expiresAt=$this->createdAt->modify('+30 days');
    }
}
