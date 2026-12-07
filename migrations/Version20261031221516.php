<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261031221516 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE user_matches (id INT AUTO_INCREMENT NOT NULL, status TINYINT NOT NULL, user_one_id INT NOT NULL, user_two_id INT NOT NULL, INDEX IDX_5E2B0BB09EC8D52E (user_one_id), INDEX IDX_5E2B0BB0F59432E1 (user_two_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE user_matches ADD CONSTRAINT FK_5E2B0BB09EC8D52E FOREIGN KEY (user_one_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_matches ADD CONSTRAINT FK_5E2B0BB0F59432E1 FOREIGN KEY (user_two_id) REFERENCES user (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE user_matches DROP FOREIGN KEY FK_5E2B0BB09EC8D52E');
        $this->addSql('ALTER TABLE user_matches DROP FOREIGN KEY FK_5E2B0BB0F59432E1');
        $this->addSql('DROP TABLE user_matches');
    }
}
