<?php
declare(strict_types=1);
namespace App\Command;
use App\Service\Insurance\SandboxIntegration;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputInterface,InputOption};
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name:'app:insurance:sandbox:dispatch',description:'Dispatch due fictional insurance provider submissions locally')]
final class DispatchProviderSandboxCommand extends Command
{
    public function __construct(private SandboxIntegration $sandbox){parent::__construct();}
    protected function configure(): void {$this->addOption('limit',null,InputOption::VALUE_REQUIRED,'Batch size 1–100','50');}
    protected function execute(InputInterface $input,OutputInterface $output): int
    {
        $limit=(string)$input->getOption('limit');
        if(!ctype_digit($limit)||(int)$limit<1||(int)$limit>100)return Command::INVALID;
        $output->writeln(json_encode($this->sandbox->dispatch((int)$limit)+['outbound_calls'=>0],JSON_THROW_ON_ERROR));return Command::SUCCESS;
    }
}
