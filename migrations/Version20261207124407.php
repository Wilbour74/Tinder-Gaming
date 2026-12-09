<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207124407 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store subscription prices in euro cents.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE subscription ADD price_in_cents INT DEFAULT 0 NOT NULL');
        $this->addSql("UPDATE subscription SET price_in_cents = CASE plan
            WHEN 'premium' THEN 500
            WHEN 'extra' THEN 1000
            WHEN 'hard' THEN 1500
            ELSE 0
        END");
        $this->addSql('ALTER TABLE subscription ALTER price_in_cents DROP DEFAULT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE subscription DROP price_in_cents');
    }
}
