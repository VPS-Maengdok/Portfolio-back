<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20270102110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Drop the unused curriculum visa flag and the visa availability link of the countries';
    }

    public function up(Schema $schema): void
    {
        $orphans = 'SELECT c.id FROM country c WHERE c.visa_availability_id IS NOT NULL AND c.expected_country_id IS NULL'
            . ' AND NOT EXISTS (SELECT 1 FROM curriculum cu WHERE cu.location_id = c.id)'
            . ' AND NOT EXISTS (SELECT 1 FROM company co WHERE co.country_id = c.id)'
            . ' AND NOT EXISTS (SELECT 1 FROM school s WHERE s.country_id = c.id)';

        $this->addSql('DELETE FROM country_i18n WHERE country_id IN (' . $orphans . ')');
        $this->addSql('DELETE FROM country WHERE id IN (' . $orphans . ')');
        $this->addSql('ALTER TABLE country DROP CONSTRAINT FK_5373C966D641A739');
        $this->addSql('DROP INDEX IDX_5373C966D641A739');
        $this->addSql('ALTER TABLE country DROP visa_availability_id');
        $this->addSql('ALTER TABLE curriculum DROP has_visa');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE curriculum ADD has_visa BOOLEAN NOT NULL DEFAULT FALSE');
        $this->addSql('ALTER TABLE curriculum ALTER has_visa DROP DEFAULT');
        $this->addSql('ALTER TABLE country ADD visa_availability_id INT DEFAULT NULL');
        $this->addSql('CREATE INDEX IDX_5373C966D641A739 ON country (visa_availability_id)');
        $this->addSql('ALTER TABLE country ADD CONSTRAINT FK_5373C966D641A739 FOREIGN KEY (visa_availability_id) REFERENCES curriculum (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
    }
}
