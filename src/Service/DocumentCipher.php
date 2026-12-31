<?php
declare(strict_types=1);
namespace App\Service;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
final class DocumentCipher
{
    public const VERSION='gcm1';
    private const MAGIC="AMZDOC1\0";
    public function __construct(#[Autowire('%env(APP_SECRET)%')] private readonly string $secret){}
    public function configured(): bool {return strlen($this->secret)>=32;}
    private function key(string $key): string {return hash_hkdf('sha256',$this->secret,32,'amzsure/documents/v1/'.$key);}
    private function aad(string $key,string $mime,string $hash,string $scan): string {return self::MAGIC.$key.'|'.$mime.'|'.$hash.'|'.$scan;}
    public function seal(string $bytes,string $key,string $mime,string $hash,string $scan): string
    {
        if(!$this->configured())throw new \RuntimeException('Document encryption key unavailable.');
        $nonce=random_bytes(12);$tag='';
        $cipher=openssl_encrypt($bytes,'aes-256-gcm',$this->key($key),OPENSSL_RAW_DATA,$nonce,$tag,$this->aad($key,$mime,$hash,$scan),16);
        if($cipher===false||strlen($tag)!==16)throw new \RuntimeException('Document encryption unavailable.');
        return self::MAGIC.$nonce.$tag.$cipher;
    }
    public function open(string $blob,string $key,string $mime,string $hash,string $scan): ?string
    {
        if(!$this->configured()||!str_starts_with($blob,self::MAGIC)||strlen($blob)<37)return null;
        $plain=openssl_decrypt(substr($blob,36),'aes-256-gcm',$this->key($key),OPENSSL_RAW_DATA,substr($blob,8,12),substr($blob,20,16),$this->aad($key,$mime,$hash,$scan));
        return is_string($plain)&&hash_equals($hash,hash('sha256',$plain))?$plain:null;
    }
}
