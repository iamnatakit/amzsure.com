<?php
declare(strict_types=1);
namespace App\Entity;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

#[ORM\Entity]
#[ORM\Table(name: 'app_user')]
class Account implements UserInterface, PasswordAuthenticatedUserInterface
{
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
    public function __construct(string $email, string $name, array $roles)
    {
        $this->email = strtolower(trim($email));
        $this->name = $name;
        $this->roles = $roles;
    }
    public function getId(): ?int { return $this->id; }
    public function getName(): string { return $this->name; }
    public function getUserIdentifier(): string { return $this->email; }
    public function getRoles(): array { return array_values(array_unique([...$this->roles, 'ROLE_VIEWER'])); }
    public function getPassword(): string { return $this->password; }
    public function setPassword(string $password): void { $this->password = $password; }
    public function eraseCredentials(): void {}
}
