<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name:'provider_webhook_events')]
class ProviderWebhookEvent
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id=null;
    #[ORM\ManyToOne(targetEntity:ProviderSubmission::class)]
    #[ORM\JoinColumn(name:'submission_id',nullable:false)]
    public ProviderSubmission $submission;
    #[ORM\Column(name:'event_key',length:64,unique:true)]
    public string $eventKey;
    #[ORM\Column(name:'body_hash',length:64)]
    public string $bodyHash;
    #[ORM\Column(length:24)]
    public string $status;
    #[ORM\Column(name:'received_at',type:'datetime_immutable')]
    public \DateTimeImmutable $receivedAt;
    public function __construct(ProviderSubmission $submission,string $eventKey,string $bodyHash,string $status)
    {
        $this->submission=$submission;$this->eventKey=$eventKey;$this->bodyHash=$bodyHash;$this->status=$status;$this->receivedAt=new \DateTimeImmutable();
    }
}
