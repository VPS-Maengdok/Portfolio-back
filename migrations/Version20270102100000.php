<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Drop the unused project relation of the link translations';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE link_i18n DROP CONSTRAINT FK_4E118A3F166D1F9C');
        $this->addSql('DROP INDEX IDX_4E118A3F166D1F9C');
        $this->addSql('ALTER TABLE link_i18n DROP project_id');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE link_i18n ADD project_id INT DEFAULT NULL');
        $this->addSql('CREATE INDEX IDX_4E118A3F166D1F9C ON link_i18n (project_id)');
        $this->addSql('ALTER TABLE link_i18n ADD CONSTRAINT FK_4E118A3F166D1F9C FOREIGN KEY (project_id) REFERENCES project (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
    }
}
