<?php
declare(strict_types=1);
namespace App\Service\Insurance;
use App\Entity\PlanVersion;
use Doctrine\ORM\EntityManagerInterface;
final class InsuranceGateway
{
    public const CATEGORIES=['motor'=>'รถยนต์','health'=>'สุขภาพ','life'=>'ชีวิต','business'=>'ธุรกิจ / Keyman'];
    public function __construct(private EntityManagerInterface $em,private DemoProviderAdapter $adapter) {}
    public function availablePlans(string $category=''): array
    {
        $qb=$this->em->getRepository(PlanVersion::class)->createQueryBuilder('p')
            ->join('p.product','pr')->join('pr.insurer','i')
            ->andWhere('p.active=true AND pr.active=true AND i.active=true')
            ->orderBy('p.premiumSatang','ASC')->addOrderBy('p.id','ASC')->setMaxResults(100);
        if (isset(self::CATEGORIES[$category])) $qb->andWhere('pr.category=:cat')->setParameter('cat',$category);
        return $qb->getQuery()->getResult();
    }
    public function getPlan(int $id): ?PlanVersion
    {
        $plan=$this->em->find(PlanVersion::class,$id);
        return $plan instanceof PlanVersion && $plan->isAvailable()?$plan:null;
    }
    public function premium(PlanVersion $plan): int { return $this->adapter->premium($plan); }
    public static function parseBaht(string $value): int
    {
        $value=trim($value);
        if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D',$value)) throw new \InvalidArgumentException('Invalid amount.');
        [$whole,$fraction]=array_pad(explode('.',$value,2),2,'0'); $satang=(int)$whole*100+(int)str_pad($fraction,2,'0');
        if ($satang>2000000000) throw new \InvalidArgumentException('Amount outside demo range.');
        return $satang;
    }
}
