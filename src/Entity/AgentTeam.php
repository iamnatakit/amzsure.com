<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'agent_teams')]
class AgentTeam
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\Column(name: 'code', length: 40, unique: true)]
    public string $code;
    #[ORM\Column(name: 'name', length: 120)]
    public string $name;
    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'manager_id', nullable: false)]
    public Account $manager;
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;
    public function __construct(string $code,string $name,Account $manager) {
        $this->code=$code; $this->name=$name; $this->manager=$manager;$this->createdAt=new \DateTimeImmutable();
    }
}
