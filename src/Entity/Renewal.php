<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'renewals')]
class Renewal
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\OneToOne(targetEntity: Policy::class)]
    #[ORM\JoinColumn(name: 'policy_id', nullable: false, unique: true)]
    public Policy $policy;
    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false)]
    public Account $owner;
    #[ORM\Column(name: 'due_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $dueAt;
    #[ORM\Column(length: 24)]
    public string $status = 'OPEN';
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;
    public const STATUSES=['OPEN','CONTACTED','COMPLETED','CANCELLED'];
    public function __construct(Policy $policy,\DateTimeImmutable $dueAt) {
        $this->policy=$policy; $this->owner=$policy->owner; $this->dueAt=$dueAt; $this->createdAt=new \DateTimeImmutable();
    }
}
