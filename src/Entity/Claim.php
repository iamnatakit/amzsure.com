<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'claims')]
class Claim
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Policy::class)]
    #[ORM\JoinColumn(name: 'policy_id', nullable: false)]
    public Policy $policy;
    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false)]
    public Account $owner;
    #[ORM\Column(length: 40)]
    public string $category;
    #[ORM\Column(name: 'incident_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $incidentAt;
    #[ORM\Column(length: 500)]
    public string $note;
    #[ORM\Column(length: 24)]
    public string $status = 'DEMO_OPEN';
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;
    public const TRANSITIONS=['DEMO_OPEN'=>['DEMO_REVIEW'],'DEMO_REVIEW'=>['DEMO_CLOSED'],'DEMO_CLOSED'=>[]];
    public function __construct(Policy $policy,string $category,\DateTimeImmutable $incidentAt,string $note) {
        $this->policy=$policy; $this->owner=$policy->owner; $this->category=$category; $this->incidentAt=$incidentAt; $this->note=$note; $this->createdAt=new \DateTimeImmutable();
    }
    public function allowedTransitions(): array { return self::TRANSITIONS[$this->status]??[]; }
}
