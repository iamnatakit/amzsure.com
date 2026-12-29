<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'plan_versions')]
class PlanVersion
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\ManyToOne(targetEntity: InsuranceProduct::class)]
    #[ORM\JoinColumn(name: 'product_id', nullable: false)]
    public InsuranceProduct $product;
    #[ORM\Column(length: 70, unique: true)]
    public string $code;
    #[ORM\Column(length: 100)]
    public string $name;
    #[ORM\Column()]
    public int $version;
    #[ORM\Column(name: 'premium_satang')]
    public int $premiumSatang;
    #[ORM\Column(name: 'coverage_satang')]
    public int $coverageSatang;
    #[ORM\Column(length: 500)]
    public string $terms;
    #[ORM\Column(options: ['default'=>true])]
    public bool $active = true;
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;
    public function __construct(InsuranceProduct $product,string $code,string $name,int $version,int $premiumSatang,int $coverageSatang,string $terms) {
        if ($version<1 || $premiumSatang<0 || $coverageSatang<0) throw new \InvalidArgumentException('Invalid plan figures.');
        $this->product=$product; $this->code=$code; $this->name=$name; $this->version=$version;
        $this->premiumSatang=$premiumSatang; $this->coverageSatang=$coverageSatang; $this->terms=$terms; $this->createdAt=new \DateTimeImmutable();
    }
    public function isAvailable(): bool { return $this->active && $this->product->active && $this->product->insurer->active; }
}
