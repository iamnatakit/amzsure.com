<?php
declare(strict_types=1);
namespace App\EventSubscriber;
use App\Entity\Account;
use App\Security\MfaSession;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

final class MfaGateSubscriber implements EventSubscriberInterface
{
    public function __construct(private TokenStorageInterface $tokens,private UrlGeneratorInterface $urls){}
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST=>['gate',-10],LoginSuccessEvent::class=>'login'];
    }
    public function login(LoginSuccessEvent $event): void
    {
        $request=$event->getRequest();
        if(!$request->hasSession())return;
        $s=$request->getSession();
        $s->remove(MfaSession::VERIFIED);$s->remove(MfaSession::SETUP);$s->remove(MfaSession::RECOVERY);
        $s->set(MfaSession::LOGIN_AT,time());
    }
    public function gate(RequestEvent $event): void
    {
        if(!$event->isMainRequest())return;
        $r=$event->getRequest();
        // Match resolved route names rather than a raw URL prefix (encoded paths must not bypass MFA).
        $route=$r->attributes->get('_route');
        if(in_array($route,['home','health','readiness','marketplace','marketplace_compare','corporate_insurance','app_login','app_logout','provider_sandbox_webhook'],true))return;
        $actor=$this->tokens->getToken()?->getUser();
        if(!$actor instanceof Account||!$actor->mfaEnabled())return;
        if(!$r->hasSession()){
            $this->tokens->setToken(null);$event->setResponse(new RedirectResponse($this->urls->generate('app_login'),303,['Cache-Control'=>'no-store, private']));return;
        }
        $s=$r->getSession();
        if(MfaSession::recovering($s,$actor)){
            if($route==='mfa_recover')return;
            $event->setResponse(new RedirectResponse($this->urls->generate('mfa_recover'),303,['Cache-Control'=>'no-store, private']));return;
        }
        if(MfaSession::verified($s,$actor))return;
        if(!MfaSession::pending($s)){
            $this->tokens->setToken(null);$s->invalidate();
            $event->setResponse(new RedirectResponse($this->urls->generate('app_login'),303,['Cache-Control'=>'no-store, private']));return;
        }
        if($r->attributes->get('_route')==='mfa_challenge')return;
        $event->setResponse(new RedirectResponse($this->urls->generate('mfa_challenge'),303,['Cache-Control'=>'no-store, private']));
    }
}
