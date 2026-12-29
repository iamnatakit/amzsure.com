<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\Migrations\AbstractMigration;
final class Version20261229030000 extends AbstractMigration
{
    public function getDescription(): string { return 'Phase 3 demo agents, promotions, payment schedules and finance ledger'; }
    public function isTransactional(): bool { return !($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform); }
    public function up(Schema $schema): void
    {
        $s=new Schema();
        $t=$s->createTable('agent_teams'); $t->addColumn('id','integer',['autoincrement'=>true]); $t->setPrimaryKey(['id']);
        $t->addColumn('code','string',['length'=>40]);
        $t->addUniqueIndex(['code']);
        $t->addColumn('name','string',['length'=>120]);
        $t->addColumn('manager_id','integer');
        $t->addForeignKeyConstraint('app_user',['manager_id'],['id']);
        $t->addColumn('created_at','datetime_immutable');
        $t=$s->createTable('agent_profiles'); $t->addColumn('id','integer',['autoincrement'=>true]); $t->setPrimaryKey(['id']);
        $t->addColumn('owner_id','integer');
        $t->addUniqueIndex(['owner_id']);
        $t->addForeignKeyConstraint('app_user',['owner_id'],['id']);
        $t->addColumn('team_id','integer',['notnull'=>false]);
        $t->addForeignKeyConstraint('agent_teams',['team_id'],['id']);
        $t->addColumn('referral_code','string',['length'=>40]);
        $t->addUniqueIndex(['referral_code']);
        $t->addColumn('rate_bps','integer');
        $t->addColumn('wallet_satang','integer');
        $t->addColumn('revision','integer',['default'=>1]);
        $t->addColumn('created_at','datetime_immutable');
        $t->addColumn('updated_at','datetime_immutable');
        $t=$s->createTable('recruit_applications'); $t->addColumn('id','integer',['autoincrement'=>true]); $t->setPrimaryKey(['id']);
        $t->addColumn('owner_id','integer');
        $t->addForeignKeyConstraint('app_user',['owner_id'],['id']);
        $t->addColumn('candidate_name','string',['length'=>120]);
        $t->addColumn('source','string',['length'=>40]);
        $t->addColumn('referral_code','string',['length'=>40,'notnull'=>false]);
        $t->addColumn('status','string',['length'=>24]);
        $t->addColumn('revision','integer',['default'=>1]);
        $t->addColumn('created_at','datetime_immutable');
        $t=$s->createTable('promotions'); $t->addColumn('id','integer',['autoincrement'=>true]); $t->setPrimaryKey(['id']);
        $t->addColumn('code','string',['length'=>40]);
        $t->addUniqueIndex(['code']);
        $t->addColumn('name','string',['length'=>120]);
        $t->addColumn('discount_bps','integer');
        $t->addColumn('active','boolean',['default'=>true]);
        $t->addColumn('starts_at','datetime_immutable');
        $t->addColumn('ends_at','datetime_immutable');
        $t->addColumn('created_at','datetime_immutable');
        $t=$s->createTable('payment_plans'); $t->addColumn('id','integer',['autoincrement'=>true]); $t->setPrimaryKey(['id']);
        $t->addColumn('order_id','integer');
        $t->addUniqueIndex(['order_id']);
        $t->addForeignKeyConstraint('sales_orders',['order_id'],['id']);
        $t->addColumn('owner_id','integer');
        $t->addForeignKeyConstraint('app_user',['owner_id'],['id']);
        $t->addColumn('profile_id','integer');
        $t->addForeignKeyConstraint('agent_profiles',['profile_id'],['id']);
        $t->addColumn('gross_satang','integer');
        $t->addColumn('discount_satang','integer');
        $t->addColumn('net_satang','integer');
        $t->addColumn('paid_satang','integer');
        $t->addColumn('promotion_code','string',['length'=>40,'notnull'=>false]);
        $t->addColumn('commission_rate_bps','integer');
        $t->addColumn('commission_satang','integer');
        $t->addColumn('number_of_payments','integer');
        $t->addColumn('status','string',['length'=>24]);
        $t->addColumn('revision','integer',['default'=>1]);
        $t->addColumn('created_at','datetime_immutable');
        $t=$s->createTable('payment_installments'); $t->addColumn('id','integer',['autoincrement'=>true]); $t->setPrimaryKey(['id']);
        $t->addColumn('plan_id','integer');
        $t->addForeignKeyConstraint('payment_plans',['plan_id'],['id']);
        $t->addColumn('sequence_no','integer');
        $t->addUniqueIndex(['plan_id','sequence_no'],'uniq_payment_sequence');
        $t->addColumn('amount_satang','integer');
        $t->addColumn('status','string',['length'=>24]);
        $t->addColumn('due_at','datetime_immutable');
        $t->addColumn('settled_at','datetime_immutable',['notnull'=>false]);
        $t=$s->createTable('finance_journals'); $t->addColumn('id','integer',['autoincrement'=>true]); $t->setPrimaryKey(['id']);
        $t->addColumn('owner_id','integer');
        $t->addForeignKeyConstraint('app_user',['owner_id'],['id']);
        $t->addColumn('event_key','string',['length'=>80]);
        $t->addUniqueIndex(['event_key']);
        $t->addColumn('event_type','string',['length'=>32]);
        $t->addColumn('debit_account','string',['length'=>40]);
        $t->addColumn('credit_account','string',['length'=>40]);
        $t->addColumn('amount_satang','integer');
        $t->addColumn('created_at','datetime_immutable');
        $t=$s->createTable('wallet_payouts'); $t->addColumn('id','integer',['autoincrement'=>true]); $t->setPrimaryKey(['id']);
        $t->addColumn('owner_id','integer');
        $t->addForeignKeyConstraint('app_user',['owner_id'],['id']);
        $t->addColumn('profile_id','integer');
        $t->addForeignKeyConstraint('agent_profiles',['profile_id'],['id']);
        $t->addColumn('amount_satang','integer');
        $t->addColumn('status','string',['length'=>24]);
        $t->addColumn('revision','integer',['default'=>1]);
        $t->addColumn('created_at','datetime_immutable');
        $t->addColumn('decided_at','datetime_immutable',['notnull'=>false]);
        foreach ($s->toSql($this->connection->getDatabasePlatform()) as $sql) $this->addSql($sql);
    }
    public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('Restore verified pre-migration backup.'); }
}
