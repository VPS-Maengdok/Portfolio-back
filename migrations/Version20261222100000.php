<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the service offer and service option catalog tables';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE service_offer (id SERIAL NOT NULL, price_from INT NOT NULL, period VARCHAR(16) DEFAULT NULL, is_highlighted BOOLEAN NOT NULL, is_example BOOLEAN NOT NULL, is_active BOOLEAN NOT NULL, position INT NOT NULL, datetime_immutable TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, datetime TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('COMMENT ON COLUMN service_offer.datetime_immutable IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE TABLE service_offer_i18n (id SERIAL NOT NULL, locale_id INT NOT NULL, service_offer_id INT NOT NULL, label VARCHAR(255) NOT NULL, items JSON NOT NULL, datetime_immutable TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, datetime TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_97FF0F35E559DFD1 ON service_offer_i18n (locale_id)');
        $this->addSql('CREATE INDEX IDX_97FF0F35AAB02FD3 ON service_offer_i18n (service_offer_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_service_offer_i18n_locale ON service_offer_i18n (service_offer_id, locale_id)');
        $this->addSql('COMMENT ON COLUMN service_offer_i18n.datetime_immutable IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE TABLE service_option (id SERIAL NOT NULL, kind VARCHAR(16) NOT NULL, code VARCHAR(64) NOT NULL, price INT DEFAULT NULL, weeks NUMERIC(5, 2) DEFAULT NULL, multiplier NUMERIC(4, 2) DEFAULT NULL, weeks_factor NUMERIC(4, 2) DEFAULT NULL, is_example BOOLEAN NOT NULL, is_active BOOLEAN NOT NULL, position INT NOT NULL, datetime_immutable TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, datetime TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_service_option_kind_code ON service_option (kind, code)');
        $this->addSql('COMMENT ON COLUMN service_option.datetime_immutable IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE TABLE service_option_i18n (id SERIAL NOT NULL, locale_id INT NOT NULL, service_option_id INT NOT NULL, label VARCHAR(255) NOT NULL, description TEXT DEFAULT NULL, datetime_immutable TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, datetime TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_DBC294D9E559DFD1 ON service_option_i18n (locale_id)');
        $this->addSql('CREATE INDEX IDX_DBC294D9FF552725 ON service_option_i18n (service_option_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_service_option_i18n_locale ON service_option_i18n (service_option_id, locale_id)');
        $this->addSql('COMMENT ON COLUMN service_option_i18n.datetime_immutable IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('ALTER TABLE service_offer_i18n ADD CONSTRAINT FK_97FF0F35E559DFD1 FOREIGN KEY (locale_id) REFERENCES locale (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE service_offer_i18n ADD CONSTRAINT FK_97FF0F35AAB02FD3 FOREIGN KEY (service_offer_id) REFERENCES service_offer (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE service_option_i18n ADD CONSTRAINT FK_DBC294D9E559DFD1 FOREIGN KEY (locale_id) REFERENCES locale (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE service_option_i18n ADD CONSTRAINT FK_DBC294D9FF552725 FOREIGN KEY (service_option_id) REFERENCES service_option (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE service_option_i18n DROP CONSTRAINT FK_DBC294D9FF552725');
        $this->addSql('ALTER TABLE service_option_i18n DROP CONSTRAINT FK_DBC294D9E559DFD1');
        $this->addSql('ALTER TABLE service_offer_i18n DROP CONSTRAINT FK_97FF0F35AAB02FD3');
        $this->addSql('ALTER TABLE service_offer_i18n DROP CONSTRAINT FK_97FF0F35E559DFD1');
        $this->addSql('DROP TABLE service_option_i18n');
        $this->addSql('DROP TABLE service_option');
        $this->addSql('DROP TABLE service_offer_i18n');
        $this->addSql('DROP TABLE service_offer');
    }
}
