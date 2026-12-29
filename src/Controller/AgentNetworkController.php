<?php
declare(strict_types=1);
namespace App\Controller;
use App\Entity\{Account,AgentTeam,AgentProfile,RecruitApplication};
use App\Service\{OwnerScope,AuditLogger};
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
#[IsGranted('ROLE_VIEWER')]
final class AgentNetworkController extends AbstractController
{
    private const SOURCES=['REFERRAL_DEMO','EVENT_DEMO','WEB_DEMO','OTHER_DEMO'];
    private function token(Request $r,string $key): void {
        if (!$this->isCsrfTokenValid($key,(string)$r->request->get('_token'))) throw $this->createAccessDeniedException();
    }
    private function error(string $message,string $route='agent_network'): Response {
        $this->addFlash('error',$message);return $this->redirectToRoute($route);
    }
    private function eligible(Account $a): bool { return $a->isActive() && in_array($a->getPrimaryRole(),['ROLE_AGENT','ROLE_MANAGER','ROLE_ADMIN'],true); }
    #[Route('/portal/agents',name:'agent_network',methods:['GET'])]
    public function index(EntityManagerInterface $em,OwnerScope $scope): Response
    {
        $actor=$scope->actor();$profile=$em->getRepository(AgentProfile::class)->findOneBy(['owner'=>$actor]);
        $teams=$this->isGranted('ROLE_MANAGER')?$em->getRepository(AgentTeam::class)->findBy(['manager'=>$actor],['id'=>'DESC'],100):[];
        $members=[];
        foreach($teams as $team) $members[$team->id]=$em->getRepository(AgentProfile::class)->findBy(['team'=>$team],['id'=>'ASC'],100);
        return $this->render('network/index.html.twig',['profile'=>$profile,'teams'=>$teams,'members'=>$members,
            'applications'=>$em->getRepository(RecruitApplication::class)->findBy($scope->filter(),['id'=>'DESC'],100),'sources'=>self::SOURCES]);
    }
    #[Route('/portal/agents/applications',name:'recruit_create',methods:['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function createApplication(Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        $this->token($r,'recruit_create');
        $name=trim((string)$r->request->get('name'));$source=(string)$r->request->get('source');$code=strtoupper(trim((string)$r->request->get('referral')));
        if ($name==='' || mb_strlen($name)>120 || !in_array($source,self::SOURCES,true) || strlen($code)>40) return $this->error('ข้อมูลผู้สมัครสมมติไม่ถูกต้อง');
        if ($code!=='') {
            $ref=$em->getRepository(AgentProfile::class)->findOneBy(['referralCode'=>$code]);
            if (!$ref || !$this->eligible($ref->owner)) return $this->error('รหัสแนะนำไม่ถูกต้อง');
        }
        $actor=$scope->actor();$app=new RecruitApplication($actor,$name,$source,$code?:null);
        $em->wrapInTransaction(function(EntityManagerInterface $em)use($app,$actor,$audit){
            $em->persist($app);$em->flush();$audit->record($actor,'recruit.created_demo','recruit_application',$app->id,['status'=>$app->status]);
        });
        return $this->redirectToRoute('agent_network');
    }
    #[Route('/admin/network',name:'admin_network',methods:['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function admin(EntityManagerInterface $em): Response
    {
        $accounts=array_values(array_filter($em->getRepository(Account::class)->findBy(['active'=>true],['id'=>'DESC'],100),fn(Account $a)=>$this->eligible($a)));
        return $this->render('network/admin.html.twig',[
            'accounts'=>$accounts,'managers'=>array_filter($accounts,fn(Account $a)=>in_array($a->getPrimaryRole(),['ROLE_MANAGER','ROLE_ADMIN'],true)),
            'teams'=>$em->getRepository(AgentTeam::class)->findBy([],['id'=>'DESC'],100),'profiles'=>$em->getRepository(AgentProfile::class)->findBy([],['id'=>'DESC'],100),
            'applications'=>$em->getRepository(RecruitApplication::class)->findBy([],['id'=>'DESC'],100)]);
    }
    #[Route('/admin/network/teams',name:'team_create',methods:['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function createTeam(Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        $this->token($r,'team_create');$code=strtoupper(trim((string)$r->request->get('code')));$name=trim((string)$r->request->get('name'));
        $manager=$em->find(Account::class,$r->request->getInt('manager_id'));
        if (!$manager || !$this->eligible($manager) || !in_array($manager->getPrimaryRole(),['ROLE_MANAGER','ROLE_ADMIN'],true) || $name==='' || mb_strlen($name)>120 || !preg_match('/^[A-Z0-9_-]{1,40}$/D',$code)||$em->getRepository(AgentTeam::class)->findOneBy(['code'=>$code])) return $this->error('ข้อมูลทีมไม่ถูกต้องหรือซ้ำ','admin_network');
        $team=new AgentTeam($code,$name,$manager);$actor=$scope->actor();
        try{$em->wrapInTransaction(function(EntityManagerInterface $em)use($team,$actor,$audit){$em->persist($team);$em->flush();$audit->record($actor,'team.created_demo','agent_team',$team->id);});}
        catch(UniqueConstraintViolationException){return $this->error('รหัสทีมซ้ำ','admin_network');}
        return $this->redirectToRoute('admin_network');
    }
    #[Route('/admin/network/profiles',name:'profile_save',methods:['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function saveProfile(Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        $this->token($r,'profile_save');$account=$em->find(Account::class,$r->request->getInt('account_id'));
        $teamId=$r->request->getInt('team_id');$team=$teamId?$em->find(AgentTeam::class,$teamId):null;
        $rate=$r->request->getInt('rate_bps');
        if (!$account || !$this->eligible($account) || ($teamId && !$team) || $rate<0 || $rate>3000) return $this->error('ข้อมูลตัวแทนหรืออัตราจำลองไม่ถูกต้อง','admin_network');
        $profile=$em->getRepository(AgentProfile::class)->findOneBy(['owner'=>$account]);$actor=$scope->actor();
        $created=!$profile;
        if (!$profile) $profile=new AgentProfile($account,$team,$rate);
        else {$profile->team=$team;$profile->rateBps=$rate;$profile->updatedAt=new \DateTimeImmutable();}
        try{$em->wrapInTransaction(function(EntityManagerInterface $em)use($profile,$actor,$audit,$created){
            $em->persist($profile);$em->flush();$audit->record($actor,$created?'agent.profile_created_demo':'agent.profile_updated_demo','agent_profile',$profile->id);
        });}catch(UniqueConstraintViolationException|OptimisticLockException){return $this->error('ข้อมูลมีการเปลี่ยนแปลง กรุณาลองใหม่','admin_network');}
        return $this->redirectToRoute('admin_network');
    }
    #[Route('/admin/network/applications/{id}/state',name:'recruit_state',requirements:['id'=>'\d+'],methods:['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function state(int $id,Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        $this->token($r,'recruit_state_'.$id);$app=$em->find(RecruitApplication::class,$id);if (!$app) throw $this->createNotFoundException();
        $new=(string)$r->request->get('status');$old=$app->status;
        if (!in_array($new,$app->allowedTransitions(),true)) return $this->error('สถานะไม่ถูกต้อง','admin_network');
        $app->status=$new;$audit->record($scope->actor(),'recruit.status_changed_demo','recruit_application',$id,['previous_status'=>$old,'status'=>$new]);
        try{$em->flush();}catch(OptimisticLockException){return $this->error('สถานะมีการเปลี่ยนแปลง กรุณาลองใหม่','admin_network');}
        return $this->redirectToRoute('admin_network');
    }
}
