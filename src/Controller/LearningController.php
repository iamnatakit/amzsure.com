<?php
declare(strict_types=1);
namespace App\Controller;
use App\Entity\{LearningCourse,LearningLesson,LearningEnrollment,LessonCompletion,SeminarEvent,SeminarRegistration};
use App\Service\{OwnerScope,AuditLogger};
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_VIEWER')]
final class LearningController extends AbstractController
{
    private function token(Request $r,string $key): void {if(!$this->isCsrfTokenValid($key,(string)$r->request->get('_token')))throw $this->createAccessDeniedException();}
    private function error(string $message,string $route='learning',array $params=[]): Response {$this->addFlash('error',$message);return $this->redirectToRoute($route,$params);}
    #[Route('/portal/learning',name:'learning',methods:['GET'])]
    public function index(EntityManagerInterface $em,OwnerScope $scope): Response
    {
        $actor=$scope->actor();$courses=$em->getRepository(LearningCourse::class)->findBy(['status'=>'PUBLISHED'],['id'=>'DESC'],100);$enrollments=[];
        foreach($em->getRepository(LearningEnrollment::class)->findBy(['owner'=>$actor]) as $e)$enrollments[$e->course->id]=$e;
        $registrations=[];foreach($em->getRepository(SeminarRegistration::class)->findBy(['owner'=>$actor]) as $r)$registrations[$r->event->id]=$r;
        return $this->render('learning/index.html.twig',['courses'=>$courses,'enrollments'=>$enrollments,'events'=>$em->getRepository(SeminarEvent::class)->findBy(['status'=>'SCHEDULED'],['startsAt'=>'ASC'],100),'registrations'=>$registrations]);
    }
    #[Route('/portal/learning/courses/{id}',name:'learning_course',requirements:['id'=>'\d+'],methods:['GET'])]
    public function course(int $id,EntityManagerInterface $em,OwnerScope $scope): Response
    {
        $course=$em->find(LearningCourse::class,$id);if(!$course || $course->status!=='PUBLISHED')throw $this->createNotFoundException();
        $enrollment=$em->getRepository(LearningEnrollment::class)->findOneBy(['owner'=>$scope->actor(),'course'=>$course]);$done=[];
        if($enrollment)foreach($em->getRepository(LessonCompletion::class)->findBy(['enrollment'=>$enrollment]) as $c)$done[]=$c->lesson->id;
        return $this->render('learning/course.html.twig',['course'=>$course,'enrollment'=>$enrollment,'lessons'=>$em->getRepository(LearningLesson::class)->findBy(['course'=>$course],['position'=>'ASC']),'completed'=>$done]);
    }
    #[Route('/portal/learning/courses/{id}/enroll',name:'learning_enroll',requirements:['id'=>'\d+'],methods:['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function enroll(int $id,Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        $this->token($r,'learning_enroll_'.$id);$course=$em->find(LearningCourse::class,$id);if(!$course||$course->status!=='PUBLISHED')throw $this->createNotFoundException();
        $actor=$scope->actor();
        if(!$em->getRepository(LearningEnrollment::class)->findOneBy(['owner'=>$actor,'course'=>$course])){
            $e=new LearningEnrollment($actor,$course);
            try{$em->wrapInTransaction(function(EntityManagerInterface $em)use($e,$actor,$audit){$em->persist($e);$em->flush();$audit->record($actor,'learning.enrolled_demo','learning_enrollment',$e->id,['status'=>$e->status]);});}
            catch(UniqueConstraintViolationException){}
        }
        return $this->redirectToRoute('learning_course',['id'=>$id]);
    }
    #[Route('/portal/learning/lessons/{id}/complete',name:'learning_complete',requirements:['id'=>'\d+'],methods:['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function complete(int $id,Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        $this->token($r,'learning_complete_'.$id);$lesson=$em->find(LearningLesson::class,$id);if(!$lesson||$lesson->course->status!=='PUBLISHED')throw $this->createNotFoundException();
        $actor=$scope->actor();$course=$lesson->course;$e=$em->getRepository(LearningEnrollment::class)->findOneBy(['owner'=>$actor,'course'=>$course]);
        if(!$e)throw $this->createNotFoundException();
        if(!$em->getRepository(LessonCompletion::class)->findOneBy(['enrollment'=>$e,'lesson'=>$lesson])){
            $total=$em->getRepository(LearningLesson::class)->count(['course'=>$course]);
            try{$em->wrapInTransaction(function(EntityManagerInterface $em)use($e,$lesson,$total,$actor,$audit){
                $em->persist(new LessonCompletion($e,$lesson));$e->completedCount++;
                if($e->completedCount===$total){$e->status='COMPLETED';$e->completedAt=new \DateTimeImmutable();}
                $audit->record($actor,'learning.lesson_completed_demo','learning_enrollment',$e->id,['status'=>$e->status]);
            });}catch(UniqueConstraintViolationException|OptimisticLockException){return $this->error('รายการมีการเปลี่ยนแปลง กรุณาลองใหม่','learning_course',['id'=>$course->id]);}
        }
        return $this->redirectToRoute('learning_course',['id'=>$course->id]);
    }
    #[Route('/portal/learning/seminars/{id}/register',name:'seminar_register',requirements:['id'=>'\d+'],methods:['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function register(int $id,Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        $this->token($r,'seminar_register_'.$id);$event=$em->find(SeminarEvent::class,$id);if(!$event)throw $this->createNotFoundException();
        $actor=$scope->actor();$existing=$em->getRepository(SeminarRegistration::class)->findOneBy(['owner'=>$actor,'event'=>$event]);
        if($existing)return $this->redirectToRoute('learning');
        if($event->status!=='SCHEDULED'||$event->startsAt<=new \DateTimeImmutable()||$event->registeredCount>=$event->capacity)return $this->error('งานเต็มหรือหมดเขตลงทะเบียน');
        $reg=new SeminarRegistration($actor,$event);
        try{$em->wrapInTransaction(function(EntityManagerInterface $em)use($reg,$event,$actor,$audit){
            $event->registeredCount++;$em->persist($reg);$em->flush();$audit->record($actor,'seminar.registered_demo','seminar_registration',$reg->id,['status'=>$reg->status]);
        });}catch(UniqueConstraintViolationException|OptimisticLockException){return $this->error('ที่นั่งมีการเปลี่ยนแปลง กรุณาลองใหม่');}
        return $this->redirectToRoute('learning');
    }
    #[Route('/admin/learning',name:'admin_learning',methods:['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function admin(EntityManagerInterface $em): Response
    {
        $courses=$em->getRepository(LearningCourse::class)->findBy([],['id'=>'DESC'],100);$lessons=[];
        foreach($courses as $c)$lessons[$c->id]=$em->getRepository(LearningLesson::class)->count(['course'=>$c]);
        return $this->render('learning/admin.html.twig',['courses'=>$courses,'lessonCounts'=>$lessons,'events'=>$em->getRepository(SeminarEvent::class)->findBy([],['id'=>'DESC'],100),'registrations'=>$em->getRepository(SeminarRegistration::class)->findBy([],['id'=>'DESC'],100)]);
    }
    #[Route('/admin/learning/courses',name:'course_create',methods:['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function createCourse(Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        $this->token($r,'course_create');$code=strtoupper(trim((string)$r->request->get('code')));$title=trim((string)$r->request->get('title'));$description=trim((string)$r->request->get('description'));
        if(!preg_match('/^[A-Z0-9_-]{1,40}$/D',$code)||$title===''||mb_strlen($title)>120||mb_strlen($description)>1000||$em->getRepository(LearningCourse::class)->findOneBy(['code'=>$code]))return $this->error('ข้อมูลหลักสูตรไม่ถูกต้องหรือรหัสซ้ำ','admin_learning');
        $course=new LearningCourse($code,$title,$description);$actor=$scope->actor();
        try{$em->wrapInTransaction(function(EntityManagerInterface $em)use($course,$actor,$audit){$em->persist($course);$em->flush();$audit->record($actor,'learning.course_created_demo','learning_course',$course->id,['status'=>$course->status]);});}
        catch(UniqueConstraintViolationException){return $this->error('รหัสหลักสูตรซ้ำ','admin_learning');}
        return $this->redirectToRoute('admin_learning');
    }
    #[Route('/admin/learning/lessons',name:'lesson_create',methods:['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function createLesson(Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        $this->token($r,'lesson_create');$course=$em->find(LearningCourse::class,$r->request->getInt('course_id'));$title=trim((string)$r->request->get('title'));$content=trim((string)$r->request->get('content'));
        $position=$r->request->getInt('position');
        if(!$course||$course->status!=='DRAFT'||$title===''||mb_strlen($title)>120||$content===''||mb_strlen($content)>4000||$position<1||$position>10000||$em->getRepository(LearningLesson::class)->findOneBy(['course'=>$course,'position'=>$position]))return $this->error('บทเรียนไม่ถูกต้อง หรือลำดับซ้ำ','admin_learning');
        $lesson=new LearningLesson($course,$title,$content,$position);$actor=$scope->actor();
        try{$em->wrapInTransaction(function(EntityManagerInterface $em)use($lesson,$course,$actor,$audit){$course->lessonCount++;$em->persist($lesson);$em->flush();$audit->record($actor,'learning.lesson_created_demo','learning_lesson',$lesson->id);});}
        catch(UniqueConstraintViolationException|OptimisticLockException){return $this->error('ลำดับบทเรียนซ้ำหรือหลักสูตรถูกแก้ไข','admin_learning');}
        return $this->redirectToRoute('admin_learning');
    }
    #[Route('/admin/learning/courses/{id}/publish',name:'course_publish',requirements:['id'=>'\d+'],methods:['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function publish(int $id,Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        $this->token($r,'course_publish_'.$id);$course=$em->find(LearningCourse::class,$id);if(!$course)throw $this->createNotFoundException();
        if($course->status==='DRAFT' && $course->lessonCount>0){$course->status='PUBLISHED';$audit->record($scope->actor(),'learning.course_published_demo','learning_course',$id,['status'=>'PUBLISHED']);try{$em->flush();}catch(OptimisticLockException){return $this->error('หลักสูตรถูกแก้ไข กรุณาลองใหม่','admin_learning');}}
        else return $this->error('ต้องมีบทเรียนก่อนเผยแพร่','admin_learning');
        return $this->redirectToRoute('admin_learning');
    }
    #[Route('/admin/learning/seminars',name:'seminar_create',methods:['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function createSeminar(Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        $this->token($r,'seminar_create');$title=trim((string)$r->request->get('title'));$description=trim((string)$r->request->get('description'));$venue=trim((string)$r->request->get('venue'));$capacity=$r->request->getInt('capacity');
        $text=(string)$r->request->get('starts');$starts=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$text);
        if($title===''||mb_strlen($title)>120||mb_strlen($description)>1000||$venue===''||mb_strlen($venue)>160||$capacity<1||$capacity>10000||!$starts||$starts->format('Y-m-d\TH:i')!==$text||$starts<=new \DateTimeImmutable())return $this->error('ข้อมูลสัมมนาไม่ถูกต้อง','admin_learning');
        $event=new SeminarEvent($title,$description,$venue,$starts,$capacity);$actor=$scope->actor();
        $em->wrapInTransaction(function(EntityManagerInterface $em)use($event,$actor,$audit){$em->persist($event);$em->flush();$audit->record($actor,'seminar.created_demo','seminar_event',$event->id,['status'=>$event->status]);});
        return $this->redirectToRoute('admin_learning');
    }
    #[Route('/admin/learning/seminars/registrations/{id}/checkin',name:'seminar_checkin',requirements:['id'=>'\d+'],methods:['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function checkin(int $id,Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        $this->token($r,'seminar_checkin_'.$id);$reg=$em->find(SeminarRegistration::class,$id);if(!$reg)throw $this->createNotFoundException();
        if($reg->status==='REGISTERED'){$reg->status='DEMO_CHECKED_IN';$reg->checkedAt=new \DateTimeImmutable();$audit->record($scope->actor(),'seminar.checkin_demo','seminar_registration',$id,['status'=>$reg->status]);try{$em->flush();}catch(OptimisticLockException){return $this->error('ข้อมูลเปลี่ยนแปลง กรุณาลองใหม่','admin_learning');}}
        return $this->redirectToRoute('admin_learning');
    }
}
