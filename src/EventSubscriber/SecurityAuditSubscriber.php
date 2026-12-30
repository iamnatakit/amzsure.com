<?php
declare(strict_types=1);
namespace App\EventSubscriber;
use App\Entity\Account;
use App\Service\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Http\Event\{LoginSuccessEvent, LoginFailureEvent, LogoutEvent};
final class SecurityAuditSubscriber implements EventSubscriberInterface
{
    public function __construct(private AuditLogger $audit,private EntityManagerInterface $em,private LoggerInterface $logger) {}
    public static function getSubscribedEvents(): array
    {
        return [LoginSuccessEvent::class=>'success',LoginFailureEvent::class=>'failure',LogoutEvent::class=>'logout'];
    }
    private function record(?Account $actor,string $action): void
    {
        try {
            $this->audit->record($actor,$action,'account',$actor?->getId());
            $this->em->flush();
        } catch (\Throwable) {
            // No credentials or request data in operational logs.
            $this->logger->error('Authentication audit write failed.', ['action'=>$action]);
        }
    }
    public function success(LoginSuccessEvent $event): void
    {
        $user=$event->getUser(); $this->record($user instanceof Account?$user:null,$user instanceof Account&&$user->mfaEnabled()?'auth.password_verified':'auth.login_success');
    }
    public function failure(LoginFailureEvent $event): void { $this->record(null,'auth.login_failure'); }
    public function logout(LogoutEvent $event): void
    {
        $user=$event->getToken()?->getUser(); $this->record($user instanceof Account?$user:null,'auth.logout');
    }
}
