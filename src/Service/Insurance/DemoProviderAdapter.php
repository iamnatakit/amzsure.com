<?php
declare(strict_types=1);
namespace App\Service\Insurance;
use App\Entity\PlanVersion;
final class DemoProviderAdapter implements ProviderAdapter
{
    public function premium(PlanVersion $plan): int
    {
        if (!$plan->isAvailable()) throw new \DomainException('Plan is unavailable.');
        return $plan->premiumSatang;
    }
}
