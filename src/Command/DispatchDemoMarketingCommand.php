<?php
declare(strict_types=1);
namespace App\Command;
use App\Service\Marketing\MarketingAutomation;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputInterface,InputOption};
use Symfony\Component\Console\Output\OutputInterface;
#[AsCommand(name:'app:marketing:dispatch-demo',description:'Process due demo messages locally (never sends to any external channel)')]
final class DispatchDemoMarketingCommand extends Command
{
    public function __construct(private MarketingAutomation $automation){parent::__construct();}
    protected function configure(): void {$this->addOption('limit',null,InputOption::VALUE_REQUIRED,'Queue batch size','100');}
    protected function execute(InputInterface $input,OutputInterface $output): int
    {
        $r=$this->automation->dispatch((int)$input->getOption('limit'));
        $output->writeln('Simulated sent: '.$r['sent'].'; suppressed: '.$r['suppressed'].'; actual deliveries: 0.');
        return Command::SUCCESS;
    }
}
