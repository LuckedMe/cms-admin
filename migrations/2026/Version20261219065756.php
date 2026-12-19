<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261219065756 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the "faqs"."system_key" column and the unique index "uniq_site_system_key"';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `faqs`
            ADD `system_key` VARCHAR(255) DEFAULT NULL,
            ADD UNIQUE INDEX `uniq_site_system_key` (`system_key`, `site_id`)
        '
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `faqs`
            DROP INDEX `uniq_site_system_key`,
            DROP `system_key`
        '
        );
    }
}
