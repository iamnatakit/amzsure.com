<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\{UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface};

#[ORM\Entity]
#[ORM\Table(name: 'app_user')]
class Account implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface
{
    public const ROLES = ['ROLE_VIEWER','ROLE_AGENT','ROLE_MANAGER','ROLE_ADMIN'];
    public const MANAGED_ROLES = ['ROLE_VIEWER','ROLE_AGENT','ROLE_MANAGER'];
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;
    #[ORM\Column(length: 180, unique: true)]
    private string $email;
    #[ORM\Column(type: 'json')]
    private array $roles = [];
    #[ORM\Column(length: 255)]
    private string $password = '';
    #[ORM\Column(length: 120)]
    private string $name;
    #[ORM\Column(name: 'is_active', options: ['default'=>true])]
    private bool $active = true;
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $createdAt = null;
    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\Column(name: 'mfa_secret', length: 255, nullable: true)]
    private ?string $mfaSecret = null;
    #[ORM\Column(name: 'mfa_last_step', nullable: true)]
    private ?int $mfaLastStep = null;
    #[ORM\Column(name: 'mfa_recovery_hashes', type: 'text', nullable: true)]
    private ?string $mfaRecoveryHashes = null;
    public function getMfaRecoveryHashes(): ?string {return $this->mfaRecoveryHashes;}
    public function mfaEnabled(): bool {return $this->mfaSecret!==null;}
    public function getMfaSecret(): ?string {return $this->mfaSecret;}

    public function __construct(string $email, string $name, array $roles)
    {
        $this->email = strtolower(trim($email)); $this->name = $name;
        if (!$roles || array_diff($roles,self::ROLES)) throw new \InvalidArgumentException('Invalid account roles.');
        $this->roles = array_values(array_unique($roles));
        $this->createdAt = $this->updatedAt = new \DateTimeImmutable();
    }
    public function getId(): ?int { return $this->id; }
    public function getName(): string { return $this->name; }
    public function getUserIdentifier(): string { return $this->email; }
    public function getRoles(): array { return $this->active ? array_values(array_unique([...$this->roles,'ROLE_VIEWER'])) : []; }
    public function getPrimaryRole(): string
    {
        foreach (array_reverse(self::ROLES) as $role) if (in_array($role,$this->roles,true)) return $role;
        return 'ROLE_VIEWER';
    }
    public function isActive(): bool { return $this->active; }
    public function getCreatedAt(): ?\DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): ?\DateTimeImmutable { return $this->updatedAt; }
    public function getPassword(): string { return $this->password; }
    public function setPassword(string $password): void { $this->password = $password; $this->updatedAt = new \DateTimeImmutable(); }
    public function changeManagedProfile(string $name, string $role, bool $active): void
    {
        if ($this->getPrimaryRole()==='ROLE_ADMIN' || !in_array($role,self::MANAGED_ROLES,true)) throw new \DomainException('Admin roles require a separate supervised process.');
        $this->name = $name; $this->roles = [$role]; $this->active = $active; $this->updatedAt = new \DateTimeImmutable();
    }
    public function eraseCredentials(): void {}
    public function isEqualTo(UserInterface $user): bool
    {
        return $user instanceof self
            && $this->email === $user->email
            && $this->password === $user->password
            && $this->roles === $user->roles
            && $this->active === $user->active
            && $this->mfaSecret === $user->mfaSecret;
    }
}
