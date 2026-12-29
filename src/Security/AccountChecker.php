<?php
declare(strict_types=1);
namespace App\Security;
use App\Entity\Account;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\{UserCheckerInterface, UserInterface};

final class AccountChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
        if ($user instanceof Account && !$user->isActive()) throw new CustomUserMessageAccountStatusException('Account is unavailable.');
    }
    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void { $this->checkPreAuth($user); }
}
