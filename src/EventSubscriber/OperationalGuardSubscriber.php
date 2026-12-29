<?php
declare(strict_types=1);
namespace App\EventSubscriber;
use App\Service\Operations\DeploymentSettings;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactory;

final class OperationalGuardSubscriber implements EventSubscriberInterface
{
    public function __construct(private DeploymentSettings $settings,#[Autowire(service:'limiter.public_marketplace')] private RateLimiterFactory $limiter,#[Autowire(service:'limiter.sandbox_webhook')] private RateLimiterFactory $webhookLimiter){}
    public static function getSubscribedEvents(): array {return [KernelEvents::REQUEST=>['guard',120],KernelEvents::RESPONSE=>['response',-100]];}
    public function guard(RequestEvent $event): void
    {
        if(!$event->isMainRequest())return;
        $r=$event->getRequest();$r->attributes->set('_ops_start',hrtime(true));$r->attributes->set('_ops_id',bin2hex(random_bytes(16)));
        if($this->settings->errors()){$event->setResponse(new JsonResponse(['status'=>'configuration_unavailable'],503));return;}
        if($this->settings->environment==='prod'){
            if(!$this->settings->hostAllowed($r->getHost())){$event->setResponse(new JsonResponse(['status'=>'host_not_allowed'],421));return;}
            if(!$r->isSecure()){$event->setResponse(new JsonResponse(['status'=>'https_required'],403));return;}
        }
        if($this->settings->maintenance&&$r->getPathInfo()!=='/health'){$event->setResponse(new JsonResponse(['status'=>'maintenance'],503,['Retry-After'=>'300']));return;}
        $size=$r->headers->get('Content-Length');
        if($size!==null && (!ctype_digit($size)||(int)$size>6291456)){$event->setResponse(new JsonResponse(['status'=>'request_too_large'],413));return;}
        if($this->settings->environment==='prod'&&$r->getPathInfo()==='/webhooks/sandbox/insurance'){
            if($size!==null&&(int)$size>4096){$event->setResponse(new JsonResponse(['status'=>'request_too_large'],413));return;}
            $l=$this->webhookLimiter->create(hash('sha256',(string)$r->getClientIp()))->consume(1);
            if(!$l->isAccepted()){$event->setResponse(new JsonResponse(['status'=>'rate_limited'],429,['Retry-After'=>(string)max(1,$l->getRetryAfter()->getTimestamp()-time())]));return;}
        }
        if($this->settings->environment==='prod'&&preg_match('#^/marketplace(?:/|$)#',$r->getPathInfo())){
            $l=$this->limiter->create(hash('sha256',(string)$r->getClientIp()))->consume(1);
            if(!$l->isAccepted()){$event->setResponse(new JsonResponse(['status'=>'rate_limited'],429,['Retry-After'=>(string)max(1,$l->getRetryAfter()->getTimestamp()-time())]));}
        }
    }
    public function response(ResponseEvent $event): void
    {
        if(!$event->isMainRequest())return;
        $r=$event->getRequest();$res=$event->getResponse();$id=$r->attributes->get('_ops_id',bin2hex(random_bytes(16)));
        $res->headers->set('X-Request-ID',$id);
        $res->headers->set('X-Robots-Tag','noindex, nofollow, noarchive');
        if(in_array($r->getPathInfo(),['/health','/ready'],true))$res->headers->set('Cache-Control','no-store, private');
        if($this->settings->environment==='prod'){
            $route=(string)$r->attributes->get('_route','unknown');if(!preg_match('/^[a-zA-Z0-9_]{1,100}$/D',$route))$route='unknown';
            $method=$r->getMethod();if(!in_array($method,['GET','POST','HEAD','OPTIONS','PUT','PATCH','DELETE'],true))$method='OTHER';
            // No request body, URL, query string, IP, account identifier, or exception content.
            error_log(json_encode(['event'=>'http_request','request_id'=>$id,'route'=>$route,'method'=>$method,'status'=>$res->getStatusCode(),'duration_ms'=>round((hrtime(true)-(int)$r->attributes->get('_ops_start',hrtime(true)))/1e6,2),'release'=>DeploymentSettings::VERSION],JSON_THROW_ON_ERROR));
        }
    }
}
