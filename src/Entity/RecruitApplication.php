<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'recruit_applications')]
class RecruitApplication
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false)]
    public Account $owner;
    #[ORM\Column(name: 'candidate_name', length: 120)]
    public string $candidateName;
    #[ORM\Column(name: 'source', length: 40)]
    public string $source;
    #[ORM\Column(name: 'referral_code', length: 40, nullable: true)]
    public ?string $referralCode = null;
    #[ORM\Column(name: 'status', length: 24)]
    public string $status;
    #[ORM\Version]
    #[ORM\Column(name: 'revision', type: 'integer', options: ['default'=>1])]
    public int $revision = 1;
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;
    public function __construct(Account $owner,string $candidateName,string $source,?string $referralCode) {
        $this->owner=$owner;$this->candidateName=$candidateName;$this->source=$source;$this->referralCode=$referralCode;
        $this->status='NEW';$this->createdAt=new \DateTimeImmutable();
    }
    public function allowedTransitions(): array { return match($this->status) {'NEW'=>['REVIEW','REJECTED'],'REVIEW'=>['APPROVED_DEMO','REJECTED'],default=>[]}; }
}
