<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the curriculum contract type and the translated skill categories';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE curriculum ADD contract_type VARCHAR(16) DEFAULT 'permanent' NOT NULL");
        $this->addSql('CREATE TABLE skill_category (id SERIAL NOT NULL, code VARCHAR(64) NOT NULL, position INT NOT NULL, datetime_immutable TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, datetime TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_skill_category_code ON skill_category (code)');
        $this->addSql('COMMENT ON COLUMN skill_category.datetime_immutable IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE TABLE skill_category_i18n (id SERIAL NOT NULL, locale_id INT NOT NULL, skill_category_id INT NOT NULL, label VARCHAR(255) NOT NULL, datetime_immutable TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, datetime TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_9A516F6DE559DFD1 ON skill_category_i18n (locale_id)');
        $this->addSql('CREATE INDEX IDX_9A516F6DAC58042E ON skill_category_i18n (skill_category_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_skill_category_i18n_locale ON skill_category_i18n (skill_category_id, locale_id)');
        $this->addSql('COMMENT ON COLUMN skill_category_i18n.datetime_immutable IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('ALTER TABLE skill_category_i18n ADD CONSTRAINT FK_9A516F6DE559DFD1 FOREIGN KEY (locale_id) REFERENCES locale (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE skill_category_i18n ADD CONSTRAINT FK_9A516F6DAC58042E FOREIGN KEY (skill_category_id) REFERENCES skill_category (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE skill ADD category_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE skill ADD CONSTRAINT FK_5E3DE47712469DE2 FOREIGN KEY (category_id) REFERENCES skill_category (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX IDX_5E3DE47712469DE2 ON skill (category_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE skill DROP CONSTRAINT FK_5E3DE47712469DE2');
        $this->addSql('DROP INDEX IDX_5E3DE47712469DE2');
        $this->addSql('ALTER TABLE skill DROP category_id');
        $this->addSql('ALTER TABLE skill_category_i18n DROP CONSTRAINT FK_9A516F6DAC58042E');
        $this->addSql('ALTER TABLE skill_category_i18n DROP CONSTRAINT FK_9A516F6DE559DFD1');
        $this->addSql('DROP TABLE skill_category_i18n');
        $this->addSql('DROP TABLE skill_category');
        $this->addSql('ALTER TABLE curriculum DROP contract_type');
    }
}
