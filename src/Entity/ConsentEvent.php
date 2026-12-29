<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'consent_events')]
class ConsentEvent
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false)]
    public Account $owner;
    #[ORM\ManyToOne(targetEntity: Customer::class)]
    #[ORM\JoinColumn(name: 'customer_id', nullable: false)]
    public Customer $customer;
    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'actor_id', nullable: false)]
    public Account $actor;
    #[ORM\Column(name: 'channel', length: 24)]
    public string $channel;
    #[ORM\Column(name: 'consent', length: 24)]
    public string $consent;
    #[ORM\Column(name: 'dnc')]
    public bool $dnc;
    #[ORM\Column(name: 'notice_version', length: 40)]
    public string $noticeVersion;
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;

    public function __construct(ContactPreference $preference,Account $actor){
        $this->owner=$preference->customer->owner;$this->customer=$preference->customer;$this->actor=$actor;
        $this->channel=$preference->channel;$this->consent=$preference->consent;$this->dnc=$preference->dnc;$this->noticeVersion='DEMO-NOTICE-V1';$this->createdAt=new \DateTimeImmutable();
    }
}
