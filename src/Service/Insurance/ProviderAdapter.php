<?php
declare(strict_types=1);
namespace App\Service\Insurance;
use App\Entity\PlanVersion;
interface ProviderAdapter
{
    /** Amount in THB minor units. No sensitive input is accepted by the demo adapter. */
    public function premium(PlanVersion $plan): int;
}
