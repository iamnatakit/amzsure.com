<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'marketing_campaigns')]
class MarketingCampaign
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false)]
    public Account $owner;
    #[ORM\ManyToOne(targetEntity: MarketingTemplate::class)]
    #[ORM\JoinColumn(name: 'template_id', nullable: false)]
    public MarketingTemplate $template;
    #[ORM\Column(name: 'name', length: 120)]
    public string $name;
    #[ORM\Column(name: 'trigger_kind', length: 30)]
    public string $triggerKind;
    #[ORM\Column(name: 'delay_minutes')]
    public int $delayMinutes;
    #[ORM\Column(name: 'status', length: 24)]
    public string $status;
    #[ORM\Version]
    #[ORM\Column(name: 'revision', type: 'integer', options: ['default'=>1])]
    public int $revision = 1;
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;

    public function __construct(MarketingTemplate $template,string $name,string $trigger,int $delay){
        $this->owner=$template->owner;$this->template=$template;$this->name=$name;$this->triggerKind=$trigger;$this->delayMinutes=$delay;$this->status='DRAFT';$this->createdAt=new \DateTimeImmutable();
    }
    public function allowedTransitions(): array {return match($this->status){'DRAFT'=>['ACTIVE'],'ACTIVE'=>['PAUSED'],'PAUSED'=>['ACTIVE'],default=>[]};}
}
