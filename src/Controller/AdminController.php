<?php
declare(strict_types=1);
namespace App\Controller;
use App\Entity\{Account, AuditEvent};
use App\Service\AuditLogger;
use App\Security\PasswordPolicy;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin')]
#[IsGranted('ROLE_ADMIN')]
final class AdminController extends AbstractController
{
    private function actor(): Account
    {
        $user=$this->getUser();
        if (!$user instanceof Account || !$user->isActive()) throw $this->createAccessDeniedException();
        return $user;
    }
    private function verify(Request $request,string $token): void
    {
        if (!$this->isCsrfTokenValid($token,(string)$request->request->get('_token'))) throw $this->createAccessDeniedException('Invalid CSRF token.');
    }
    #[Route('',name:'admin_dashboard',methods:['GET'])]
    public function index(Request $request,EntityManagerInterface $em): Response
    {
        $query=mb_substr(trim((string)$request->query->get('q','')),0,180);
        $repo=$em->getRepository(Account::class);
        $page=max(1,min(100000,$request->query->getInt('page',1)));
        $qb=$repo->createQueryBuilder('a')->orderBy('a.id','DESC');
        if ($query!=='') $qb->andWhere('LOWER(a.name) LIKE :q OR LOWER(a.email) LIKE :q')->setParameter('q','%'.mb_strtolower($query).'%');
        $accounts=$qb->setFirstResult(($page-1)*25)->setMaxResults(26)->getQuery()->getResult();
        $hasNext=count($accounts)>25; $accounts=array_slice($accounts,0,25);
        return $this->render('admin/index.html.twig',[
            'accounts'=>$accounts,'roles'=>Account::MANAGED_ROLES,'query'=>$query,'page'=>$page,'hasNext'=>$hasNext,
            'total'=>$repo->count([]),'active'=>$repo->count(['active'=>true]),
            'events'=>$em->getRepository(AuditEvent::class)->findBy([],['id'=>'DESC'],50)
        ]);
    }
    #[Route('/accounts',name:'admin_account_create',methods:['POST'])]
    public function create(Request $request,EntityManagerInterface $em,UserPasswordHasherInterface $hasher,AuditLogger $audit): Response
    {
        $this->verify($request,'admin_create_account');
        $name=trim((string)$request->request->get('name')); $email=strtolower(trim((string)$request->request->get('email')));
        $role=(string)$request->request->get('role'); $password=(string)$request->request->get('password');
        if ($name==='' || mb_strlen($name)>120 || strlen($email)>180 || !filter_var($email,FILTER_VALIDATE_EMAIL) || !PasswordPolicy::accepts($password) || !in_array($role,Account::MANAGED_ROLES,true)) {
            $this->addFlash('error','ข้อมูลไม่ถูกต้อง หรือรหัสผ่านต้องมี อย่างน้อย 12 ตัวอักษร ไม่เกิน 72 ไบต์'); return $this->redirectToRoute('admin_dashboard');
        }
        if ($em->getRepository(Account::class)->findOneBy(['email'=>$email])) {
            $this->addFlash('error','อีเมลนี้ถูกลงทะเบียนแล้ว'); return $this->redirectToRoute('admin_dashboard');
        }
        $actor=$this->actor();
        try {
            $em->wrapInTransaction(function(EntityManagerInterface $em) use($actor,$name,$email,$role,$password,$hasher,$audit) {
                $account=new Account($email,$name,[$role]); $account->setPassword($hasher->hashPassword($account,$password));
                $em->persist($account); $em->flush();
                $audit->record($actor,'account.created','account',$account->getId(),['role'=>$role,'active'=>true]);
            });
        } catch (UniqueConstraintViolationException) {
            $this->addFlash('error','อีเมลนี้ถูกลงทะเบียนแล้ว'); return $this->redirectToRoute('admin_dashboard');
        }
        $this->addFlash('success','สร้างบัญชีผู้ใช้งานแล้ว'); return $this->redirectToRoute('admin_dashboard');
    }
    #[Route('/accounts/{id}',name:'admin_account_edit',requirements:['id'=>'\d+'],methods:['GET'])]
    public function edit(int $id,EntityManagerInterface $em): Response
    {
        $account=$em->find(Account::class,$id);
        if (!$account) throw $this->createNotFoundException();
        if ($account->getPrimaryRole()==='ROLE_ADMIN') throw $this->createAccessDeniedException('Admin lifecycle requires a supervised process.');
        return $this->render('admin/edit.html.twig',['account'=>$account,'roles'=>Account::MANAGED_ROLES]);
    }
    #[Route('/accounts/{id}',name:'admin_account_update',requirements:['id'=>'\d+'],methods:['POST'])]
    public function update(int $id,Request $request,EntityManagerInterface $em,AuditLogger $audit): Response
    {
        $this->verify($request,'admin_update_account_'.$id);
        $account=$em->find(Account::class,$id); if (!$account) throw $this->createNotFoundException();
        if ($account->getPrimaryRole()==='ROLE_ADMIN') throw $this->createAccessDeniedException('Admin lifecycle requires a supervised process.');
        $name=trim((string)$request->request->get('name')); $role=(string)$request->request->get('role');
        $status=(string)$request->request->get('active');
        if ($name==='' || mb_strlen($name)>120 || !in_array($role,Account::MANAGED_ROLES,true) || !in_array($status,['1','0'],true)) {
            $this->addFlash('error','ข้อมูลไม่ถูกต้อง'); return $this->redirectToRoute('admin_account_edit',['id'=>$id]);
        }
        $previousRole=$account->getPrimaryRole(); $previousActive=$account->isActive(); $active=$status==='1'; $actor=$this->actor();
        $em->wrapInTransaction(function() use($account,$name,$role,$active,$actor,$previousRole,$previousActive,$audit) {
            $account->changeManagedProfile($name,$role,$active);
            $audit->record($actor,'account.updated','account',$account->getId(),['previous_role'=>$previousRole,'role'=>$role,'previous_active'=>$previousActive,'active'=>$active]);
        });
        $this->addFlash('success','อัปเดตบัญชีและสิทธิ์แล้ว'); return $this->redirectToRoute('admin_dashboard');
    }
}
