<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'learning_enrollments')]
#[ORM\UniqueConstraint(name: 'uniq_learning_enrollment', columns: ['owner_id','course_id'])]
class LearningEnrollment
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false)]
    public Account $owner;
    #[ORM\ManyToOne(targetEntity: LearningCourse::class)]
    #[ORM\JoinColumn(name: 'course_id', nullable: false)]
    public LearningCourse $course;
    #[ORM\Column(name: 'status', length: 24)]
    public string $status;
    #[ORM\Column(name: 'completed_count')]
    public int $completedCount;
    #[ORM\Version]
    #[ORM\Column(name: 'revision', type: 'integer', options: ['default'=>1])]
    public int $revision = 1;
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;
    #[ORM\Column(name: 'completed_at', type: 'datetime_immutable', nullable: true)]
    public ?\DateTimeImmutable $completedAt = null;

    public function __construct(Account $owner,LearningCourse $course){
        $this->owner=$owner;$this->course=$course;$this->status='ENROLLED';$this->completedCount=0;$this->createdAt=new \DateTimeImmutable();
    }
}
