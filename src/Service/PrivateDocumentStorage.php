<?php
declare(strict_types=1);
namespace App\Service;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
final class PrivateDocumentStorage
{
    public const LIMIT=5242880;
    public const MIME=['application/pdf','image/png','image/jpeg'];
    public function __construct(#[Autowire('%kernel.project_dir%/var/private-documents')] private string $root) {}
    public function store(UploadedFile $file): array
    {
        if (!$file->isValid() || ($size=$file->getSize())<1 || $size>self::LIMIT) throw new \DomainException('Invalid file size.');
        $mime=(new \finfo(FILEINFO_MIME_TYPE))->file($file->getPathname());
        if (!in_array($mime,self::MIME,true)) throw new \DomainException('Unsupported file type.');
        $name=basename(str_replace('\\','/',$file->getClientOriginalName()));
        $name=mb_substr(preg_replace('/[\x00-\x1F\x7F]/u','',$name)??'document',0,180);
        if ($name==='') $name='document';
        if (is_link($this->root)) throw new \RuntimeException('Unsafe storage directory.');
        if (!is_dir($this->root) && !mkdir($this->root,0700,true) && !is_dir($this->root)) throw new \RuntimeException('Cannot initialize storage.');
        $key=bin2hex(random_bytes(24));
        $file->move($this->root,$key); $path=$this->path($key); if(!chmod($path,0600)){ $this->remove($key); throw new \RuntimeException('Cannot protect uploaded file.'); }
        $hash=hash_file('sha256',$path);
        if (!$hash) { $this->remove($key); throw new \RuntimeException('Cannot verify uploaded file.'); }
        return ['name'=>$name,'key'=>$key,'mime'=>$mime,'size'=>$size,'hash'=>$hash];
    }
    public function path(string $key): string
    {
        if (!preg_match('/^[a-f0-9]{48}$/D',$key)) throw new \InvalidArgumentException('Invalid storage key.');
        return $this->root.'/'.$key;
    }
    public function remove(string $key): void { $path=$this->path($key);if(is_file($path)) unlink($path); }
    public function existsAndVerified(string $key,string $hash): bool
    {
        $path=$this->path($key);return !is_link($this->root) && is_file($path) && !is_link($path) && hash_equals($hash,(string)hash_file('sha256',$path));
    }
}
