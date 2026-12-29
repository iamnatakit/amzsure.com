<?php
declare(strict_types=1);
namespace App\Controller;
use App\Service\Insurance\InsuranceGateway;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,Response};
use Symfony\Component\Routing\Attribute\Route;

final class CatalogController extends AbstractController
{
    #[Route('/marketplace',name:'marketplace',methods:['GET'])]
    public function index(Request $request,InsuranceGateway $gateway): Response
    {
        $category=(string)$request->query->get('category','');
        $group=(string)$request->query->get('group','');
        try{$plans=$gateway->availablePlans($category,$group);}
        catch(\InvalidArgumentException){throw new \Symfony\Component\HttpKernel\Exception\BadRequestHttpException('Invalid catalog filter.');}
        $categories=InsuranceGateway::CATEGORIES;
        return $this->render('marketplace/index.html.twig',[
            'plans'=>$plans,'categories'=>$categories,'category'=>$category,'group'=>$group,
            'groups'=>InsuranceGateway::GROUPS,
            'filterCategories'=>$group===''?$categories:array_intersect_key($categories,array_flip(InsuranceGateway::GROUPS[$group]['categories'])),
        ]);
    }
    #[Route('/corporate-insurance',name:'corporate_insurance',methods:['GET'])]
    public function corporate(): Response
    {
        return $this->render('marketplace/corporate.html.twig',['groups'=>array_intersect_key(InsuranceGateway::GROUPS,['corporate_life'=>true,'corporate_nonlife'=>true]),'categories'=>InsuranceGateway::CATEGORIES]);
    }
    #[Route('/marketplace/compare',name:'marketplace_compare',methods:['GET'])]
    public function compare(Request $request,InsuranceGateway $gateway): Response
    {
        $ids=array_values(array_unique($request->query->all('plans'),SORT_REGULAR));
        if (count($ids)<2 || count($ids)>3) {
            $this->addFlash('error','เลือก 2–3 แผนในประเภทเดียวกัน'); return $this->redirectToRoute('marketplace');
        }
        $plans=[];
        foreach ($ids as $id) {
            if (!is_string($id) || !ctype_digit($id) || !($plan=$gateway->getPlan((int)$id))) {
                $this->addFlash('error','มีแผนที่ไม่สามารถเปรียบเทียบได้'); return $this->redirectToRoute('marketplace');
            }
            $plans[]=$plan;
        }
        if (count(array_unique(array_map(fn($p)=>$p->product->category,$plans)))!==1) {
            $this->addFlash('error','กรุณาเปรียบเทียบเฉพาะแผนในประเภทเดียวกัน'); return $this->redirectToRoute('marketplace');
        }
        return $this->render('marketplace/compare.html.twig',['plans'=>$plans,'categories'=>InsuranceGateway::CATEGORIES]);
    }
}
