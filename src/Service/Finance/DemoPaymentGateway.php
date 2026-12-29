<?php
declare(strict_types=1);
namespace App\Service\Finance;
use App\Entity\PaymentInstallment;
final class DemoPaymentGateway implements PaymentGateway
{
    public function receiptKey(PaymentInstallment $installment): string
    {
        if (!$installment->id) throw new \DomainException('Missing installment.');
        return 'DEMO-RECEIPT-'.$installment->id;
    }
}
