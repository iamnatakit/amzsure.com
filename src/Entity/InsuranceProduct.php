<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'insurance_products')]
class InsuranceProduct
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Insurer::class)]
    #[ORM\JoinColumn(name: 'insurer_id', nullable: false)]
    public Insurer $insurer;
    #[ORM\Column(length: 50, unique: true)]
    public string $code;
    #[ORM\Column(length: 120)]
    public string $name;
    #[ORM\Column(length: 40)]
    public string $category;
    #[ORM\Column(length: 500)]
    public string $description;
    #[ORM\Column(options: ['default'=>true])]
    public bool $active = true;
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;
    public function __construct(Insurer $insurer,string $code,string $name,string $category,string $description) {
        $this->insurer=$insurer; $this->code=$code; $this->name=$name; $this->category=$category; $this->description=$description; $this->createdAt=new \DateTimeImmutable();
    }
}
