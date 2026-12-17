<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217123611 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store the forecast of each French game';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE forecast (game VARCHAR(20) NOT NULL, result JSON NOT NULL, PRIMARY KEY (game))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE forecast');
    }
}
