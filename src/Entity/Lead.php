<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'leads')]
class Lead
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\Version]
    #[ORM\Column(type: 'integer', options: ['default'=>1])]
    public int $revision = 1;
    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false)]
    public Account $owner;
    #[ORM\ManyToOne(targetEntity: Customer::class)]
    #[ORM\JoinColumn(name: 'customer_id', nullable: true)]
    public ?Customer $customer = null;
    #[ORM\Column(length: 120)]
    public string $name;
    #[ORM\Column(length: 40)]
    public string $source;
    #[ORM\Column(length: 40)]
    public string $interest;
    #[ORM\Column(length: 24)]
    public string $status = 'NEW';
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;
    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $updatedAt;
    public const STATUSES=['NEW','CONTACTED','QUALIFIED','CLOSED','CONVERTED'];
    public function __construct(Account $owner,string $name,string $source,string $interest) {
        $this->owner=$owner; $this->name=$name; $this->source=$source; $this->interest=$interest;
        $this->createdAt=$this->updatedAt=new \DateTimeImmutable();
    }
    public function changeStatus(string $status): void {
        if ($this->status==='CONVERTED' || $status==='CONVERTED' || !in_array($status,self::STATUSES,true)) throw new \DomainException('Invalid lead status.');
        $this->status=$status; $this->updatedAt=new \DateTimeImmutable();
    }
}
