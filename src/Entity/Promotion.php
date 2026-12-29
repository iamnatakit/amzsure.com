<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'promotions')]
class Promotion
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\Column(name: 'code', length: 40, unique: true)]
    public string $code;
    #[ORM\Column(name: 'name', length: 120)]
    public string $name;
    #[ORM\Column(name: 'discount_bps')]
    public int $discountBps;
    #[ORM\Column(name: 'active', options: ['default'=>true])]
    public bool $active = true;
    #[ORM\Column(name: 'starts_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $startsAt;
    #[ORM\Column(name: 'ends_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $endsAt;
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;
    public function __construct(string $code,string $name,int $discountBps,\DateTimeImmutable $start,\DateTimeImmutable $end) {
        $this->code=$code;$this->name=$name;$this->discountBps=$discountBps;$this->startsAt=$start;$this->endsAt=$end;$this->createdAt=new \DateTimeImmutable();
    }
    public function isAvailable(): bool { $now=new \DateTimeImmutable();return $this->active && $now >= $this->startsAt && $now < $this->endsAt; }
}
