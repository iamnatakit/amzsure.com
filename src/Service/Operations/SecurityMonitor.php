<?php
declare(strict_types=1);
namespace App\Service\Operations;
use App\Service\DocumentScanner;
use Doctrine\DBAL\Connection;

final class SecurityMonitor
{
    public const ACTIONS=[
        'auth.login_failure','auth.login_success','auth.password_verified','auth.password_changed','auth.password_change_failed',
        'auth.mfa_enabled','auth.mfa_verified','auth.mfa_failed','auth.mfa_setup_failed','auth.mfa_recovered',
        'auth.recovery_code_used','auth.recovery_code_failed','auth.recovery_codes_issued','auth.recovery_codes_failed',
        'document.uploaded_demo','document.downloaded_demo','document.validation_rejected','document.scan_rejected',
        'document.scan_test_rejected','document.scan_unavailable','document.malware_detected','document.download_blocked',
        'account.created','account.created_cli','account.updated'
    ];
    private const RULES=[
        ['LOGIN_FAILURE_BURST','WARNING',15,5,['auth.login_failure']],
        ['MFA_FAILURE_BURST','WARNING',15,5,['auth.mfa_failed','auth.recovery_code_failed','auth.mfa_setup_failed']],
        ['PASSWORD_FAILURE_BURST','WARNING',15,3,['auth.password_change_failed','auth.recovery_codes_failed']],
        ['RECOVERY_ACTIVITY','WARNING',1440,1,['auth.recovery_code_used','auth.mfa_recovered']],
        ['DOCUMENT_MALWARE_DETECTED','CRITICAL',1440,1,['document.malware_detected']],
        ['DOCUMENT_SCAN_FAILURE','WARNING',15,1,['document.scan_unavailable','document.scan_rejected']],
        ['DOCUMENT_INTEGRITY_OR_POLICY_BLOCK','WARNING',1440,1,['document.download_blocked']],
        ['DOCUMENT_REJECTION_BURST','WARNING',15,5,['document.validation_rejected','document.scan_test_rejected']],
    ];
    public function __construct(private Connection $db,private ReadinessChecker $readiness,private DocumentScanner $scanner){}
    public function snapshot(): array
    {
        $now=new \DateTimeImmutable();
        $base=['release'=>DeploymentSettings::VERSION,'generated_at'=>$now->format(DATE_ATOM),'scope'=>'demo_staging','status'=>'UNAVAILABLE','scanner'=>'UNKNOWN','checks'=>[],'counts'=>[],'alerts'=>[]];
        try{
            $checks=$this->readiness->checks();$base['checks']=$checks;
            if(!ReadinessChecker::ready($checks))return $base;
            $base['scanner']=$this->scanner->health();
            $marks=implode(',',array_fill(0,count(self::ACTIONS),'?'));
            $rows=$this->db->fetchAllAssociative("SELECT action, COUNT(*) AS c24, SUM(CASE WHEN occurred_at >= ? THEN 1 ELSE 0 END) AS c15 FROM audit_events WHERE occurred_at >= ? AND occurred_at <= ? AND action IN ($marks) GROUP BY action",[
                $now->modify('-15 minutes')->format('Y-m-d H:i:s'),$now->modify('-24 hours')->format('Y-m-d H:i:s'),$now->format('Y-m-d H:i:s'),...self::ACTIONS
            ]);
            $counts=array_fill_keys(self::ACTIONS,['last_15m'=>0,'last_24h'=>0]);
            foreach($rows as $row)if(isset($counts[$row['action']]))$counts[$row['action']]=['last_15m'=>(int)$row['c15'],'last_24h'=>(int)$row['c24']];
            $alerts=[];
            foreach(self::RULES as [$code,$severity,$minutes,$threshold,$actions]){
                $total=0;$window=$minutes===15?'last_15m':'last_24h';
                foreach($actions as $action)$total+=$counts[$action][$window];
                if($total>=$threshold)$alerts[]=['code'=>$code,'severity'=>$severity,'window_minutes'=>$minutes,'count'=>$total,'threshold'=>$threshold];
            }
            if(in_array($base['scanner'],['CLAMD_UNAVAILABLE','INVALID_CONFIG'],true))$alerts[]=['code'=>'SCANNER_UNREACHABLE','severity'=>'WARNING','window_minutes'=>0,'count'=>1,'threshold'=>1];
            $base['counts']=$counts;$base['alerts']=$alerts;$base['status']=$alerts?'ALERT':'OK';
            return $base;
        }catch(\Throwable){return $base;}
    }
}
