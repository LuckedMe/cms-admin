<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217092943 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Move the "logs"."headers" column after "url"';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `logs`
            MODIFY `headers` TEXT DEFAULT NULL AFTER `url`
        '
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `logs`
            MODIFY `headers` TEXT DEFAULT NULL AFTER `request`
        '
        );
    }
}
