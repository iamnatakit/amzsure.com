<?php
declare(strict_types=1);
namespace App\Controller;
use App\Entity\{Insurer,InsuranceProduct,PlanVersion};
use App\Service\{AuditLogger,OwnerScope};
use App\Service\Insurance\InsuranceGateway;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/catalog')]
#[IsGranted('ROLE_ADMIN')]
final class CatalogAdminController extends AbstractController
{
    private const TYPES=['insurer'=>Insurer::class,'product'=>InsuranceProduct::class,'plan'=>PlanVersion::class];
    #[Route('',name:'admin_catalog',methods:['GET'])]
    public function index(EntityManagerInterface $em): Response
    {
        return $this->render('admin/catalog.html.twig',[
            'insurers'=>$em->getRepository(Insurer::class)->findBy([],['id'=>'DESC'],100),
            'products'=>$em->getRepository(InsuranceProduct::class)->findBy([],['id'=>'DESC'],100),
            'plans'=>$em->getRepository(PlanVersion::class)->findBy([],['id'=>'DESC'],100),
            'categories'=>InsuranceGateway::CATEGORIES]);
    }
    #[Route('/create/{type}',name:'catalog_create',requirements:['type'=>'insurer|product|plan'],methods:['POST'])]
    public function create(string $type,Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        if (!$this->isCsrfTokenValid('catalog_create_'.$type,(string)$r->request->get('_token'))) throw $this->createAccessDeniedException();
        $code=strtoupper(trim((string)$r->request->get('code'))); $name=trim((string)$r->request->get('name'));
        $max=['insurer'=>40,'product'=>50,'plan'=>70][$type];
        $nameMax=$type==='plan'?100:120;
        if ($name==='' || mb_strlen($name)>$nameMax || strlen($code)>$max || !preg_match('/^[A-Z0-9_-]+$/D',$code)) return $this->error('รหัสหรือชื่อไม่ถูกต้อง');
        if ($em->getRepository(self::TYPES[$type])->findOneBy(['code'=>$code])) return $this->error('รหัสนี้มีอยู่แล้ว');
        if ($type==='insurer') $entity=new Insurer($code,$name);
        elseif ($type==='product') {
            $insurer=$em->find(Insurer::class,$r->request->getInt('insurer_id'));
            $category=(string)$r->request->get('category'); $description=trim((string)$r->request->get('description'));
            if (!$insurer || !isset(InsuranceGateway::CATEGORIES[$category]) || mb_strlen($description)>500) return $this->error('บริษัทหรือประเภทไม่ถูกต้อง');
            $entity=new InsuranceProduct($insurer,$code,$name,$category,$description);
        } else {
            $product=$em->find(InsuranceProduct::class,$r->request->getInt('product_id'));
            $version=$r->request->getInt('version'); $terms=trim((string)$r->request->get('terms'));
            if (!$product || $version<1 || $version>100000 || mb_strlen($terms)>500) return $this->error('ข้อมูลเวอร์ชันไม่ถูกต้อง');
            try { $premium=InsuranceGateway::parseBaht((string)$r->request->get('premium')); $coverage=InsuranceGateway::parseBaht((string)$r->request->get('coverage')); } catch (\InvalidArgumentException) { return $this->error('ตัวเลขเบี้ยหรือทุนไม่ถูกต้อง'); }
            if ($premium<=0 || $coverage<=0) return $this->error('เบี้ยและทุนต้องมากกว่า 0');
            $entity=new PlanVersion($product,$code,$name,$version,$premium,$coverage,$terms);
        }
        $actor=$scope->actor();
        try {
            $em->wrapInTransaction(function(EntityManagerInterface $em) use($entity,$actor,$audit,$type) {
                $em->persist($entity); $em->flush(); $audit->record($actor,'catalog.created',$type,$entity->id,['active'=>true]);
            });
        } catch (UniqueConstraintViolationException) { return $this->error('รหัสนี้มีอยู่แล้ว'); }
        $this->addFlash('success','บันทึกรายการสาธิตแล้ว'); return $this->redirectToRoute('admin_catalog');
    }
    #[Route('/{type}/{id}/toggle',name:'catalog_toggle',requirements:['type'=>'insurer|product|plan','id'=>'\d+'],methods:['POST'])]
    public function toggle(string $type,int $id,Request $r,EntityManagerInterface $em,OwnerScope $scope,AuditLogger $audit): Response
    {
        if (!$this->isCsrfTokenValid('catalog_toggle_'.$type.'_'.$id,(string)$r->request->get('_token'))) throw $this->createAccessDeniedException();
        $item=$em->find(self::TYPES[$type],$id); if (!$item) throw $this->createNotFoundException();
        $previous=$item->active; $item->active=!$previous;
        $audit->record($scope->actor(),'catalog.status_changed',$type,$id,['previous_active'=>$previous,'active'=>$item->active]); $em->flush();
        return $this->redirectToRoute('admin_catalog');
    }
    private function error(string $message): Response { $this->addFlash('error',$message); return $this->redirectToRoute('admin_catalog'); }
}
