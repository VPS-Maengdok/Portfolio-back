<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the curriculum open to freelance flag';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE curriculum ADD is_open_to_freelance BOOLEAN DEFAULT false NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE curriculum DROP is_open_to_freelance');
    }
}
