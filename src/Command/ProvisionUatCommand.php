<?php
declare(strict_types=1);
namespace App\Command;
use App\Entity\{Account,Customer};
use App\Service\AuditLogger;
use App\Service\Operations\DeploymentSettings;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputInterface,InputOption};
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(name:'app:staging:provision-uat',description:'Provision isolated synthetic UAT accounts in empty staging only')]
final class ProvisionUatCommand extends Command
{
    private const ROLES=['admin'=>'ROLE_ADMIN','agent'=>'ROLE_AGENT','viewer'=>'ROLE_VIEWER','other'=>'ROLE_AGENT','manager'=>'ROLE_MANAGER'];
    public function __construct(private DeploymentSettings $settings,private EntityManagerInterface $em,private UserPasswordHasherInterface $hasher,private AuditLogger $audit){parent::__construct();}
    protected function configure(): void
    {
        $this->addOption('credentials-file',null,InputOption::VALUE_REQUIRED)->addOption('confirm',null,InputOption::VALUE_REQUIRED);
    }
    protected function execute(InputInterface $input,OutputInterface $output): int
    {
        if(!$this->settings->stagingReady()||$this->settings->maintenance||$input->getOption('confirm')!=='STAGING_SYNTHETIC'){
            $output->writeln('Synthetic UAT requires explicit demo staging confirmation.');return Command::INVALID;
        }
        $file=(string)$input->getOption('credentials-file');
        if(!is_file($file)||is_link($file)||(fileperms($file)&0077)!==0||filesize($file)>4096){
            $output->writeln('Private regular credential file required.');return Command::INVALID;
        }
        $credentials=json_decode((string)file_get_contents($file),true);
        if(!is_array($credentials)||array_diff_key(self::ROLES,$credentials)||array_diff_key($credentials,self::ROLES))return Command::INVALID;
        foreach($credentials as $value)if(!is_string($value)||!preg_match('/^[a-f0-9]{48}$/D',$value))return Command::INVALID;
        if(count(array_unique($credentials))!==count(self::ROLES))return Command::INVALID;
        if($this->em->getRepository(Account::class)->count([])!==0||$this->em->getRepository(Customer::class)->count([])!==0){
            $output->writeln('UAT provisioning requires an empty account/customer store.');return Command::FAILURE;
        }
        $this->em->wrapInTransaction(function(EntityManagerInterface $em)use($credentials){
            $users=[];
            foreach(self::ROLES as $name=>$role){
                $user=new Account('uat-'.$name.'@example.test','UAT '.ucfirst($name),[$role]);
                $user->setPassword($this->hasher->hashPassword($user,$credentials[$name]));
                $em->persist($user);$users[$name]=$user;
            }
            $em->persist(new Customer($users['agent'],'UAT Agent Customer','motor'));
            $em->persist(new Customer($users['other'],'UAT Other Private Customer','motor'));
            $em->flush();
            foreach(self::ROLES as $name=>$role)$this->audit->record(null,'account.created_cli','account',$users[$name]->getId(),['role'=>$role,'active'=>true]);
        });
        $output->writeln('Synthetic UAT accounts and customers provisioned.');return Command::SUCCESS;
    }
}
