<?php
declare(strict_types=1);
namespace App\Command;
use App\Entity\{Insurer,InsuranceProduct,PlanVersion};
use App\Service\Insurance\InsuranceGateway;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name:'app:seed-demo-catalog',description:'Add fictional demo insurers and plans (idempotent)')]
final class SeedDemoCatalogCommand extends Command
{
    public function __construct(private EntityManagerInterface $em) { parent::__construct(); }
    protected function execute(InputInterface $input,OutputInterface $output): int
    {
        $created=0;
        $definitions=[['HORIZON','Horizon Demo',94],['LUMINA','Lumina Demo',100],['ATLAS','Atlas Demo',113]];
        $bases=['motor'=>1450000,'health'=>2280000,'life'=>3600000,'business'=>2750000,'keyman'=>4200000,'corporate_property'=>5500000];
        $coverages=['motor'=>60000000,'health'=>100000000,'life'=>200000000,'business'=>150000000,'keyman'=>300000000,'corporate_property'=>500000000];
        foreach ($definitions as [$code,$name,$rate]) {
            $insurer=$this->em->getRepository(Insurer::class)->findOneBy(['code'=>$code]);
            if (!$insurer) { $insurer=new Insurer($code,$name); $this->em->persist($insurer); $this->em->flush(); }
            foreach ($bases as $category=>$base) {
                $label=InsuranceGateway::CATEGORIES[$category];
                $pCode=$code.'-'.strtoupper($category);
                $product=$this->em->getRepository(InsuranceProduct::class)->findOneBy(['code'=>$pCode]);
                if (!$product) { $product=new InsuranceProduct($insurer,$pCode,$name.' '.$label,$category,'Fictional demo product; not an insurance contract.'); $this->em->persist($product);$this->em->flush(); }
                $planCode=$pCode.'-V1';
                if (!$this->em->getRepository(PlanVersion::class)->findOneBy(['code'=>$planCode])) {
                    $plan=new PlanVersion($product,$planCode,$name.' Standard V1',1,intdiv($base*$rate,100),$coverages[$category],'Demo figures only. No real coverage, terms or binding quote.');
                    $this->em->persist($plan);$this->em->flush();$created++;
                }
            }
        }
        $output->writeln('Created '.$created.' fictional plans.'); return Command::SUCCESS;
    }
}
