<?php
declare(strict_types=1);
namespace App\Service\Operations;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class DeploymentSettings
{
    public const VERSION='0.5.0-rc.1';
    public function __construct(
        #[Autowire('%kernel.environment%')] public readonly string $environment,
        #[Autowire('%kernel.debug%')] public readonly bool $debug,
        #[Autowire('%env(APP_MODE)%')] public readonly string $mode,
        #[Autowire('%env(APP_DEPLOYMENT)%')] public readonly string $deployment,
        #[Autowire('%env(APP_SECRET)%')] private readonly string $secret,
        #[Autowire('%env(DATABASE_URL)%')] private readonly string $databaseUrl,
        #[Autowire('%env(APP_ALLOWED_HOSTS)%')] private readonly string $allowedHosts,
        #[Autowire('%env(APP_TRUSTED_PROXIES)%')] private readonly string $trustedProxies,
        #[Autowire('%env(bool:APP_MAINTENANCE)%')] public readonly bool $maintenance,
    ){}
    public function hosts(): array {return array_values(array_filter(array_map(fn($s)=>strtolower(trim($s)),explode(',',$this->allowedHosts))));}
    public function hostAllowed(string $host): bool {return in_array(strtolower($host),$this->hosts(),true);}
    /** Return safe error codes only, not configuration values. */
    public function errors(): array
    {
        $errors=[];
        if($this->mode!=='demo')$errors[]='LIVE_MODE_UNSUPPORTED';
        if(!in_array($this->deployment,['local','staging'],true))$errors[]='LIVE_DEPLOYMENT_UNSUPPORTED';
        if($this->environment!=='prod'){if($this->deployment==='staging')$errors[]='STAGING_REQUIRES_PROD_RUNTIME';return $errors;}
        if($this->deployment!=='staging')$errors[]='EXPLICIT_STAGING_REQUIRED';
        if($this->debug)$errors[]='DEBUG_MUST_BE_OFF';
        if(strlen($this->secret)<32||preg_match('/(change.?me|example|placeholder|test.only|generated.secret|replace)/i',$this->secret)||count(array_unique(str_split($this->secret)))<12)$errors[]='STRONG_SECRET_REQUIRED';
        $db=parse_url($this->databaseUrl);
        if(!is_array($db)||($db['scheme']??'')!=='mysql'||empty($db['host'])||empty($db['user'])||strtolower($db['user'])==='root'||empty($db['pass'])||empty(trim($db['path']??'','/')))$errors[]='MYSQL_NONROOT_REQUIRED';
        $hosts=$this->hosts();if(!$hosts)$errors[]='HOST_ALLOWLIST_REQUIRED';
        foreach($hosts as $host)if(!preg_match('/^[a-z0-9](?:[a-z0-9.-]{0,251}[a-z0-9])?$/D',$host)||str_contains($host,'..')){$errors[]='INVALID_HOST_ALLOWLIST';break;}
        foreach(explode(',',$this->trustedProxies) as $proxy){
            $proxy=trim($proxy);if($proxy==='')continue;
            // Only explicit individual proxy IPs. Never wildcard or all remote addresses.
            if(!filter_var($proxy,FILTER_VALIDATE_IP)||in_array($proxy,['0.0.0.0','::'],true)){$errors[]='INVALID_TRUSTED_PROXY';break;}
        }
        return $errors;
    }
    public function stagingReady(): bool {return $this->environment==='prod' && $this->deployment==='staging' && !$this->errors();}
}
