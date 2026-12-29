<?php
declare(strict_types=1);
namespace App\Service\Insurance;

/**
 * Local motor-provider contract. Only fictional product codes, minor-unit figures
 * and opaque integration keys; no customer, vehicle, document or payment data.
 */
interface SandboxProviderAdapter
{
    public function supports(string $provider,string $plan): bool;
    /** @return array{code:string,reference:?string} */
    public function submit(string $provider,string $plan,int $premium,string $key,string $scenario,int $attempt): array;
    public function lookup(string $provider,string $reference,string $key,string $scenario): string;
}
