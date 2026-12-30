<?php
declare(strict_types=1);
namespace App\Security;
use App\Entity\Account;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

final class MfaSession
{
    public const LOGIN_AT='_mfa_login_at';
    public const VERIFIED='_mfa_verified';
    public const RECOVERY='_mfa_recovery';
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
    public static function recoveryFingerprint(Account $account,string $hashes): string
    {
        return hash('sha256',self::fingerprint($account).':'.$hashes);
    }
    public static function recovering(SessionInterface $session,Account $account): bool
    {
        $marker=$session->get(self::RECOVERY);
        $hashes=$account->getMfaRecoveryHashes();
        return $hashes!==null&&is_array($marker)&&isset($marker['at'],$marker['fingerprint'])
            &&is_int($marker['at'])&&$marker['at']<=time()&&time()-$marker['at']<self::TTL
            &&is_string($marker['fingerprint'])&&hash_equals(self::recoveryFingerprint($account,$hashes),$marker['fingerprint']);
    }
    public static function pending(SessionInterface $session): bool
    {
        $at=$session->get(self::LOGIN_AT);
        return is_int($at)&&$at<=time()&&time()-$at<self::TTL;
    }
}
