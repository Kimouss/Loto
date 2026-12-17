<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217131558 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep the ten grids published after each draw and their subsequent outcome';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE forecast_snapshot (created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, outcome JSON DEFAULT NULL, game VARCHAR(20) NOT NULL, period VARCHAR(10) NOT NULL, slot VARCHAR(20) NOT NULL, grids JSON NOT NULL, PRIMARY KEY (game, period, slot))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE forecast_snapshot');
    }
}
