<?php
declare(strict_types=1);
namespace App\Service\Insurance;

final class LocalMotorSandboxAdapter implements SandboxProviderAdapter
{
    public const PROVIDERS=['HORIZON','LUMINA','ATLAS'];
    public function supports(string $provider,string $plan): bool
    {
        return in_array($provider,self::PROVIDERS,true)&&$plan===$provider.'-MOTOR-V1';
    }
    private function reference(string $provider,string $key): string
    {
        if(!in_array($provider,self::PROVIDERS,true)||!preg_match('/^[a-f0-9]{32}$/D',$key))throw new \DomainException('Invalid sandbox key.');
        return 'SBOX-'.strtoupper(substr(hash('sha256',$provider.':'.$key),0,32));
    }
    public function submit(string $provider,string $plan,int $premium,string $key,string $scenario,int $attempt): array
    {
        if(!$this->supports($provider,$plan)||$premium<1||$attempt<1||!in_array($scenario,['SUCCESS','TIMEOUT_ONCE','REJECT','UNAVAILABLE'],true))throw new \DomainException('Unsupported sandbox submission.');
        $reference=$this->reference($provider,$key);
        if($scenario==='UNAVAILABLE'||($scenario==='TIMEOUT_ONCE'&&$attempt===1))return ['code'=>'SIMULATED_TIMEOUT','reference'=>null];
        // Every retry uses the original stable key and receives exactly the same reference.
        return ['code'=>'SIMULATED_RECEIVED','reference'=>$reference];
    }
    public function lookup(string $provider,string $reference,string $key,string $scenario): string
    {
        if(!hash_equals($this->reference($provider,$key),$reference)||!in_array($scenario,['SUCCESS','TIMEOUT_ONCE','REJECT'],true))throw new \DomainException('Unknown sandbox reference.');
        return $scenario==='REJECT'?'REJECTED':'ACCEPTED';
    }
}
