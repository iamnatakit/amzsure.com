<?php
declare(strict_types=1);
namespace App\Service\AI;
use App\Entity\Lead;
use App\Service\Insurance\InsuranceGateway;
final class QualificationScorer
{
    public function score(Lead $lead): array
    {
        if(in_array($lead->status,['CLOSED','CONVERTED'],true))return ['score'=>0,'priority'=>'NO_ACTION','rationale'=>'Lead is closed or converted; no follow-up recommendation.'];
        $stage=match($lead->status){'QUALIFIED'=>50,'CONTACTED'=>30,default=>10};
        $interest=isset(InsuranceGateway::CATEGORIES[$lead->interest])?25:0;
        $source=in_array($lead->source,['WEB_DEMO','REFERRAL_DEMO','WALK_IN_DEMO','CAMPAIGN_DEMO','OTHER_DEMO'],true)?25:0;
        $score=$stage+$interest+$source;
        return ['score'=>$score,'priority'=>$score>=80?'HIGH':($score>=50?'MEDIUM':'LOW'),'rationale'=>'Demo readiness: recorded stage '.$stage.'/50; recorded insurance interest '.$interest.'/25; recorded source '.$source.'/25. Requires human review and consent. Not eligibility or risk scoring.'];
    }
}
