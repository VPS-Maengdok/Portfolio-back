<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the project example flag';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE project ADD is_example BOOLEAN DEFAULT false NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE project DROP is_example');
    }
}
