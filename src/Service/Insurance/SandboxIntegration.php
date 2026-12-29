<?php
declare(strict_types=1);
namespace App\Service\Insurance;
use App\Entity\{Account,PlanVersion,ProviderSubmission,ProviderWebhookEvent,QuoteDetail,SalesOrder};
use App\Service\AuditLogger;
use App\Service\Operations\DeploymentSettings;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class SandboxIntegration
{
    public const MAX_ATTEMPTS=3;
    public function __construct(private EntityManagerInterface $em,private LocalMotorSandboxAdapter $adapter,private SandboxWebhookSigner $signer,private DeploymentSettings $settings,private AuditLogger $audit){}
    private function guard(): void
    {
        if($this->settings->mode!=='demo'||$this->settings->errors()||$this->settings->maintenance)throw new \DomainException('Sandbox mutation blocked.');
    }
    public function supportsPlan(PlanVersion $plan): bool
    {
        return $plan->product->category==='motor'&&$plan->isAvailable()&&$this->adapter->supports($plan->product->insurer->code,$plan->code);
    }
    public function eligible(SalesOrder $order): bool
    {
        if($order->status!=='DEMO_SUBMITTED'||$order->quotation->product!=='motor')return false;
        $detail=$this->em->getRepository(QuoteDetail::class)->findOneBy(['quotation'=>$order->quotation]);
        return $detail!==null&&$detail->expiresAt>new \DateTimeImmutable()&&$detail->premiumSatang>0&&$this->supportsPlan($detail->planVersion);
    }
    public function queue(SalesOrder $order,string $scenario,Account $actor): ProviderSubmission
    {
        $this->guard();
        if(!in_array($scenario,ProviderSubmission::SCENARIOS,true))throw new \DomainException('Invalid sandbox scenario.');
        if($actor->getPrimaryRole()!=='ROLE_ADMIN'&&$actor->getId()!==$order->owner->getId())throw new \DomainException('Sandbox owner mismatch.');
        if(!in_array($actor->getPrimaryRole(),['ROLE_ADMIN','ROLE_AGENT','ROLE_MANAGER'],true)||!$actor->isActive())throw new \DomainException('Sandbox role blocked.');
        $prior=$this->em->getRepository(ProviderSubmission::class)->findOneBy(['order'=>$order]);
        if($prior){
            if($prior->scenario!==$scenario)throw new \DomainException('Order already queued with a different scenario.');
            return $prior;
        }
        if(!$this->eligible($order))throw new \DomainException('A current supported motor catalog order is required.');
        $detail=$this->em->getRepository(QuoteDetail::class)->findOneBy(['quotation'=>$order->quotation]);
        return $this->em->wrapInTransaction(function(EntityManagerInterface $em)use($order,$detail,$scenario,$actor){
            $s=new ProviderSubmission($order,$detail,$scenario);$em->persist($s);$em->flush();
            $this->audit->record($actor,'provider.sandbox_queued','provider_submission',$s->id,['status'=>$s->status]);return $s;
        });
    }
    public function dispatch(int $limit=50): array
    {
        $this->guard();$now=new \DateTimeImmutable();
        $rows=$this->em->getRepository(ProviderSubmission::class)->createQueryBuilder('s')
            ->where('s.status IN (:states) AND s.nextAttemptAt<=:now')->setParameter('states',['QUEUED','RETRY_WAIT'])->setParameter('now',$now)
            ->orderBy('s.nextAttemptAt','ASC')->addOrderBy('s.id','ASC')->setMaxResults(max(1,min(100,$limit)))->getQuery()->getResult();
        $counts=['received'=>0,'retry'=>0,'failed'=>0,'skipped'=>0];
        foreach($rows as $s){
            $result=$this->em->wrapInTransaction(function(EntityManagerInterface $em)use($s,$now){
                $em->refresh($s);if(!$s->isDue($now))return 'skipped';
                $before=$s->status;$s->attempts++;
                $r=$this->adapter->submit($s->providerCode,$s->planCode,$s->premiumSatang,$s->idempotencyKey,$s->scenario,$s->attempts);
                $s->lastCode=$r['code'];$s->nextAttemptAt=null;$s->updatedAt=$now;
                if($r['reference']!==null){$s->providerReference=$r['reference'];$s->status='AWAITING_WEBHOOK';$result='received';}
                elseif($s->attempts>=self::MAX_ATTEMPTS){$s->status='FAILED';$result='failed';}
                else{$s->status='RETRY_WAIT';$s->nextAttemptAt=$now->modify('+'.(30*2**($s->attempts-1)).' seconds');$result='retry';}
                $this->audit->record(null,'provider.sandbox_dispatch','provider_submission',$s->id,['previous_status'=>$before,'status'=>$s->status]);
                return $result;
            });
            $counts[$result]++;
        }
        return $counts;
    }
    public function eventBody(ProviderSubmission $s): string
    {
        if($s->providerReference===null)throw new \DomainException('No sandbox provider reference.');
        $state=$this->adapter->lookup($s->providerCode,$s->providerReference,$s->idempotencyKey,$s->scenario);
        return json_encode(['event_id'=>'EVT-'.strtoupper(substr(hash('sha256',$s->providerReference.':'.$state),0,32)),
            'provider'=>$s->providerCode,'reference'=>$s->providerReference,'status'=>$state],JSON_THROW_ON_ERROR);
    }
    public function simulateWebhook(ProviderSubmission $s): string
    {
        $this->guard();if(!$this->signer->enabled())throw new \DomainException('Configure a dedicated sandbox webhook secret first.');
        $body=$this->eventBody($s);$timestamp=(string)time();
        return $this->ingest($timestamp,$this->signer->sign($timestamp,$body),$body);
    }
    public function ingest(string $timestamp,string $signature,string $body): string
    {
        $this->guard();
        if(!$this->signer->enabled())throw new HttpException(503,'Sandbox webhook unavailable.');
        if(strlen($body)>4096)throw new HttpException(413,'Sandbox webhook too large.');
        if(!$this->signer->verify($timestamp,$body,$signature))throw new HttpException(401,'Invalid sandbox signature.');
        try{$data=json_decode($body,true,8,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new HttpException(400,'Invalid sandbox event.');}
        if(!is_array($data)||count($data)!==4||array_diff(['event_id','provider','reference','status'],array_keys($data)))throw new HttpException(400,'Invalid sandbox event.');
        foreach($data as $v)if(!is_string($v))throw new HttpException(400,'Invalid sandbox event.');
        if(!preg_match('/^EVT-[A-Z0-9]{8,60}$/D',$data['event_id'])||!in_array($data['provider'],LocalMotorSandboxAdapter::PROVIDERS,true)
            ||!preg_match('/^SBOX-[A-F0-9]{32}$/D',$data['reference'])||!in_array($data['status'],ProviderSubmission::FINAL,true))throw new HttpException(400,'Invalid sandbox event.');
        $hash=hash('sha256',$body);$prior=$this->em->getRepository(ProviderWebhookEvent::class)->findOneBy(['eventKey'=>$data['event_id']]);
        if($prior){if(!hash_equals($prior->bodyHash,$hash))throw new HttpException(409,'Conflicting event.');return 'DUPLICATE';}
        $s=$this->em->getRepository(ProviderSubmission::class)->findOneBy(['providerReference'=>$data['reference'],'providerCode'=>$data['provider']]);
        if(!$s)throw new HttpException(404,'Unknown sandbox reference.');
        if($s->status!==$data['status']&&$s->status!=='AWAITING_WEBHOOK')throw new HttpException(409,'Conflicting sandbox status.');
        return $this->em->wrapInTransaction(function(EntityManagerInterface $em)use($s,$data,$hash){
            $before=$s->status;$s->status=$data['status'];$s->lastCode='SIGNED_EVENT_RECEIVED';$s->updatedAt=new \DateTimeImmutable();
            // Only normalized receipt and hash are retained. Never retain raw payload or HMAC.
            $em->persist(new ProviderWebhookEvent($s,$data['event_id'],$hash,$data['status']));
            $this->audit->record(null,'provider.sandbox_webhook','provider_submission',$s->id,['previous_status'=>$before,'status'=>$s->status]);
            return 'APPLIED';
        });
    }
    public function reconcile(ProviderSubmission $s,Account $actor): string
    {
        $this->guard();
        if($actor->getPrimaryRole()!=='ROLE_ADMIN'||!$actor->isActive())throw new \DomainException('Admin required.');
        if($s->providerReference===null)throw new \DomainException('Submission not received by sandbox.');
        return $this->em->wrapInTransaction(function(EntityManagerInterface $em)use($s,$actor){
            $em->refresh($s);$expected=$this->adapter->lookup($s->providerCode,$s->providerReference,$s->idempotencyKey,$s->scenario);$before=$s->status;
            if($s->status==='AWAITING_WEBHOOK'){$s->status=$expected;$s->reconciliationStatus='RECOVERED';$s->lastCode='LOOKUP_RECOVERED';}
            elseif($s->status===$expected)$s->reconciliationStatus='MATCH';
            else $s->reconciliationStatus='MISMATCH'; // do not overwrite a conflicting final state
            $s->reconciledAt=$s->updatedAt=new \DateTimeImmutable();
            $this->audit->record($actor,'provider.sandbox_reconciled','provider_submission',$s->id,['previous_status'=>$before,'status'=>$s->status]);
            return $s->reconciliationStatus;
        });
    }
}
