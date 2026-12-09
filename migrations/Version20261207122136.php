<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207122136 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the shared subscription catalog and preserve existing daily view counts.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $user = $schema->getTable('user');
        $legacyTable = $schema->hasTable('subscription');
        $legacyColumns = $user->hasColumn('subscription');

        $this->abortIf(
            $user->hasColumn('id_subscription') || $schema->hasTable('profile_view_counter'),
            'The subscription catalog is already present or partially migrated.',
        );
        $this->abortIf($legacyTable && $legacyColumns, 'The legacy subscription schema is inconsistent.');
        $this->validateLegacyPlans($legacyTable, $legacyColumns);

        $catalog = $legacyTable ? 'subscription_plan_catalog' : 'subscription';
        $this->addSql('CREATE TABLE profile_view_counter (profile_view_day VARCHAR(10) DEFAULT NULL, daily_profile_views INT DEFAULT 0 NOT NULL, user_id INT NOT NULL, PRIMARY KEY (user_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE profile_view_counter ADD CONSTRAINT FK_5FD7C0FFA76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql("CREATE TABLE $catalog (id INT AUTO_INCREMENT NOT NULL, plan VARCHAR(7) NOT NULL, daily_view_limit INT NOT NULL, UNIQUE INDEX UNIQ_A3C664D3DD5A5B7D (plan), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4");
        $this->addSql("INSERT INTO $catalog (plan, daily_view_limit) VALUES ('free', 10), ('premium', 25), ('extra', 50), ('hard', 100)");
        $this->addSql('ALTER TABLE user ADD id_subscription INT DEFAULT NULL');

        if ($legacyTable) {
            $this->addSql('INSERT INTO profile_view_counter (user_id, profile_view_day, daily_profile_views) SELECT user_id, profile_view_day, daily_profile_views FROM subscription');
            $this->addSql("UPDATE user u LEFT JOIN subscription old ON old.user_id = u.id
                JOIN subscription_plan_catalog catalog ON catalog.plan = COALESCE(old.plan, 'free')
                SET u.id_subscription = catalog.id");
            $this->addSql('RENAME TABLE subscription TO subscription_legacy, subscription_plan_catalog TO subscription');
        } elseif ($legacyColumns) {
            $this->addSql('INSERT INTO profile_view_counter (user_id, profile_view_day, daily_profile_views) SELECT id, profile_view_day, daily_profile_views FROM user');
            $this->addSql('UPDATE user u JOIN subscription catalog ON catalog.plan = u.subscription SET u.id_subscription = catalog.id');
        } else {
            $this->addSql("UPDATE user u JOIN subscription catalog ON catalog.plan = 'free' SET u.id_subscription = catalog.id");
        }

        $this->addSql('ALTER TABLE user MODIFY id_subscription INT NOT NULL');
        $this->addSql('CREATE INDEX IDX_8D93D649800711A1 ON user (id_subscription)');
        $this->addSql('ALTER TABLE user ADD CONSTRAINT FK_8D93D649800711A1 FOREIGN KEY (id_subscription) REFERENCES subscription (id)');

        if ($legacyTable) {
            $this->addSql('DROP TABLE subscription_legacy');
        } elseif ($legacyColumns) {
            $this->addSql('ALTER TABLE user DROP subscription, DROP profile_view_day, DROP daily_profile_views');
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('The consolidated migration has no single previous schema and rolling it back would discard subscription data.');
    }

    private function validateLegacyPlans(bool $legacyTable, bool $legacyColumns): void
    {
        if ($legacyTable) {
            $unknownPlan = $this->connection->fetchOne("SELECT id FROM subscription WHERE plan NOT IN ('free', 'premium', 'extra', 'hard') LIMIT 1");
        } elseif ($legacyColumns) {
            $unknownPlan = $this->connection->fetchOne("SELECT id FROM user WHERE subscription NOT IN ('free', 'premium', 'extra', 'hard') LIMIT 1");
        } else {
            return;
        }

        $this->abortIf(false !== $unknownPlan, 'The existing subscriptions contain an unknown plan.');
    }
}
