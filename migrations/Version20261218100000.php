<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store the access tokens as sha256 hashes';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_B6A2DD685F37A13B');
        $this->addSql('ALTER TABLE access_token RENAME COLUMN token TO token_hash');
        $this->addSql('ALTER TABLE access_token ALTER token_hash TYPE VARCHAR(64)');
        $this->addSql("UPDATE access_token SET token_hash = encode(sha256(convert_to(token_hash, 'UTF8')), 'hex')");
        $this->addSql('CREATE UNIQUE INDEX uniq_access_token_hash ON access_token (token_hash)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DELETE FROM access_token');
        $this->addSql('DROP INDEX uniq_access_token_hash');
        $this->addSql('ALTER TABLE access_token RENAME COLUMN token_hash TO token');
        $this->addSql('ALTER TABLE access_token ALTER token TYPE VARCHAR(128)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_B6A2DD685F37A13B ON access_token (token)');
    }
}
