<?php
declare(strict_types=1);
namespace App\Service\Operations;
use Doctrine\DBAL\Connection;
use App\Service\{DocumentScanner,DocumentCipher};
use Symfony\Component\DependencyInjection\Attribute\Autowire;
final class ReadinessChecker
{
    public const LAST_MIGRATION='DoctrineMigrations\\Version20261231080400';
    public function __construct(private Connection $db,private DeploymentSettings $settings,private DocumentScanner $scanner,private DocumentCipher $cipher,#[Autowire('%kernel.project_dir%/var')] private string $var){}
    public function checks(): array
    {
        $checks=['configuration'=>!$this->settings->errors(),'maintenance'=>!$this->settings->maintenance,'database'=>false,'schema'=>false,'storage'=>false,'document_scan_policy'=>$this->scanner->configured(),'document_key'=>$this->scanner->mode==='blocked'||$this->cipher->configured()];
        try{$checks['database']=(int)$this->db->fetchOne('SELECT 1')===1;
            $checks['schema']=1===(int)$this->db->fetchOne('SELECT COUNT(*) FROM doctrine_migration_versions WHERE version = ?', [self::LAST_MIGRATION]);
        }catch(\Throwable){}
        $path=$this->var.'/private-documents';
        $checks['storage']=!is_link($this->var)&&is_dir($this->var)&&is_writable($this->var)&&!is_link($path)&&(!file_exists($path)||(is_dir($path)&&is_writable($path)));
        return $checks;
    }
    public static function ready(array $checks): bool {return !in_array(false,$checks,true);}
}
