<?php
declare(strict_types=1);
namespace App\Service\Insurance;
use App\Entity\PlanVersion;
use Doctrine\ORM\EntityManagerInterface;
final class InsuranceGateway
{
    public const GROUPS=[
        'personal_life'=>['label'=>'Personal Life Insurance','description'=>'ประกันชีวิตบุคคล เช่น ชีวิตและสุขภาพที่ออกโดยบริษัทประกันชีวิต','categories'=>['life','personal_health_life']],
        'personal_nonlife'=>['label'=>'Personal Non-Life Insurance','description'=>'ประกันวินาศภัยบุคคล เช่น รถยนต์ บ้าน การเดินทาง และสุขภาพวินาศภัย','categories'=>['motor','personal_property','travel','personal_health_nonlife']],
        'corporate_life'=>['label'=>'Corporate Life Insurance','description'=>'ประกันชีวิตองค์กร เช่น Keyman ประกันชีวิตกลุ่ม สวัสดิการสุขภาพกลุ่มที่ออกโดยบริษัทประกันชีวิต','categories'=>['keyman','group_life','group_health_life']],
        'corporate_nonlife'=>['label'=>'Corporate Non-Life Insurance','description'=>'ประกันวินาศภัยองค์กร เช่น ทรัพย์สิน ธุรกิจหยุดชะงัก ไซเบอร์ ความรับผิด ขนส่ง วิศวกรรม และรถบริษัท','categories'=>['corporate_property','business_interruption','cyber','corporate_liability','directors_officers','marine_cargo','engineering','fleet','product_liability','group_health_nonlife']],
    ];
    public const CATEGORIES=[
        'motor'=>'รถยนต์บุคคล','life'=>'ชีวิตบุคคล',
        'personal_health_life'=>'สุขภาพบุคคล (ชีวิต)','personal_health_nonlife'=>'สุขภาพบุคคล (วินาศภัย)',
        'personal_property'=>'บ้านและทรัพย์สินบุคคล','travel'=>'การเดินทาง',
        'keyman'=>'Keyman / ประกันชีวิตบุคคลสำคัญ','group_life'=>'ประกันชีวิตกลุ่ม','group_health_life'=>'สุขภาพกลุ่ม (ชีวิต)',
        'corporate_property'=>'ทรัพย์สินองค์กร','business_interruption'=>'ธุรกิจหยุดชะงัก','cyber'=>'ไซเบอร์องค์กร',
        'corporate_liability'=>'ความรับผิดต่อบุคคลภายนอก','directors_officers'=>'ความรับผิดกรรมการและผู้บริหาร (D&O)',
        'marine_cargo'=>'สินค้าระหว่างขนส่ง','engineering'=>'วิศวกรรมและเครื่องจักร','fleet'=>'รถยนต์บริษัท',
        'product_liability'=>'ความรับผิดจากผลิตภัณฑ์','group_health_nonlife'=>'สุขภาพกลุ่ม (วินาศภัย)',
        'health'=>'สุขภาพ (Demo เดิม: ไม่ระบุประเภทผู้รับประกัน)','business'=>'ธุรกิจ / Keyman (Demo เดิม: ยังไม่แยกประเภท)',
    ];
    public static function groupFor(string $category): ?string
    {
        foreach(self::GROUPS as $key=>$group) if(in_array($category,$group['categories'],true)) return $key;
        return null; // Historical ambiguous categories are not reclassified.
    }
    public function __construct(private EntityManagerInterface $em,private DemoProviderAdapter $adapter) {}
    public function availablePlans(string $category='',string $group=''): array
    {
        if(($category!==''&&!isset(self::CATEGORIES[$category]))||($group!==''&&!isset(self::GROUPS[$group]))||($category!==''&&$group!==''&&self::groupFor($category)!==$group))throw new \InvalidArgumentException('Invalid catalog filter.');
        $qb=$this->em->getRepository(PlanVersion::class)->createQueryBuilder('p')
            ->join('p.product','pr')->join('pr.insurer','i')->addSelect('pr','i')
            ->andWhere('p.active=true AND pr.active=true AND i.active=true')
            ->orderBy('p.premiumSatang','ASC')->addOrderBy('p.id','ASC')->setMaxResults(100);
        if (isset(self::CATEGORIES[$category])) $qb->andWhere('pr.category=:cat')->setParameter('cat',$category);
        if($group!=='')$qb->andWhere('pr.category IN (:groupCategories)')->setParameter('groupCategories',self::GROUPS[$group]['categories']);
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
