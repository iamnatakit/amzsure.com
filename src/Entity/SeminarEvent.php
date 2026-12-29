<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'seminar_events')]
class SeminarEvent
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\Column(name: 'title', length: 120)]
    public string $title;
    #[ORM\Column(name: 'description', length: 1000)]
    public string $description;
    #[ORM\Column(name: 'venue', length: 160)]
    public string $venue;
    #[ORM\Column(name: 'starts_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $startsAt;
    #[ORM\Column(name: 'capacity')]
    public int $capacity;
    #[ORM\Column(name: 'registered_count')]
    public int $registeredCount;
    #[ORM\Column(name: 'status', length: 24)]
    public string $status;
    #[ORM\Version]
    #[ORM\Column(name: 'revision', type: 'integer', options: ['default'=>1])]
    public int $revision = 1;
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;

    public function __construct(string $title,string $description,string $venue,\DateTimeImmutable $starts,int $capacity){
        $this->title=$title;$this->description=$description;$this->venue=$venue;$this->startsAt=$starts;$this->capacity=$capacity;
        $this->registeredCount=0;$this->status='SCHEDULED';$this->createdAt=new \DateTimeImmutable();
    }
}
