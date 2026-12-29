<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\{Account, AuditEvent};
use Doctrine\ORM\EntityManagerInterface;

final class AuditLogger
{
    public function __construct(private EntityManagerInterface $em) {}
    /**
     * Persist only allowlisted, non-credential metadata. Caller owns the transaction.
     * Never pass passwords, tokens, full request payloads, names or email addresses.
     */
    public function record(?Account $actor,string $action,string $subjectType,?int $subjectId,array $metadata=[]): void
    {
        $allowed=['role','previous_role','active','previous_active','status','previous_status'];
        $metadata=array_intersect_key($metadata,array_flip($allowed));
        $this->em->persist(new AuditEvent($actor,$action,$subjectType,$subjectId,$metadata));
    }
}
