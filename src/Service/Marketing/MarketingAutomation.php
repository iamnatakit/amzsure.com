<?php
declare(strict_types=1);
namespace App\Service\Marketing;
use App\Entity\{Account,Customer,ContactPreference,ConsentEvent,MarketingCampaign,ChannelMessage};
use App\Service\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;
final class MarketingAutomation
{
    public const CHANNELS=['EMAIL','LINE','MESSENGER','WEBCHAT','SMS'];
    public const TRIGGERS=['MANUAL','CONSENT_GRANTED','INBOUND_REPLY'];
    public function __construct(private EntityManagerInterface $em,private AuditLogger $audit,private DemoChannelAdapter $adapter){}
    private function preference(Customer $customer,string $channel): ?ContactPreference{return $this->em->getRepository(ContactPreference::class)->findOneBy(['customer'=>$customer,'channel'=>$channel]);}
    public function allowed(Customer $customer,string $channel): bool
    {
        return $customer->owner->isActive() && in_array($channel,self::CHANNELS,true) && !($this->preference($customer,'ALL')?->dnc??false) && ($this->preference($customer,$channel)?->allows()??false);
    }
    public function updatePreference(Customer $customer,string $channel,string $consent,bool $dnc,Account $actor): void
    {
        if(!in_array($channel,[...self::CHANNELS,'ALL'],true)||!in_array($consent,['GRANTED','WITHDRAWN'],true))throw new \DomainException('Invalid preference.');
        if($channel==='ALL')$consent='WITHDRAWN';
        $pref=$this->preference($customer,$channel)??new ContactPreference($customer,$channel);
        $this->em->wrapInTransaction(function(EntityManagerInterface $em)use($pref,$customer,$channel,$consent,$dnc,$actor){
            $pref->consent=$consent;$pref->dnc=$dnc;$pref->updatedAt=new \DateTimeImmutable();$em->persist($pref);$em->persist(new ConsentEvent($pref,$actor));
            $em->flush();
            if(($channel==='ALL'&&$dnc)||($channel!=='ALL'&&!$pref->allows())){
                $filter=['customer'=>$customer,'status'=>'QUEUED'];if($channel!=='ALL')$filter['channel']=$channel;
                foreach($em->getRepository(ChannelMessage::class)->findBy($filter) as $m){$m->status='SUPPRESSED';$this->audit->record($actor,'marketing.suppressed_demo','channel_message',$m->id,['status'=>$m->status]);}
            }
            if($channel!=='ALL'&&$this->allowed($customer,$channel))$this->trigger($customer,$channel,'CONSENT_GRANTED','WELCOME');
            $this->audit->record($actor,'privacy.preference_recorded_demo','contact_preference',$pref->id,['status'=>$consent]);
        });
    }
    public function manual(MarketingCampaign $campaign,Customer $customer,Account $actor): void
    {
        if($campaign->triggerKind!=='MANUAL'||$campaign->status!=='ACTIVE'||$campaign->owner->getId()!==$customer->owner->getId()||!$this->allowed($customer,$campaign->template->channel))throw new \DomainException('Campaign is not eligible or consent missing.');
        $this->em->wrapInTransaction(function(EntityManagerInterface $em)use($campaign,$customer,$actor){
            $msg=$this->enqueue($campaign,$customer,'MANUAL');
            if($msg){$em->flush();$this->audit->record($actor,'marketing.queued_demo','channel_message',$msg->id,['status'=>'QUEUED']);}
        });
    }
    public function inbound(Customer $customer,string $channel,string $body,Account $actor): void
    {
        if(!in_array($channel,self::CHANNELS,true)||trim($body)===''||mb_strlen($body)>1600)throw new \DomainException('Invalid demo inbound message.');
        $key='INBOUND-'.bin2hex(random_bytes(18));
        $this->em->wrapInTransaction(function(EntityManagerInterface $em)use($customer,$channel,$body,$actor,$key){
            $m=new ChannelMessage($customer,$channel,'INBOUND',$key,'Inbound demo',$body,null,new \DateTimeImmutable());
            $em->persist($m);$em->flush();
            $this->trigger($customer,$channel,'INBOUND_REPLY','REPLY-'.$m->id);
            $this->audit->record($actor,'marketing.inbound_demo','channel_message',$m->id,['status'=>'DEMO_RECEIVED']);
        });
    }
    private function trigger(Customer $customer,string $channel,string $trigger,string $event): void
    {
        if(!$this->allowed($customer,$channel))return;
        foreach($this->em->getRepository(MarketingCampaign::class)->findBy(['owner'=>$customer->owner,'triggerKind'=>$trigger,'status'=>'ACTIVE']) as $campaign)
            if($campaign->template->channel===$channel)$this->enqueue($campaign,$customer,$event);
    }
    private function enqueue(MarketingCampaign $campaign,Customer $customer,string $event): ?ChannelMessage
    {
        $key='DEMO-'.$event.'-'.$campaign->id.'-'.$customer->id;
        if($this->em->getRepository(ChannelMessage::class)->findOneBy(['eventKey'=>$key]))return null;
        $due=(new \DateTimeImmutable())->modify('+'.$campaign->delayMinutes.' minutes');
        $m=new ChannelMessage($customer,$campaign->template->channel,'OUTBOUND',$key,$campaign->template->subject,$campaign->template->body,$campaign,$due);
        $this->em->persist($m);return $m;
    }
    /** Safe local dispatcher only. A failed optimistic transaction exits; next run can retry remaining queue. */
    public function dispatch(int $limit=100,?Account $actor=null): array
    {
        $limit=max(1,min(1000,$limit));$now=new \DateTimeImmutable();
        $list=$this->em->getRepository(ChannelMessage::class)->createQueryBuilder('m')->where('m.status=:status AND m.dueAt<=:now AND m.direction=:dir')
            ->setParameter('status','QUEUED')->setParameter('now',$now)->setParameter('dir','OUTBOUND')->orderBy('m.id','ASC')->setMaxResults($limit)->getQuery()->getResult();
        $totals=['sent'=>0,'suppressed'=>0];
        foreach($list as $m){
            $this->em->wrapInTransaction(function(EntityManagerInterface $em)use($m,$actor,&$totals){
                $em->refresh($m);if($m->status!=='QUEUED')return;
                if($m->campaign)$em->refresh($m->campaign);
                $em->refresh($m->owner);
                $pref=$this->preference($m->customer,$m->channel);$global=$this->preference($m->customer,'ALL');
                if($pref){$em->refresh($pref);$pref->checkedAt=new \DateTimeImmutable();}
                if($global){$em->refresh($global);$global->checkedAt=new \DateTimeImmutable();}
                if(!$m->campaign||$m->campaign->status!=='ACTIVE'||!$this->allowed($m->customer,$m->channel)){$m->status='SUPPRESSED';$totals['suppressed']++;}
                else{$m->status=$this->adapter->simulate($m);$m->dispatchedAt=new \DateTimeImmutable();$totals['sent']++;}
                $this->audit->record($actor,'marketing.dispatch_demo','channel_message',$m->id,['status'=>$m->status]);
            });
        }
        return $totals;
    }
}
