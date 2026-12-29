<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'customer_activities')]
class CustomerActivity
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Customer::class)]
    #[ORM\JoinColumn(name: 'customer_id', nullable: false)]
    public Customer $customer;
    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'actor_id', nullable: false)]
    public Account $actor;
    #[ORM\Column(length: 40)]
    public string $kind;
    #[ORM\Column(length: 500)]
    public string $note;
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;
    public function __construct(Customer $customer,Account $actor,string $kind,string $note) {
        $this->customer=$customer; $this->actor=$actor; $this->kind=$kind; $this->note=$note; $this->createdAt=new \DateTimeImmutable();
    }
}
