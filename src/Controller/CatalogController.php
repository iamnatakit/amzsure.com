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
        return $this->render('marketplace/index.html.twig',['plans'=>$gateway->availablePlans($category),'categories'=>InsuranceGateway::CATEGORIES,'category'=>$category]);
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
