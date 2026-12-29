<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'lesson_completions')]
#[ORM\UniqueConstraint(name: 'uniq_lesson_completion', columns: ['enrollment_id','lesson_id'])]
class LessonCompletion
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\ManyToOne(targetEntity: LearningEnrollment::class)]
    #[ORM\JoinColumn(name: 'enrollment_id', nullable: false)]
    public LearningEnrollment $enrollment;
    #[ORM\ManyToOne(targetEntity: LearningLesson::class)]
    #[ORM\JoinColumn(name: 'lesson_id', nullable: false)]
    public LearningLesson $lesson;
    #[ORM\Column(name: 'completed_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $completedAt;

    public function __construct(LearningEnrollment $enrollment,LearningLesson $lesson){
        $this->enrollment=$enrollment;$this->lesson=$lesson;$this->completedAt=new \DateTimeImmutable();
    }
}
