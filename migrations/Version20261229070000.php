<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\Migrations\AbstractMigration;
final class Version20261229070000 extends AbstractMigration
{
    public function getDescription(): string {return 'Phase 7 isolated provider sandbox queue and idempotent webhook receipts';}
    public function isTransactional(): bool {return !($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform);}
    public function up(Schema $schema): void
    {
        $s=new Schema();
        $t=$s->createTable('provider_submissions');
        $t->addColumn('id','integer',['autoincrement'=>true]);$t->setPrimaryKey(['id']);
        $t->addColumn('order_id','integer');$t->addForeignKeyConstraint('sales_orders',['order_id'],['id']);$t->addUniqueIndex(['order_id']);
        $t->addColumn('owner_id','integer');$t->addForeignKeyConstraint('app_user',['owner_id'],['id']);
        $t->addColumn('provider_code','string',['length'=>40]);
        $t->addColumn('plan_code','string',['length'=>70]);
        $t->addColumn('premium_satang','integer');
        $t->addColumn('idempotency_key','string',['length'=>32]);$t->addUniqueIndex(['idempotency_key']);
        $t->addColumn('provider_reference','string',['length'=>48,'notnull'=>false]);$t->addUniqueIndex(['provider_reference']);
        $t->addColumn('scenario','string',['length'=>24]);
        $t->addColumn('status','string',['length'=>24]);$t->addColumn('attempts','integer');
        $t->addColumn('last_code','string',['length'=>40]);$t->addColumn('next_attempt_at','datetime_immutable',['notnull'=>false]);
        $t->addIndex(['status','next_attempt_at'],'idx_provider_due');
        $t->addColumn('reconciliation_status','string',['length'=>24]);$t->addColumn('reconciled_at','datetime_immutable',['notnull'=>false]);
        $t->addColumn('revision','integer',['default'=>1]);$t->addColumn('created_at','datetime_immutable');$t->addColumn('updated_at','datetime_immutable');
        $t=$s->createTable('provider_webhook_events');
        $t->addColumn('id','integer',['autoincrement'=>true]);$t->setPrimaryKey(['id']);
        $t->addColumn('submission_id','integer');$t->addForeignKeyConstraint('provider_submissions',['submission_id'],['id']);
        $t->addColumn('event_key','string',['length'=>64]);$t->addUniqueIndex(['event_key']);
        $t->addColumn('body_hash','string',['length'=>64]);$t->addColumn('status','string',['length'=>24]);$t->addColumn('received_at','datetime_immutable');
        foreach($s->toSql($this->connection->getDatabasePlatform()) as $sql)$this->addSql($sql);
    }
    public function down(Schema $schema): void {$this->throwIrreversibleMigrationException('Restore verified pre-migration backup.');}
}
