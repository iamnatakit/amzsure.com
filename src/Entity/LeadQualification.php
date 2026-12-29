<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'lead_qualifications')]
class LeadQualification
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false)]
    public Account $owner;
    #[ORM\ManyToOne(targetEntity: Lead::class)]
    #[ORM\JoinColumn(name: 'lead_id', nullable: false)]
    public Lead $lead;
    #[ORM\Column(name: 'score')]
    public int $score;
    #[ORM\Column(name: 'priority', length: 24)]
    public string $priority;
    #[ORM\Column(name: 'rationale', length: 500)]
    public string $rationale;
    #[ORM\Column(name: 'decision', length: 24)]
    public string $decision;
    #[ORM\Version]
    #[ORM\Column(name: 'revision', type: 'integer', options: ['default'=>1])]
    public int $revision = 1;
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;

    public function __construct(Lead $lead,array $result){
        $this->owner=$lead->owner;$this->lead=$lead;$this->score=$result['score'];$this->priority=$result['priority'];$this->rationale=$result['rationale'];$this->decision='PENDING';$this->createdAt=new \DateTimeImmutable();
    }
}
