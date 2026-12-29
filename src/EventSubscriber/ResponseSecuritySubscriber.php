<?php
declare(strict_types=1);
namespace App\EventSubscriber;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class ResponseSecuritySubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array { return [KernelEvents::RESPONSE=>'onResponse']; }
    public function onResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) return;
        $request=$event->getRequest(); $headers=$event->getResponse()->headers;
        $headers->set('X-Content-Type-Options','nosniff');
        $headers->set('X-Frame-Options','DENY');
        $headers->set('Referrer-Policy','strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy','camera=(), microphone=(), geolocation=()');
        $headers->set('Content-Security-Policy',"default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'");
        if ($request->isSecure()) $headers->set('Strict-Transport-Security','max-age=31536000');
        if (preg_match('#^/(portal|admin|login|logout)(/|$)#',$request->getPathInfo())) $headers->set('Cache-Control','no-store, private');
    }
}
