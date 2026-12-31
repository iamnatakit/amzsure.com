<?php
declare(strict_types=1);
namespace App\Security;

final class Totp
{
    private const ALPHABET='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    public static function base32(string $bytes): string
    {
        $buffer=0;$bits=0;$out='';
        foreach(str_split($bytes) as $byte){
            $buffer=($buffer<<8)|ord($byte);$bits+=8;
            while($bits>=5){$bits-=5;$out.=self::ALPHABET[($buffer>>$bits)&31];}
            $buffer&=(1<<$bits)-1;
        }
        if($bits)$out.=self::ALPHABET[($buffer<<(5-$bits))&31];
        return $out;
    }
    public static function code(string $secret,int $step): string
    {
        $mac=hash_hmac('sha1',pack('N2',intdiv($step,4294967296),$step%4294967296),$secret,true);
        $offset=ord($mac[19])&15;
        $value=unpack('N',substr($mac,$offset,4))[1]&0x7fffffff;
        return str_pad((string)($value%1000000),6,'0',STR_PAD_LEFT);
    }
    public static function match(string $secret,string $code,int $unix): ?int
    {
        if(!preg_match('/^[0-9]{6}$/D',$code))return null;
        $step=intdiv($unix,30);
        foreach([$step,$step-1,$step+1] as $candidate){
            if($candidate>=0&&hash_equals(self::code($secret,$candidate),$code))return $candidate;
        }
        return null;
    }
}
