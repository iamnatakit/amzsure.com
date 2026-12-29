<?php
declare(strict_types=1);
namespace App\Controller;
use App\Entity\{SalesOrder,OrderDocument};
use App\Service\{OwnerScope,AuditLogger,PrivateDocumentStorage};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,Response,BinaryFileResponse,ResponseHeaderBag};
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/portal')]
#[IsGranted('ROLE_VIEWER')]
final class DocumentController extends AbstractController
{
    #[Route('/orders/{id}/documents',name:'document_upload',requirements:['id'=>'\d+'],methods:['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function upload(int $id,Request $r,EntityManagerInterface $em,OwnerScope $scope,PrivateDocumentStorage $storage,AuditLogger $audit): Response
    {
        if (!$this->isCsrfTokenValid('document_upload_'.$id,(string)$r->request->get('_token'))) throw $this->createAccessDeniedException();
        $order=$em->find(SalesOrder::class,$id);if (!$order) throw $this->createNotFoundException();$scope->assert($order->owner);
        $file=$r->files->get('document');
        if (!$file instanceof UploadedFile) {$this->addFlash('error','โปรดเลือกไฟล์ทดสอบ');return $this->redirectToRoute('order_detail',['id'=>$id]);}
        try{$stored=$storage->store($file);}catch(\DomainException){$this->addFlash('error','รองรับ PDF, PNG, JPEG ไม่เกิน 5 MB');return $this->redirectToRoute('order_detail',['id'=>$id]);}
        $actor=$scope->actor();$document=new OrderDocument($order,$actor,$stored['name'],$stored['key'],$stored['mime'],$stored['size'],$stored['hash']);
        try{$em->wrapInTransaction(function(EntityManagerInterface $em) use($document,$actor,$audit){$em->persist($document);$em->flush();$audit->record($actor,'document.uploaded_demo','order_document',$document->id);});}
        catch(\Throwable $e){$storage->remove($stored['key']);throw $e;}
        $this->addFlash('success','จัดเก็บเอกสารทดสอบแล้ว');return $this->redirectToRoute('order_detail',['id'=>$id]);
    }
    #[Route('/documents/{id}/download',name:'document_download',requirements:['id'=>'\d+'],methods:['GET'])]
    public function download(int $id,EntityManagerInterface $em,OwnerScope $scope,PrivateDocumentStorage $storage,AuditLogger $audit): Response
    {
        $doc=$em->find(OrderDocument::class,$id);if (!$doc) throw $this->createNotFoundException();$scope->assert($doc->owner);
        if (!$storage->existsAndVerified($doc->storageKey,$doc->sha256)) throw $this->createNotFoundException('File unavailable.');
        $audit->record($scope->actor(),'document.downloaded_demo','order_document',$id);$em->flush();
        $response=new BinaryFileResponse($storage->path($doc->storageKey));$response->headers->set('Content-Type',$doc->mime);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT,$doc->originalName,'demo-document');
        return $response;
    }
}
