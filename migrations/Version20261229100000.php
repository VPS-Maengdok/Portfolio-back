<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the picture translations holding the alternative text';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE picture_i18n (id SERIAL NOT NULL, locale_id INT NOT NULL, picture_id INT NOT NULL, alt VARCHAR(255) NOT NULL, datetime_immutable TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, datetime TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_40B69D03E559DFD1 ON picture_i18n (locale_id)');
        $this->addSql('CREATE INDEX IDX_40B69D03EE45BDBF ON picture_i18n (picture_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_picture_i18n_locale ON picture_i18n (picture_id, locale_id)');
        $this->addSql('COMMENT ON COLUMN picture_i18n.datetime_immutable IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('ALTER TABLE picture_i18n ADD CONSTRAINT FK_40B69D03E559DFD1 FOREIGN KEY (locale_id) REFERENCES locale (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE picture_i18n ADD CONSTRAINT FK_40B69D03EE45BDBF FOREIGN KEY (picture_id) REFERENCES picture (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE picture_i18n DROP CONSTRAINT FK_40B69D03E559DFD1');
        $this->addSql('ALTER TABLE picture_i18n DROP CONSTRAINT FK_40B69D03EE45BDBF');
        $this->addSql('DROP TABLE picture_i18n');
    }
}
