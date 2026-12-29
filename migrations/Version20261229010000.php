<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229010000 extends AbstractMigration
{
    public function getDescription(): string { return 'Account lifecycle and application audit events'; }
    public function isTransactional(): bool { return !($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform); }
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD COLUMN is_active BOOLEAN DEFAULT 1 NOT NULL');
        $this->addSql('ALTER TABLE app_user ADD COLUMN created_at DATETIME DEFAULT NULL');
        $this->addSql('ALTER TABLE app_user ADD COLUMN updated_at DATETIME DEFAULT NULL');
        $s = new Schema();
        $a = $s->createTable('audit_events');
        $a->addColumn('id','integer',['autoincrement'=>true]); $a->setPrimaryKey(['id']);
        $a->addColumn('actor_id','integer',['notnull'=>false]);
        $a->addForeignKeyConstraint('app_user',['actor_id'],['id'],['onDelete'=>'SET NULL']);
        $a->addColumn('action','string',['length'=>80]); $a->addColumn('subject_type','string',['length'=>60]);
        $a->addColumn('subject_id','integer',['notnull'=>false]); $a->addColumn('metadata','json'); $a->addColumn('occurred_at','datetime_immutable');
        $a->addIndex(['occurred_at'],'IDX_AUDIT_OCCURRED_AT');
        foreach ($s->toSql($this->connection->getDatabasePlatform()) as $sql) $this->addSql($sql);
    }
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Audit history and lifecycle changes must not be discarded. Restore a verified pre-migration backup if rollback is required.');
    }
}
