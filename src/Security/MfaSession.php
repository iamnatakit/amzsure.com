<?php
declare(strict_types=1);
namespace App\Security;
use App\Entity\Account;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

final class MfaSession
{
    public const LOGIN_AT='_mfa_login_at';
    public const VERIFIED='_mfa_verified';
    public const SETUP='_mfa_setup';
    public const TTL=300;
    public static function fingerprint(Account $account): string
    {
        return hash('sha256',$account->getId().':'.$account->getPassword().':'.$account->getMfaSecret());
    }
    public static function verified(SessionInterface $session,Account $account): bool
    {
        $marker=$session->get(self::VERIFIED);
        return is_string($marker)&&hash_equals(self::fingerprint($account),$marker);
    }
    public static function pending(SessionInterface $session): bool
    {
        $at=$session->get(self::LOGIN_AT);
        return is_int($at)&&$at<=time()&&time()-$at<self::TTL;
    }
}
