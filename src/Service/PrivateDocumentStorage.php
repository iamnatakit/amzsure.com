<?php
declare(strict_types=1);
namespace App\Service;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
final class PrivateDocumentStorage
{
    public const LIMIT=5242880;
    public const MIME=['application/pdf','image/png','image/jpeg'];
    public function __construct(#[Autowire('%kernel.project_dir%/var/private-documents')] private string $root,private DocumentCipher $cipher,private DocumentScanner $scanner) {}
    public function store(UploadedFile $file): array
    {
        if(!$file->isValid()||($size=$file->getSize())<1||$size>self::LIMIT)throw new \DomainException('Invalid file size.');
        // Read bounded bytes once: validate, scan and encrypt exactly the same content.
        $bytes=@file_get_contents($file->getPathname(),false,null,0,self::LIMIT+1);
        if(!is_string($bytes)||strlen($bytes)!==$size||strlen($bytes)>self::LIMIT)throw new \DomainException('Invalid file size.');
        $mime=(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if(!in_array($mime,self::MIME,true))throw new \DomainException('Unsupported file type.');
        $name=basename(str_replace('\\','/',$file->getClientOriginalName()));
        $name=mb_substr(preg_replace('/[\x00-\x1F\x7F]/u','',$name)??'',0,180);
        $ext=strtolower(pathinfo($name,PATHINFO_EXTENSION));
        $extensions=['application/pdf'=>['pdf'],'image/png'=>['png'],'image/jpeg'=>['jpg','jpeg']];
        if(!in_array($ext,$extensions[$mime],true)||str_contains($name,':'))throw new \DomainException('Unsupported file name.');
        if($mime==='application/pdf'&&(!str_starts_with($bytes,'%PDF-')||!str_ends_with(rtrim($bytes),"%%EOF")))throw new \DomainException('Invalid PDF envelope.');
        if($mime!=='application/pdf'){
            $image=@getimagesizefromstring($bytes);
            if(!$image||($image['mime']??null)!==$mime||$image[0]<1||$image[1]<1||$image[0]>12000||$image[1]>12000||$image[0]*$image[1]>40000000)throw new \DomainException('Invalid image dimensions.');
        }
        if(!$this->cipher->configured())throw new DocumentScanException('KEY_UNAVAILABLE');
        $scan=$this->scanner->scan($bytes);
        $key=bin2hex(random_bytes(24));$hash=hash('sha256',$bytes);
        $encrypted=$this->cipher->seal($bytes,$key,$mime,$hash,$scan);
        if(is_link($this->root)||is_link(dirname($this->root)))throw new \RuntimeException('Unsafe storage directory.');
        if(!is_dir($this->root)&&!mkdir($this->root,0700,true)&&!is_dir($this->root))throw new \RuntimeException('Cannot initialize storage.');
        $path=$this->path($key);
        $old=umask(0077);
        try{$handle=@fopen($path,'xb');}finally{umask($old);}
        if(!is_resource($handle))throw new \RuntimeException('Cannot create private document.');
        try {
            if(!chmod($path,0600)||fwrite($handle,$encrypted)!==strlen($encrypted)||!fflush($handle))throw new \RuntimeException('Cannot persist encrypted document.');
        } catch(\Throwable $e){fclose($handle);$this->remove($key);throw $e;}
        fclose($handle);
        return ['name'=>$name,'key'=>$key,'mime'=>$mime,'size'=>$size,'hash'=>$hash,'version'=>DocumentCipher::VERSION,'scan'=>$scan];
    }
    public function path(string $key): string
    {
        if(!preg_match('/^[a-f0-9]{48}$/D',$key))throw new \InvalidArgumentException('Invalid storage key.');
        return $this->root.'/'.$key;
    }
    public function remove(string $key): void { $path=$this->path($key);if(!is_link($this->root)&&!is_link(dirname($this->root))&&is_file($path)&&!is_link($path))unlink($path); }
    public function read(string $key,string $mime,int $size,string $hash,string $version,string $scan): ?string
    {
        if($version!==DocumentCipher::VERSION||!$this->scanner->permits($scan)||$size<1||$size>self::LIMIT||!in_array($mime,self::MIME,true))return null;
        $path=$this->path($key);
        if(is_link($this->root)||is_link(dirname($this->root))||!is_file($path)||is_link($path)||filesize($path)!==$size+36)return null;
        $blob=@file_get_contents($path,false,null,0,self::LIMIT+37);
        if(!is_string($blob)||strlen($blob)!==$size+36)return null;
        $plain=$this->cipher->open($blob,$key,$mime,$hash,$scan);
        return $plain!==null&&strlen($plain)===$size?$plain:null;
    }
}
