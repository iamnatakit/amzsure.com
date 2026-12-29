<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'seminar_registrations')]
#[ORM\UniqueConstraint(name: 'uniq_seminar_registration', columns: ['owner_id','event_id'])]
class SeminarRegistration
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false)]
    public Account $owner;
    #[ORM\ManyToOne(targetEntity: SeminarEvent::class)]
    #[ORM\JoinColumn(name: 'event_id', nullable: false)]
    public SeminarEvent $event;
    #[ORM\Column(name: 'status', length: 24)]
    public string $status;
    #[ORM\Version]
    #[ORM\Column(name: 'revision', type: 'integer', options: ['default'=>1])]
    public int $revision = 1;
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;
    #[ORM\Column(name: 'checked_at', type: 'datetime_immutable', nullable: true)]
    public ?\DateTimeImmutable $checkedAt = null;

    public function __construct(Account $owner,SeminarEvent $event){
        $this->owner=$owner;$this->event=$event;$this->status='REGISTERED';$this->createdAt=new \DateTimeImmutable();
    }
}
