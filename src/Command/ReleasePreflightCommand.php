<?php
declare(strict_types=1);
namespace App\Command;
use App\Service\Operations\{DeploymentSettings,ReadinessChecker};
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputInterface,InputOption};
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name:'app:release:preflight',description:'Evaluate the local/demo or staging release gate; live mode is blocked')]
final class ReleasePreflightCommand extends Command
{
    public const LIVE_BLOCKERS=['insurer_contracts_and_api_certification','payment_gateway_and_reconciliation','approved_messaging_and_llm_providers','license_and_compliance_review','mfa_recovery_and_separation_of_duties','privacy_lifecycle_and_malware_scanning','independent_pentest_and_production_load_uat','operator_backup_restore_and_monitoring_signoff'];
    public function __construct(private DeploymentSettings $settings,private ReadinessChecker $readiness){parent::__construct();}
    protected function configure(): void {$this->addOption('target',null,InputOption::VALUE_REQUIRED,'demo, staging or live','demo')->addOption('config-only',null,InputOption::VALUE_NONE,'Check configuration and extensions before database migration');}
    protected function execute(InputInterface $input,OutputInterface $output): int
    {
        $target=(string)$input->getOption('target');
        if(!in_array($target,['demo','staging','live'],true)){$output->writeln('Invalid target.');return Command::INVALID;}
        $errors=$this->settings->errors();$checks=$input->getOption('config-only')?['configuration'=>!$errors,'maintenance'=>!$this->settings->maintenance]:$this->readiness->checks();
        foreach(['ctype','iconv','pdo','mbstring','intl','openssl','fileinfo'] as $ext)$checks['extension_'.$ext]=extension_loaded($ext);
        if($target==='staging'){$checks['production_runtime']=$this->settings->stagingReady();$checks['extension_pdo_mysql']=extension_loaded('pdo_mysql');}
        $pass=$target!=='live' && ReadinessChecker::ready($checks);
        $output->writeln(json_encode(['release'=>DeploymentSettings::VERSION,'target'=>$target,'result'=>$pass?'READY_FOR_DEMO':'BLOCKED','checks'=>$checks,'configuration_errors'=>$errors,'live_blockers'=>self::LIVE_BLOCKERS],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
        return $pass?Command::SUCCESS:Command::FAILURE;
    }
}
