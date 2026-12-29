<?php
declare(strict_types=1);
namespace App\Service\AI;
/** Local specialist response handlers, not generative LLM calls. */
final class DemoSpecialistGateway implements AiGateway
{
    public function respond(string $intent): string
    {
        return match($intent) {
            'COMPLIANCE'=>$this->compliance(),
            'POLICY_SERVICE'=>$this->policy(),
            'PRODUCT_COMPARE'=>$this->comparison(),
            'LEAD_QUALIFICATION'=>$this->lead(),
            'INSURANCE_EDUCATION'=>$this->education(),
            default=>'โปรดระบุหัวข้อที่ต้องการ เช่น ความรู้ประกัน เปรียบเทียบแผน การติดตามกรมธรรม์ หรือสิทธิข้อมูลส่วนบุคคล ผู้ช่วยนี้เป็นการสาธิตและไม่ให้คำแนะนำเฉพาะบุคคล'
        };
    }
    private function compliance(): string {return 'Compliance Agent: ตรวจวัตถุประสงค์และสถานะสิทธิการติดต่อก่อนใช้ข้อมูล หากถอนความยินยอมหรือติด DNC ให้หยุดส่งข้อความและส่งต่อผู้รับผิดชอบตรวจสอบ ผู้ช่วยนี้ไม่ใช่คำวินิจฉัยทางกฎหมาย';}
    private function policy(): string {return 'Policy Service Agent: ใช้รายการกรมธรรม์ ต่ออายุ และสินไหมจำลองเพื่อตรวจสถานะ เอกสารจริง เงื่อนไขและการอนุมัติต้องยืนยันจากบริษัทประกันหรือผู้รับผิดชอบ ไม่รับประกันผลการเคลม';}
    private function comparison(): string {return 'Product Comparison Agent: เปรียบเทียบประเภทความคุ้มครอง เบี้ย ข้อยกเว้น วงเงินและเงื่อนไขใน Marketplace จำลอง ตัวเลขสาธิตไม่ใช่ข้อเสนอจริง และระบบไม่ตัดสินความเหมาะสมเฉพาะบุคคล';}
    private function lead(): string {return 'Lead Qualification Agent: ใช้ Lead Pipeline และข้อมูลความพร้อมที่บันทึกไว้เพื่อจัดลำดับงานทดสอบเท่านั้น ให้เจ้าหน้าที่ตรวจสอบผลก่อนติดต่อลูกค้า ห้ามใช้คะแนนเพื่อปฏิเสธประกันหรือกำหนดสิทธิ';}
    private function education(): string {return 'Insurance Education Agent: ประกันคือการจัดการความเสี่ยงตามเงื่อนไขสัญญา ควรทำความเข้าใจความคุ้มครอง ข้อยกเว้น ระยะเวลาและเบี้ยก่อนพิจารณา ให้ผู้ได้รับอนุญาตตรวจสอบข้อมูลจริงก่อนตัดสินใจ';}
}
