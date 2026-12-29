<?php
declare(strict_types=1);
namespace App\EventSubscriber;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
final class SessionExpirySubscriber implements EventSubscriberInterface
{
    public const IDLE_SECONDS=1800;
    public const MAX_SECONDS=28800;
    public function __construct(private TokenStorageInterface $tokens,private UrlGeneratorInterface $urls){}
    public static function getSubscribedEvents(): array {return [KernelEvents::REQUEST=>['check',0]];}
    public function check(RequestEvent $event): void
    {
        if(!$event->isMainRequest())return;$r=$event->getRequest();
        if(!preg_match('#^/(portal|admin)(?:/|$)#',$r->getPathInfo())||!$r->hasSession()||!$this->tokens->getToken()?->getUser())return;
        $session=$r->getSession();$now=time();$started=(int)$session->get('_ops_session_started',$now);$last=(int)$session->get('_ops_session_seen',$now);
        if($now-$last>=self::IDLE_SECONDS||$now-$started>=self::MAX_SECONDS){
            $this->tokens->setToken(null);$session->invalidate();$event->setResponse(new RedirectResponse($this->urls->generate('app_login')));return;
        }
        $session->set('_ops_session_started',$started);$session->set('_ops_session_seen',$now);
    }
}
