<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the optional case study fields to project and project_i18n';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE project ADD duration_weeks INT DEFAULT NULL');
        $this->addSql('ALTER TABLE project_i18n ADD problem TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE project_i18n ADD solution TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE project_i18n ADD result TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE project_i18n ADD role VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE project_i18n DROP role');
        $this->addSql('ALTER TABLE project_i18n DROP result');
        $this->addSql('ALTER TABLE project_i18n DROP solution');
        $this->addSql('ALTER TABLE project_i18n DROP problem');
        $this->addSql('ALTER TABLE project DROP duration_weeks');
    }
}
