<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'marketing_templates')]
class MarketingTemplate
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false)]
    public Account $owner;
    #[ORM\Column(name: 'channel', length: 24)]
    public string $channel;
    #[ORM\Column(name: 'title', length: 120)]
    public string $title;
    #[ORM\Column(name: 'subject', length: 160)]
    public string $subject;
    #[ORM\Column(name: 'body', length: 1600)]
    public string $body;
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;

    public function __construct(Account $owner,string $channel,string $title,string $subject,string $body){
        $this->owner=$owner;$this->channel=$channel;$this->title=$title;$this->subject=$subject;$this->body=$body;$this->createdAt=new \DateTimeImmutable();
    }
}
