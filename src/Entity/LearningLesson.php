<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'learning_lessons')]
#[ORM\UniqueConstraint(name: 'uniq_lesson_position', columns: ['course_id','position'])]
class LearningLesson
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\ManyToOne(targetEntity: LearningCourse::class)]
    #[ORM\JoinColumn(name: 'course_id', nullable: false)]
    public LearningCourse $course;
    #[ORM\Column(name: 'title', length: 120)]
    public string $title;
    #[ORM\Column(name: 'content', length: 4000)]
    public string $content;
    #[ORM\Column(name: 'position')]
    public int $position;
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;

    public function __construct(LearningCourse $course,string $title,string $content,int $position){
        $this->course=$course;$this->title=$title;$this->content=$content;$this->position=$position;$this->createdAt=new \DateTimeImmutable();
    }
}
