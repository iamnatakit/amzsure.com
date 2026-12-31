<?php
declare(strict_types=1);
namespace App\Security;

final class RecoveryCodes
{
    public const COUNT=10;
    public static function generate(int $accountId): array
    {
        $codes=[];$hashes=[];
        for($i=0;$i<self::COUNT;$i++){
            $code=implode('-',str_split(strtoupper(bin2hex(random_bytes(16))),8));
            $codes[]=$code;$hashes[]=self::digest($accountId,$code);
        }
        return ['codes'=>$codes,'hashes'=>json_encode($hashes,JSON_THROW_ON_ERROR)];
    }
    private static function digest(int $id,string $code): string
    {
        return hash('sha256','amzsure/recovery/v1/'.$id.'/'.strtoupper(str_replace('-','',trim($code))));
    }
    public static function consume(int $id,?string $stored,string $code): ?string
    {
        if($stored===null||strlen($code)>40||!preg_match('/^[a-fA-F0-9]{8}(?:-[a-fA-F0-9]{8}){3}$/D',trim($code)))return null;
        $hashes=json_decode($stored,true);
        if(!is_array($hashes)||!array_is_list($hashes)||count($hashes)>self::COUNT)return null;
        $candidate=self::digest($id,$code);$found=false;$remaining=[];
        foreach($hashes as $hash){
            if(!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash))return null;
            if(hash_equals($hash,$candidate)){$found=true;continue;}
            $remaining[]=$hash;
        }
        return $found?json_encode($remaining,JSON_THROW_ON_ERROR):null;
    }
    public static function count(?string $stored): int
    {
        $hashes=$stored===null?null:json_decode($stored,true);
        return is_array($hashes)&&array_is_list($hashes)?count($hashes):0;
    }
}
