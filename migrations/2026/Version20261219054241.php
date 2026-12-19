<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261219054241 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rename the "logs"."content" column to "context"';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `logs`
            CHANGE `content` `context` TEXT DEFAULT NULL
        '
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `logs`
            CHANGE `context` `content` TEXT DEFAULT NULL
        '
        );
    }
}
