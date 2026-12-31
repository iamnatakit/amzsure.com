<?php
declare(strict_types=1);
namespace App\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class MfaSecretVault
{
    public function __construct(#[Autowire('%env(APP_SECRET)%')] private readonly string $appSecret){}
    private function key(): string {return hash_hkdf('sha256',$this->appSecret,32,'amzsure/mfa/v1');}
    private function aad(int $accountId): string {return 'amzsure/mfa/v1/account/'.$accountId;}
    public function seal(string $secret,int $accountId): string
    {
        if(strlen($secret)!==20)throw new \InvalidArgumentException('Invalid MFA key length.');
        $nonce=random_bytes(12);$tag='';
        $cipher=openssl_encrypt($secret,'aes-256-gcm',$this->key(),OPENSSL_RAW_DATA,$nonce,$tag,$this->aad($accountId),16);
        if($cipher===false||strlen($tag)!==16)throw new \RuntimeException('MFA key encryption unavailable.');
        return 'v1.'.base64_encode($nonce.$tag.$cipher);
    }
    public function open(string $sealed,int $accountId): ?string
    {
        if(!str_starts_with($sealed,'v1.'))return null;
        $raw=base64_decode(substr($sealed,3),true);
        if($raw===false||strlen($raw)!==48)return null;
        $plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',$this->key(),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),$this->aad($accountId));
        return is_string($plain)&&strlen($plain)===20?$plain:null;
    }
}
