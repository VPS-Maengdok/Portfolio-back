<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270103100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Drop the unused cv_description column of project translations';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE project_i18n DROP cv_description');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE project_i18n ADD cv_description TEXT DEFAULT NULL');
    }
}
