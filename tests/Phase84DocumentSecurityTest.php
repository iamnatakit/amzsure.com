<?php
declare(strict_types=1);
namespace App\Tests;
use App\Service\{DocumentCipher,DocumentScanner,DocumentScanException,PrivateDocumentStorage};
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class Phase84DocumentSecurityTest extends TestCase
{
    public function testEncryptedStorageTamperingAndLegacyDenial(): void
    {
        $root=sys_get_temp_dir().'/amzsure-doc-'.bin2hex(random_bytes(10));mkdir($root,0700);
        $source=$root.'/sample.pdf';$bytes="%PDF-1.4\n% Synthetic document\n%%EOF\n";file_put_contents($source,$bytes);
        $cipher=new DocumentCipher('synthetic test key for unit tests only');
        $storage=new PrivateDocumentStorage($root.'/private',$cipher,new DocumentScanner('demo',''));
        $data=$storage->store(new UploadedFile($source,'sample.pdf','application/pdf',null,true));
        $path=$storage->path($data['key']);$encrypted=file_get_contents($path);
        try {
            self::assertNotSame($bytes,$encrypted);self::assertSame(0600,fileperms($path)&0777);
            $read=fn($store,$version,$scan)=>$store->read($data['key'],$data['mime'],$data['size'],$data['hash'],$version,$scan);
            self::assertSame($bytes,$read($storage,$data['version'],$data['scan']));
            self::assertNull($read($storage,'legacy','LEGACY'));
            self::assertNull($read(new PrivateDocumentStorage($root.'/private',new DocumentCipher('wrong test key for unit tests only 123'),new DocumentScanner('demo','')),$data['version'],$data['scan']));
            self::assertNull($read(new PrivateDocumentStorage($root.'/private',$cipher,new DocumentScanner('clamd','/run/clamav/clamd.sock')),$data['version'],$data['scan']));
            $encrypted[40]=chr(ord($encrypted[40])^1);file_put_contents($path,$encrypted);
            self::assertNull($read($storage,$data['version'],$data['scan']));
        } finally {$storage->remove($data['key']);unlink($source);rmdir($root.'/private');rmdir($root);}
    }
    public function testScannerFailClosedAndProtocol(): void
    {
        self::assertSame(DocumentScanner::CLEAN,DocumentScanner::classify("stream: OK\0"));
        self::assertSame(DocumentScanner::DEMO,(new DocumentScanner('demo',''))->scan('test fixture'));
        foreach(["stream: Eicar-Test-Signature FOUND\0","stream: error ERROR\0","stream: OK","unknown\0"] as $reply){
            try{DocumentScanner::classify($reply);self::fail('Unsafe scan accepted.');}catch(DocumentScanException $e){self::assertContains($e->getMessage(),['MALWARE_DETECTED','SCANNER_UNAVAILABLE']);}
        }
        self::assertFalse((new DocumentScanner('clamd','tcp://external.invalid'))->configured());
        self::assertSame('BLOCKED',(new DocumentScanner('blocked',''))->health());
        self::assertSame('DEMO_ONLY',(new DocumentScanner('demo',''))->health());
        self::assertSame('CLAMD_UNAVAILABLE',(new DocumentScanner('clamd','/nonexistent/amzsure.sock'))->health());
        foreach([new DocumentScanner('blocked',''),new DocumentScanner('clamd','/nonexistent/amzsure.sock'),new DocumentScanner('demo','')] as $scanner){
            try{$scanner->scan('EICAR-STANDARD-ANTIVIRUS-TEST-FILE');self::fail('Unsafe scan accepted.');}catch(DocumentScanException $e){self::assertContains($e->getMessage(),['SCANNER_UNAVAILABLE','REJECTED_TEST_SIGNATURE']);}
        }
    }
    public function testRejectedFileIsNotPersisted(): void
    {
        $root=sys_get_temp_dir().'/amzsure-reject-'.bin2hex(random_bytes(10));mkdir($root,0700);
        $source=$root.'/sample.pdf';$storage=new PrivateDocumentStorage($root.'/private',new DocumentCipher('synthetic test key for unit tests only'),new DocumentScanner('demo',''));
        try{
            foreach([['sample.pdf','invalid content'],['sample.php',"%PDF-1.4\n%%EOF\n"],['sample.pdf',"%PDF-1.4\nEICAR-STANDARD-ANTIVIRUS-TEST-FILE\n%%EOF\n"]] as [$name,$bytes]){
                file_put_contents($source,$bytes);
                try{$storage->store(new UploadedFile($source,$name,null,null,true));self::fail('Unsafe file accepted.');}catch(\DomainException){self::assertDirectoryDoesNotExist($root.'/private');}
            }
        }finally{unlink($source);rmdir($root);}
    }
}
