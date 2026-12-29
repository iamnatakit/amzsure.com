<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'policies')]
class Policy
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\OneToOne(targetEntity: Quotation::class)]
    #[ORM\JoinColumn(name: 'quotation_id', nullable: false, unique: true)]
    public Quotation $quotation;
    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false)]
    public Account $owner;
    #[ORM\Column(length: 24)]
    public string $status = 'DEMO_PENDING';
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;
    public function __construct(Quotation $quotation)
    {
        $this->quotation = $quotation; $this->owner = $quotation->owner;
        $this->createdAt = new \DateTimeImmutable();
    }
}
