<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\Migrations\AbstractMigration;
final class Version20261231080400 extends AbstractMigration
{
    public function getDescription(): string {return 'Private document encryption and scan provenance; existing files remain legacy and blocked';}
    public function isTransactional(): bool {return !($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform);}
    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE order_documents ADD encryption_version VARCHAR(16) DEFAULT 'legacy' NOT NULL");
        $this->addSql("ALTER TABLE order_documents ADD scan_status VARCHAR(24) DEFAULT 'LEGACY' NOT NULL");
    }
    public function down(Schema $schema): void {$this->throwIrreversibleMigrationException('Restore verified pre-migration backup.');}
}
