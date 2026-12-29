<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'agent_profiles')]
class AgentProfile
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\OneToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false, unique: true)]
    public Account $owner;
    #[ORM\ManyToOne(targetEntity: AgentTeam::class)]
    #[ORM\JoinColumn(name: 'team_id', nullable: true)]
    public ?AgentTeam $team = null;
    #[ORM\Column(name: 'referral_code', length: 40, unique: true)]
    public string $referralCode;
    #[ORM\Column(name: 'rate_bps')]
    public int $rateBps;
    #[ORM\Column(name: 'wallet_satang')]
    public int $walletSatang;
    #[ORM\Version]
    #[ORM\Column(name: 'revision', type: 'integer', options: ['default'=>1])]
    public int $revision = 1;
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;
    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $updatedAt;
    public function __construct(Account $owner,?AgentTeam $team,int $rateBps) {
        $this->owner=$owner;$this->team=$team;$this->rateBps=$rateBps;$this->walletSatang=0;
        $this->referralCode='DEMO-'.strtoupper(bin2hex(random_bytes(8)));
        $this->createdAt=$this->updatedAt=new \DateTimeImmutable();
    }
}
