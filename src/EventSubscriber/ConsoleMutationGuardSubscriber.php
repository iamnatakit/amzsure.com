<?php
declare(strict_types=1);
namespace App\EventSubscriber;
use App\Service\Operations\DeploymentSettings;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
final class ConsoleMutationGuardSubscriber implements EventSubscriberInterface
{
    public function __construct(private DeploymentSettings $settings){}
    public static function getSubscribedEvents(): array {return [ConsoleEvents::COMMAND=>'guard'];}
    public function guard(ConsoleCommandEvent $event): void
    {
        if(in_array($event->getCommand()?->getName(),['app:create-user','app:staging:provision-uat','app:seed-demo-catalog','app:marketing:dispatch-demo','app:insurance:sandbox:dispatch'],true)&&($this->settings->errors()||$this->settings->maintenance)){
            $event->getOutput()->writeln('Mutation blocked by deployment guard.');$event->disableCommand();
        }
    }
}
