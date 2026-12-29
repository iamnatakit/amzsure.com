<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'learning_courses')]
class LearningCourse
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\Column(name: 'code', length: 40, unique: true)]
    public string $code;
    #[ORM\Column(name: 'title', length: 120)]
    public string $title;
    #[ORM\Column(name: 'description', length: 1000)]
    public string $description;
    #[ORM\Column(name: 'status', length: 24)]
    public string $status;
    #[ORM\Version]
    #[ORM\Column(name: 'revision', type: 'integer', options: ['default'=>1])]
    public int $revision = 1;
    #[ORM\Column(name: 'lesson_count')]
    public int $lessonCount = 0;
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;

    public function __construct(string $code,string $title,string $description){
        $this->code=$code;$this->title=$title;$this->description=$description;$this->status='DRAFT';$this->createdAt=new \DateTimeImmutable();
    }
}
