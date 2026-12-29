<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'insurers')]
class Insurer
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\Column(length: 40, unique: true)]
    public string $code;
    #[ORM\Column(length: 120)]
    public string $name;
    #[ORM\Column(options: ['default'=>true])]
    public bool $active = true;
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;
    public function __construct(string $code,string $name) {
        $this->code=$code; $this->name=$name; $this->createdAt=new \DateTimeImmutable();
    }
}
