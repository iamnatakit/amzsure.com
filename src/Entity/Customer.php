<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'customers')]
class Customer
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false)]
    public Account $owner;
    #[ORM\Column(length: 120)]
    public string $name;
    #[ORM\Column(length: 40)]
    public string $interest;
    #[ORM\Column(length: 24)]
    public string $stage = 'NEW';
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;
    #[ORM\Column(length:180, nullable:true)]
    public ?string $email = null;
    #[ORM\Column(length:40, nullable:true)]
    public ?string $phone = null;
    #[ORM\Column(name:'updated_at', type:'datetime_immutable', nullable:true)]
    public ?\DateTimeImmutable $updatedAt = null;
    public const STAGES=['NEW','CONTACTED','QUALIFIED','CONVERTED','CLOSED'];
    public function __construct(Account $owner, string $name, string $interest)
    {
        $this->owner = $owner; $this->name = $name; $this->interest = $interest;
        $this->createdAt = new \DateTimeImmutable();
    }
}
