<?php
declare(strict_types=1);
namespace App\Command;
use App\Entity\Account;
use App\Service\AuditLogger;
use App\Security\PasswordPolicy;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\{InputArgument, InputInterface};
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
#[AsCommand(name:'app:create-user', description:'Create a local user with a hashed password')]
final class CreateUserCommand extends Command
{
    public function __construct(private EntityManagerInterface $em, private UserPasswordHasherInterface $hasher, private AuditLogger $audit) { parent::__construct(); }
    protected function configure(): void
    {
        $this->addArgument('email',InputArgument::REQUIRED)->addArgument('name',InputArgument::REQUIRED)->addArgument('role',InputArgument::OPTIONAL,'ROLE_VIEWER, ROLE_AGENT, ROLE_MANAGER or ROLE_ADMIN','ROLE_AGENT');
    }
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input,$output);
        $email = strtolower(trim((string)$input->getArgument('email'))); $name = trim((string)$input->getArgument('name')); $role = (string)$input->getArgument('role');
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>180 || $name==='' || mb_strlen($name)>120 || !in_array($role,['ROLE_VIEWER','ROLE_AGENT','ROLE_MANAGER','ROLE_ADMIN'],true)) { $io->error('Invalid email, name or role.'); return Command::INVALID; }
        if ($this->em->getRepository(Account::class)->findOneBy(['email'=>$email])) { $io->error('User already exists.'); return Command::FAILURE; }
        $password = $io->askHidden('Password (minimum 12 characters, maximum 72 UTF-8 bytes)');
        if (!is_string($password) || !PasswordPolicy::accepts($password)) { $io->error('Password must be at least 12 characters and at most 72 UTF-8 bytes.'); return Command::FAILURE; }
        $user = new Account($email,$name,[$role]); $user->setPassword($this->hasher->hashPassword($user,$password));
        $this->em->wrapInTransaction(function(EntityManagerInterface $em) use($user,$role) {
            $em->persist($user); $em->flush();
            $this->audit->record(null,'account.created_cli','account',$user->getId(),['role'=>$role,'active'=>true]);
        });
        $io->success('User created.'); return Command::SUCCESS;
    }
}
