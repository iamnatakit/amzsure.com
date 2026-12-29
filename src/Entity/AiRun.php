<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'ai_runs')]
class AiRun
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false)]
    public Account $owner;
    #[ORM\Column(name: 'intent', length: 40)]
    public string $intent;
    #[ORM\Column(name: 'complexity', length: 24)]
    public string $complexity;
    #[ORM\Column(name: 'route_name', length: 40)]
    public string $routeName;
    #[ORM\Column(name: 'model_tier', length: 24)]
    public string $modelTier;
    #[ORM\Column(name: 'estimated_tokens')]
    public int $estimatedTokens;
    #[ORM\Column(name: 'actual_cost_microusd')]
    public int $actualCostMicrousd;
    #[ORM\Column(name: 'response_text', length: 1500)]
    public string $responseText;
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;

    public function __construct(Account $owner,array $result){
        $this->owner=$owner;$this->intent=$result['intent'];$this->complexity=$result['complexity'];$this->routeName=$result['route'];$this->modelTier=$result['tier'];
        $this->estimatedTokens=$result['tokens'];$this->actualCostMicrousd=0;$this->responseText=$result['response'];$this->createdAt=new \DateTimeImmutable();
    }
}
