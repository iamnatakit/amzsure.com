<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
#[ORM\Entity]
#[ORM\Table(name: 'order_documents')]
class OrderDocument
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;
    #[ORM\ManyToOne(targetEntity: SalesOrder::class)]
    #[ORM\JoinColumn(name: 'order_id', nullable: false)]
    public SalesOrder $order;
    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: false)]
    public Account $owner;
    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'uploaded_by_id', nullable: false)]
    public Account $uploadedBy;
    #[ORM\Column(length: 180, name: 'original_name')]
    public string $originalName;
    #[ORM\Column(length: 80, name: 'storage_key', unique: true)]
    public string $storageKey;
    #[ORM\Column(length: 80)]
    public string $mime;
    #[ORM\Column(name: 'size_bytes')]
    public int $sizeBytes;
    #[ORM\Column(length: 64)]
    public string $sha256;
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    public \DateTimeImmutable $createdAt;
    public function __construct(SalesOrder $order,Account $actor,string $originalName,string $storageKey,string $mime,int $size,string $hash) {
        $this->order=$order; $this->owner=$order->owner; $this->uploadedBy=$actor; $this->originalName=$originalName;
        $this->storageKey=$storageKey; $this->mime=$mime; $this->sizeBytes=$size; $this->sha256=$hash; $this->createdAt=new \DateTimeImmutable();
    }
}
