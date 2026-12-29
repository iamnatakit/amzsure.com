<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'finance_journals')]
class FinanceJournal
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false)]
    public Account $owner;
    #[ORM\Column(name: 'event_key', length: 80, unique: true)]
    public string $eventKey;
    #[ORM\Column(name: 'event_type', length: 32)]
    public string $eventType;
    #[ORM\Column(name: 'debit_account', length: 40)]
    public string $debitAccount;
    #[ORM\Column(name: 'credit_account', length: 40)]
    public string $creditAccount;
    #[ORM\Column(name: 'amount_satang')]
    public int $amountSatang;
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;
    public function __construct(Account $owner,string $eventKey,string $eventType,string $debit,string $credit,int $amount) {
        if ($amount<=0 || $debit===$credit) throw new \InvalidArgumentException('Invalid journal.');
        $this->owner=$owner;$this->eventKey=$eventKey;$this->eventType=$eventType;$this->debitAccount=$debit;$this->creditAccount=$credit;
        $this->amountSatang=$amount;$this->createdAt=new \DateTimeImmutable();
    }
}
