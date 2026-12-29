<?php
declare(strict_types=1);
namespace App\Service\Insurance;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
final class SandboxWebhookSigner
{
    public function __construct(#[Autowire('%env(APP_SANDBOX_WEBHOOK_SECRET)%')] private string $secret){}
    public function enabled(): bool
    {
        return strlen($this->secret)>=32&&strlen($this->secret)<=256&&count(array_unique(str_split($this->secret)))>=12&&!preg_match('/replace|placeholder|example/i',$this->secret);
    }
    public function sign(string $timestamp,string $body): string
    {
        if(!$this->enabled())throw new \LogicException('Sandbox webhook secret not configured.');
        return hash_hmac('sha256',$timestamp.'.'.$body,$this->secret);
    }
    public function verify(string $timestamp,string $body,string $signature): bool
    {
        return $this->enabled()&&preg_match('/^[0-9]{10}$/D',$timestamp)===1&&abs(time()-(int)$timestamp)<=300
            &&preg_match('/^[a-f0-9]{64}$/D',$signature)===1&&hash_equals($this->sign($timestamp,$body),$signature);
    }
}
