<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\Migrations\AbstractMigration;
final class Version20261230080200 extends AbstractMigration
{
    public function getDescription(): string {return 'Encrypted per-account MFA secrets and monotonic TOTP replay counter';}
    public function isTransactional(): bool {return !($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform);}
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD mfa_secret VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE app_user ADD mfa_last_step INT DEFAULT NULL');
    }
    public function down(Schema $schema): void {$this->throwIrreversibleMigrationException('Restore verified pre-migration backup.');}
}
