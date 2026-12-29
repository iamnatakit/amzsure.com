<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'privacy_requests')]
class PrivacyRequest
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false)]
    public Account $owner;
    #[ORM\ManyToOne(targetEntity: Customer::class)]
    #[ORM\JoinColumn(name: 'customer_id', nullable: false)]
    public Customer $customer;
    #[ORM\Column(name: 'kind', length: 30)]
    public string $kind;
    #[ORM\Column(name: 'status', length: 24)]
    public string $status;
    #[ORM\Version]
    #[ORM\Column(name: 'revision', type: 'integer', options: ['default'=>1])]
    public int $revision = 1;
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;
    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $updatedAt;

    public function __construct(Customer $customer,string $kind){
        $this->owner=$customer->owner;$this->customer=$customer;$this->kind=$kind;$this->status='OPEN';$this->createdAt=$this->updatedAt=new \DateTimeImmutable();
    }
    public function allowedTransitions(): array {return match($this->status){'OPEN'=>['REVIEW'],'REVIEW'=>['DEMO_CLOSED'],default=>[]};}
}
