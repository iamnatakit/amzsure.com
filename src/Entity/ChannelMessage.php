<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'channel_messages')]
class ChannelMessage
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false)]
    public Account $owner;
    #[ORM\ManyToOne(targetEntity: Customer::class)]
    #[ORM\JoinColumn(name: 'customer_id', nullable: false)]
    public Customer $customer;
    #[ORM\ManyToOne(targetEntity: MarketingCampaign::class)]
    #[ORM\JoinColumn(name: 'campaign_id', nullable: true)]
    public ?MarketingCampaign $campaign = null;
    #[ORM\Column(name: 'event_key', length: 100, unique: true)]
    public string $eventKey;
    #[ORM\Column(name: 'channel', length: 24)]
    public string $channel;
    #[ORM\Column(name: 'direction', length: 16)]
    public string $direction;
    #[ORM\Column(name: 'subject', length: 160)]
    public string $subject;
    #[ORM\Column(name: 'body', length: 1600)]
    public string $body;
    #[ORM\Column(name: 'status', length: 24)]
    public string $status;
    #[ORM\Column(name: 'due_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $dueAt;
    #[ORM\Column(name: 'dispatched_at', type: 'datetime_immutable', nullable: true)]
    public ?\DateTimeImmutable $dispatchedAt = null;
    #[ORM\Version]
    #[ORM\Column(name: 'revision', type: 'integer', options: ['default'=>1])]
    public int $revision = 1;
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;

    public function __construct(Customer $customer,string $channel,string $direction,string $key,string $subject,string $body,?MarketingCampaign $campaign,\DateTimeImmutable $due){
        $this->owner=$customer->owner;$this->customer=$customer;$this->channel=$channel;$this->direction=$direction;$this->eventKey=$key;$this->subject=$subject;$this->body=$body;
        $this->campaign=$campaign;$this->dueAt=$due;$this->createdAt=new \DateTimeImmutable();$this->status=$direction==='INBOUND'?'DEMO_RECEIVED':'QUEUED';
    }
}
