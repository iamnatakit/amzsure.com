<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'audit_events')]
#[ORM\Index(name:'IDX_AUDIT_OCCURRED_AT', columns:['occurred_at'])]
class AuditEvent
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name:'actor_id', nullable:true, onDelete:'SET NULL')]
    private ?Account $actor;
    #[ORM\Column(length:80)]
    private string $action;
    #[ORM\Column(name:'subject_type', length:60)]
    private string $subjectType;
    #[ORM\Column(name:'subject_id', nullable:true)]
    private ?int $subjectId;
    #[ORM\Column(type:'json')]
    private array $metadata;
    #[ORM\Column(name:'occurred_at', type:'datetime_immutable')]
    private \DateTimeImmutable $occurredAt;
    public function __construct(?Account $actor,string $action,string $subjectType,?int $subjectId,array $metadata=[])
    {
        $this->actor=$actor; $this->action=$action; $this->subjectType=$subjectType;
        $this->subjectId=$subjectId; $this->metadata=$metadata; $this->occurredAt=new \DateTimeImmutable();
    }
    public function getId(): ?int { return $this->id; }
    public function getActor(): ?Account { return $this->actor; }
    public function getAction(): string { return $this->action; }
    public function getSubjectType(): string { return $this->subjectType; }
    public function getSubjectId(): ?int { return $this->subjectId; }
    public function getMetadata(): array { return $this->metadata; }
    public function getOccurredAt(): \DateTimeImmutable { return $this->occurredAt; }
}
