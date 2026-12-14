<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261214194930 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rattache chaque compte à son abonnement Stripe existant.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user ADD stripe_subscription_id VARCHAR(255) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_8D93D649B5DBB761 ON user (stripe_subscription_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_8D93D649B5DBB761 ON user');
        $this->addSql('ALTER TABLE user DROP stripe_subscription_id');
    }
}
