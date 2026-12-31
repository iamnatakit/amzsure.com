<?php
declare(strict_types=1);
namespace App\Command;
use App\Service\Operations\SecurityMonitor;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name:'app:security:monitor',description:'Read-only local security event aggregates and alert thresholds for Plesk Scheduled Tasks')]
final class SecurityMonitorCommand extends Command
{
    public function __construct(private SecurityMonitor $monitor){parent::__construct();}
    protected function execute(InputInterface $input,OutputInterface $output): int
    {
        $snapshot=$this->monitor->snapshot();
        $output->writeln(json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT));
        return match($snapshot['status']){'OK'=>0,'ALERT'=>1,default=>2};
    }
}
