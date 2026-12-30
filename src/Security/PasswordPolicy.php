<?php
declare(strict_types=1);
namespace App\Security;

final class PasswordPolicy
{
    // Bound UTF-8 bytes to avoid silent bcrypt truncation across supported hashers.
    public static function accepts(string $password): bool
    {
        return strlen($password)<=72 && mb_check_encoding($password,'UTF-8')
            && mb_strlen($password,'UTF-8')>=12 && !str_contains($password,"\0");
    }
}
