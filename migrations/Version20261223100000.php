<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the quote table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE quote (id SERIAL NOT NULL, reference VARCHAR(32) NOT NULL, type VARCHAR(16) NOT NULL, name VARCHAR(120) NOT NULL, email VARCHAR(180) NOT NULL, message TEXT NOT NULL, locale VARCHAR(2) NOT NULL, consent_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, consent_version VARCHAR(32) NOT NULL, selection JSON DEFAULT NULL, estimate JSON DEFAULT NULL, status VARCHAR(16) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, last_exchange_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, purge_after TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_quote_reference ON quote (reference)');
        $this->addSql('CREATE INDEX idx_quote_purge_after ON quote (purge_after)');
        $this->addSql('COMMENT ON COLUMN quote.consent_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN quote.created_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN quote.last_exchange_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN quote.purge_after IS \'(DC2Type:datetime_immutable)\'');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE quote');
    }
}
