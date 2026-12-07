<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261020150838 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE photo DROP FOREIGN KEY `FK_14B78418CCFA12B8`');
        $this->addSql('DROP INDEX IDX_14B78418CCFA12B8 ON photo');
        $this->addSql('ALTER TABLE photo CHANGE profile_id user_id INT NOT NULL');
        $this->addSql('ALTER TABLE photo ADD CONSTRAINT FK_14B78418A76ED395 FOREIGN KEY (user_id) REFERENCES user (id)');
        $this->addSql('CREATE INDEX IDX_14B78418A76ED395 ON photo (user_id)');
        $this->addSql('ALTER TABLE user ADD description TEXT NOT NULL, ADD serious_relationship TINYINT NOT NULL, ADD birthdate DATE NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE photo DROP FOREIGN KEY FK_14B78418A76ED395');
        $this->addSql('DROP INDEX IDX_14B78418A76ED395 ON photo');
        $this->addSql('ALTER TABLE photo CHANGE user_id profile_id INT NOT NULL');
        $this->addSql('ALTER TABLE photo ADD CONSTRAINT `FK_14B78418CCFA12B8` FOREIGN KEY (profile_id) REFERENCES profile (id) ON UPDATE NO ACTION ON DELETE NO ACTION');
        $this->addSql('CREATE INDEX IDX_14B78418CCFA12B8 ON photo (profile_id)');
        $this->addSql('ALTER TABLE user DROP description, DROP serious_relationship, DROP birthdate');
    }
}
