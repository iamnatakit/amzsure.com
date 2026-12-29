<?php
declare(strict_types=1);
namespace App\Service;
final class DemoPremiumCalculator
{
    public const PRODUCTS = ['motor' => 'รถยนต์', 'health' => 'สุขภาพ', 'life' => 'ชีวิต', 'business' => 'ธุรกิจ'];
    public const PLANS = ['horizon' => 'Horizon Demo', 'lumina' => 'Lumina Demo', 'atlas' => 'Atlas Demo'];
    public function estimate(string $product, string $plan): int
    {
        $base = ['motor'=>1450000, 'health'=>2280000, 'life'=>3600000, 'business'=>2750000];
        $rates = ['horizon'=>94, 'lumina'=>100, 'atlas'=>113];
        if (!isset($base[$product], $rates[$plan])) {
            throw new \InvalidArgumentException('Invalid demo product or plan');
        }
        return intdiv($base[$product] * $rates[$plan], 100);
    }
}
