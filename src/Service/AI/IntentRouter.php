<?php
declare(strict_types=1);
namespace App\Service\AI;
final class IntentRouter
{
    private const ROUTES=[
        'COMPLIANCE'=>['ComplianceAgent','STRONG',['pdpa','consent','privacy','dnc','กฎหมาย','ข้อมูลส่วนบุคคล','ยินยอม','ถอนสิทธิ']],
        'POLICY_SERVICE'=>['PolicyServiceAgent','MEDIUM',['claim','renewal','policy','สินไหม','เคลม','ต่ออายุ','กรมธรรม์']],
        'PRODUCT_COMPARE'=>['ProductComparisonAgent','MEDIUM',['compare','premium','ราคา','เบี้ย','เปรียบเทียบ','แผนประกัน']],
        'LEAD_QUALIFICATION'=>['LeadQualificationAgent','CHEAP',['lead','qualification','ผู้สนใจ','จัดลำดับ','คัดกรอง']],
        'INSURANCE_EDUCATION'=>['InsuranceEducationAgent','CHEAP',['insurance','ประกัน','คุ้มครอง','ความเสี่ยง','exclusion']]
    ];
    public function __construct(private DemoSpecialistGateway $gateway){}
    public function route(string $question): array
    {
        $question=trim($question);
        if($question===''||mb_strlen($question)>500)throw new \DomainException('Use a short synthetic question.');
        $normalized=mb_strtolower($question);$matched=[];
        foreach(self::ROUTES as $intent=>$definition){
            foreach($definition[2] as $keyword)if(mb_strpos($normalized,$keyword)!==false){$matched[]=$intent;break;}
        }
        $intent=$matched[0]??'GENERAL';$route=self::ROUTES[$intent][0]??'GeneralAgent';$tier=self::ROUTES[$intent][1]??'CHEAP';
        $length=mb_strlen($question);$complexity=($length>240||count($matched)>=3)?'COMPLEX':(($length>100||count($matched)>1)?'MEDIUM':'SIMPLE');
        if($complexity==='COMPLEX')$tier='STRONG';elseif($complexity==='MEDIUM'&&$tier==='CHEAP')$tier='MEDIUM';
        $response=$this->gateway->respond($intent);
        return ['intent'=>$intent,'route'=>$route,'tier'=>$tier,'complexity'=>$complexity,'tokens'=>(int)ceil(($length+mb_strlen($response))/4),'response'=>$response];
    }
}
