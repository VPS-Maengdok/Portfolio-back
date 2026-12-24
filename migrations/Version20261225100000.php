<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261225100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the employer and school visibility flags and the generic company sector';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE experience ADD is_company_visible BOOLEAN DEFAULT true NOT NULL');
        $this->addSql('ALTER TABLE project ADD is_company_visible BOOLEAN DEFAULT true NOT NULL');
        $this->addSql('ALTER TABLE project ADD is_school_visible BOOLEAN DEFAULT true NOT NULL');
        $this->addSql('ALTER TABLE experience_i18n ADD company_sector VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE project_i18n ADD company_sector VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE project_i18n DROP company_sector');
        $this->addSql('ALTER TABLE experience_i18n DROP company_sector');
        $this->addSql('ALTER TABLE project DROP is_school_visible');
        $this->addSql('ALTER TABLE project DROP is_company_visible');
        $this->addSql('ALTER TABLE experience DROP is_company_visible');
    }
}
