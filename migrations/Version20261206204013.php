<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261206204013 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Move each user’s subscription and daily view counter into a dedicated table.';
    }

    public function up(Schema $schema): void
    {
        $platform = $this->connection->getDatabasePlatform();
        $plan = $platform->quoteSingleIdentifier('plan');

        $subscription = new Table('subscription');
        $subscription->addColumn('id', Types::INTEGER, ['autoincrement' => true]);
        $subscription->addColumn($plan, Types::STRING, ['length' => 7, 'default' => 'free']);
        $subscription->addColumn('profile_view_day', Types::STRING, ['length' => 10, 'notnull' => false]);
        $subscription->addColumn('daily_profile_views', Types::INTEGER, ['default' => 0]);
        $subscription->addColumn('user_id', Types::INTEGER);
        $subscription->setPrimaryKey(['id']);
        $subscription->addUniqueIndex(['user_id'], 'UNIQ_A3C664D3A76ED395');
        $subscription->addForeignKeyConstraint('user', ['user_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_A3C664D3A76ED395');

        foreach ($platform->getCreateTableSQL($subscription) as $sql) {
            $this->addSql($sql);
        }

        $this->addSql("INSERT INTO subscription (user_id, $plan, profile_view_day, daily_profile_views)
            SELECT id, subscription, profile_view_day, daily_profile_views FROM user");
        $this->addSql('ALTER TABLE user DROP COLUMN daily_profile_views');
        $this->addSql('ALTER TABLE user DROP COLUMN profile_view_day');
        $this->addSql('ALTER TABLE user DROP COLUMN subscription');
    }

    public function down(Schema $schema): void
    {
        $plan = $this->connection->getDatabasePlatform()->quoteSingleIdentifier('plan');
        $this->addSql("ALTER TABLE user ADD COLUMN subscription VARCHAR(7) DEFAULT 'free' NOT NULL");
        $this->addSql('ALTER TABLE user ADD COLUMN profile_view_day VARCHAR(10) DEFAULT NULL');
        $this->addSql('ALTER TABLE user ADD COLUMN daily_profile_views INTEGER DEFAULT 0 NOT NULL');
        $this->addSql("UPDATE user
            SET subscription = (SELECT $plan FROM subscription WHERE subscription.user_id = user.id),
                profile_view_day = (SELECT profile_view_day FROM subscription WHERE subscription.user_id = user.id),
                daily_profile_views = (SELECT daily_profile_views FROM subscription WHERE subscription.user_id = user.id)
            WHERE EXISTS (SELECT 1 FROM subscription WHERE subscription.user_id = user.id)");
        $this->addSql('DROP TABLE subscription');
    }
}
