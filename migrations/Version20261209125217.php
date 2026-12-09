<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261209125217 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store user passions as JSON while preserving existing selections.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user ADD passions JSON DEFAULT NULL');
        $this->addSql('UPDATE user u LEFT JOIN (
            SELECT user_id, JSON_ARRAYAGG(passion) AS passions
            FROM user_passion GROUP BY user_id
        ) links ON links.user_id = u.id
        SET u.passions = COALESCE(links.passions, JSON_ARRAY())');
        $this->addSql('ALTER TABLE user MODIFY passions JSON NOT NULL');
        $this->addSql('DROP TABLE user_passion');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE TABLE user_passion (passion VARCHAR(20) NOT NULL, user_id INT NOT NULL,
            INDEX IDX_22309355A76ED395 (user_id), PRIMARY KEY (user_id, passion)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE user_passion ADD CONSTRAINT FK_22309355A76ED395 FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql("INSERT INTO user_passion (user_id, passion)
            SELECT u.id, selected.passion FROM user u
            JOIN JSON_TABLE(u.passions, '$[*]' COLUMNS (passion VARCHAR(20) PATH '$')) selected ON TRUE");
        $this->addSql('ALTER TABLE user DROP passions');
    }
}
