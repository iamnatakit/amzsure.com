<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'contact_preferences')]
#[ORM\UniqueConstraint(name: 'uniq_contact_preference', columns: ['customer_id','channel'])]
class ContactPreference
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Customer::class)]
    #[ORM\JoinColumn(name: 'customer_id', nullable: false)]
    public Customer $customer;
    #[ORM\Column(name: 'channel', length: 24)]
    public string $channel;
    #[ORM\Column(name: 'consent', length: 24)]
    public string $consent;
    #[ORM\Column(name: 'dnc')]
    public bool $dnc;
    #[ORM\Version]
    #[ORM\Column(name: 'revision', type: 'integer', options: ['default'=>1])]
    public int $revision = 1;
    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $updatedAt;
    #[ORM\Column(name: 'checked_at', type: 'datetime_immutable', nullable: true)]
    public ?\DateTimeImmutable $checkedAt = null;

    public function __construct(Customer $customer,string $channel){
        $this->customer=$customer;$this->channel=$channel;$this->consent='WITHDRAWN';$this->dnc=true;$this->updatedAt=new \DateTimeImmutable();
    }
    public function allows(): bool { return $this->consent==='GRANTED' && !$this->dnc; }
}
