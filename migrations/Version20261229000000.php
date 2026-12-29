<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\Migrations\AbstractMigration;
final class Version20261229000000 extends AbstractMigration
{
    public function getDescription(): string { return 'Initial AMZSURE accounts, customers, quotations and demo policies'; }
    public function isTransactional(): bool { return !($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform); }
    public function up(Schema $schema): void
    {
        $s = new Schema();
        $u = $s->createTable('app_user');
        $u->addColumn('id','integer',['autoincrement'=>true]); $u->setPrimaryKey(['id']);
        $u->addColumn('email','string',['length'=>180]); $u->addUniqueIndex(['email']);
        $u->addColumn('name','string',['length'=>120]); $u->addColumn('roles','json'); $u->addColumn('password','string',['length'=>255]);
        $c = $s->createTable('customers'); $c->addColumn('id','integer',['autoincrement'=>true]); $c->setPrimaryKey(['id']);
        $c->addColumn('owner_id','integer'); $c->addForeignKeyConstraint('app_user',['owner_id'],['id']);
        $c->addColumn('name','string',['length'=>120]); $c->addColumn('interest','string',['length'=>40]); $c->addColumn('stage','string',['length'=>24]); $c->addColumn('created_at','datetime_immutable');
        $q = $s->createTable('quotations'); $q->addColumn('id','integer',['autoincrement'=>true]); $q->setPrimaryKey(['id']);
        $q->addColumn('owner_id','integer'); $q->addForeignKeyConstraint('app_user',['owner_id'],['id']);
        $q->addColumn('customer_id','integer'); $q->addForeignKeyConstraint('customers',['customer_id'],['id']);
        $q->addColumn('product','string',['length'=>40]); $q->addColumn('plan','string',['length'=>100]); $q->addColumn('premium_satang','integer'); $q->addColumn('status','string',['length'=>24]); $q->addColumn('created_at','datetime_immutable');
        $p = $s->createTable('policies'); $p->addColumn('id','integer',['autoincrement'=>true]); $p->setPrimaryKey(['id']);
        $p->addColumn('owner_id','integer'); $p->addForeignKeyConstraint('app_user',['owner_id'],['id']);
        $p->addColumn('quotation_id','integer'); $p->addUniqueIndex(['quotation_id']); $p->addForeignKeyConstraint('quotations',['quotation_id'],['id']);
        $p->addColumn('status','string',['length'=>24]); $p->addColumn('created_at','datetime_immutable');
        foreach ($s->toSql($this->connection->getDatabasePlatform()) as $sql) $this->addSql($sql);
    }
    public function down(Schema $schema): void
    {
        foreach (['policies','quotations','customers','app_user'] as $table) $this->addSql('DROP TABLE '.$table);
    }
}
