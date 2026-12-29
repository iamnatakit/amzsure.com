<?php
declare(strict_types=1);
namespace App\Service\Finance;
use App\Entity\PaymentInstallment;
/** Provider boundary: a real provider must be integrated and certified separately. */
interface PaymentGateway { public function receiptKey(PaymentInstallment $installment): string; }
