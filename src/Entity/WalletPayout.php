<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'wallet_payouts')]
class WalletPayout
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false)]
    public Account $owner;
    #[ORM\ManyToOne(targetEntity: AgentProfile::class)]
    #[ORM\JoinColumn(name: 'profile_id', nullable: false)]
    public AgentProfile $profile;
    #[ORM\Column(name: 'amount_satang')]
    public int $amountSatang;
    #[ORM\Column(name: 'status', length: 24)]
    public string $status;
    #[ORM\Version]
    #[ORM\Column(name: 'revision', type: 'integer', options: ['default'=>1])]
    public int $revision = 1;
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;
    #[ORM\Column(name: 'decided_at', type: 'datetime_immutable', nullable: true)]
    public ?\DateTimeImmutable $decidedAt = null;
    public function __construct(AgentProfile $profile,int $amount) {
        $this->profile=$profile;$this->owner=$profile->owner;$this->amountSatang=$amount;$this->status='DEMO_REQUESTED';$this->createdAt=new \DateTimeImmutable();
    }
}
