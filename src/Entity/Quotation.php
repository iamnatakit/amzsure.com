<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'quotations')]
class Quotation
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false)]
    public Account $owner;
    #[ORM\ManyToOne(targetEntity: Customer::class)]
    #[ORM\JoinColumn(name: 'customer_id', nullable: false)]
    public Customer $customer;
    #[ORM\Column(length: 40)]
    public string $product;
    #[ORM\Column(length: 100)]
    public string $plan;
    #[ORM\Column(name: 'premium_satang')]
    public int $premiumSatang;
    #[ORM\Column(length: 24)]
    public string $status = 'DRAFT';
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;
    public function __construct(Account $owner, Customer $customer, string $product, string $plan, int $premiumSatang)
    {
        $this->owner = $owner; $this->customer = $customer; $this->product = $product;
        $this->plan = $plan; $this->premiumSatang = $premiumSatang; $this->createdAt = new \DateTimeImmutable();
    }
}
