<?php
declare(strict_types=1);
namespace App\Service;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class DocumentScanner
{
    public const DEMO='DEMO_CHECKED';
    public const CLEAN='CLAMD_CLEAN';
    public function __construct(
        #[Autowire('%env(APP_DOCUMENT_SCAN_MODE)%')] public readonly string $mode,
        #[Autowire('%env(APP_DOCUMENT_CLAMD_SOCKET)%')] private readonly string $socket,
    ){}
    public function configured(): bool
    {
        return in_array($this->mode,['blocked','demo'],true)||($this->mode==='clamd'&&preg_match('#^/[a-zA-Z0-9_./-]{1,100}$#D',$this->socket)&&!str_contains($this->socket,'..'));
    }
    // Reachability only: PONG does not attest signature currency or scan quality.
    public function health(): string
    {
        if(!$this->configured())return 'INVALID_CONFIG';
        if($this->mode==='blocked')return 'BLOCKED';
        if($this->mode==='demo')return 'DEMO_ONLY';
        $stream=@stream_socket_client('unix://'.$this->socket,$errno,$error,2,STREAM_CLIENT_CONNECT);
        if(!is_resource($stream))return 'CLAMD_UNAVAILABLE';
        try{
            stream_set_timeout($stream,2);
            $this->write($stream,"zPING\0",microtime(true)+2);
            $reply='';
            while(strlen($reply)<32){
                $chunk=@fread($stream,32-strlen($reply));
                if($chunk===false||$chunk==='')break;
                $reply.=$chunk;
                if(str_contains($reply,"\0"))break;
            }
            return $reply==="PONG\0"?'CLAMD_REACHABLE':'CLAMD_UNAVAILABLE';
        }catch(DocumentScanException){return 'CLAMD_UNAVAILABLE';}
        finally{fclose($stream);}
    }
    public function permits(string $status): bool
    {
        return $this->configured()&&(($this->mode==='demo'&&$status===self::DEMO)||($this->mode==='clamd'&&$status===self::CLEAN));
    }
    public function scan(string $bytes): string
    {
        if(!$this->configured()||$this->mode==='blocked')throw new DocumentScanException('SCANNER_UNAVAILABLE');
        if($this->mode==='demo'){
            // Synthetic fixture check, NOT an antivirus engine.
            if(str_contains($bytes,'EICAR-STANDARD-ANTIVIRUS-TEST-FILE'))throw new DocumentScanException('REJECTED_TEST_SIGNATURE');
            return self::DEMO;
        }
        $stream=@stream_socket_client('unix://'.$this->socket,$errno,$error,3,STREAM_CLIENT_CONNECT);
        if(!is_resource($stream))throw new DocumentScanException('SCANNER_UNAVAILABLE');
        try{
            stream_set_timeout($stream,3);
            $deadline=microtime(true)+10;
            $this->write($stream,"zINSTREAM\0",$deadline);
            for($pos=0,$len=strlen($bytes);$pos<$len;$pos+=65536){
                $chunk=substr($bytes,$pos,65536);
                $this->write($stream,pack('N',strlen($chunk)).$chunk,$deadline);
            }
            $this->write($stream,pack('N',0),$deadline);
            $reply='';
            while(strlen($reply)<4096&&microtime(true)<$deadline){
                $part=@fread($stream,4096-strlen($reply));
                if($part===false||$part==='')break;
                $reply.=$part;
                if(str_contains($reply,"\0"))break;
            }
            return self::classify($reply);
        } finally {fclose($stream);}
    }
    private function write($stream,string $data,float $deadline): void
    {
        $pos=0;$length=strlen($data);
        while($pos<$length&&microtime(true)<$deadline){
            $written=@fwrite($stream,substr($data,$pos));
            if($written===false||$written===0)break;
            $pos+=$written;
        }
        if($pos!==$length)throw new DocumentScanException('SCANNER_UNAVAILABLE');
    }
    public static function classify(string $reply): string
    {
        if($reply==="stream: OK\0")return self::CLEAN;
        if(preg_match('/^stream: [^\x00\r\n]{1,200} FOUND\x00$/D',$reply))throw new DocumentScanException('MALWARE_DETECTED');
        throw new DocumentScanException('SCANNER_UNAVAILABLE');
    }
}
