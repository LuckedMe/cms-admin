<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261219072843 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rename the "faqs"."system_key" column to "slug" and its unique index to "uniq_site_slug"';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `faqs`
            RENAME COLUMN `system_key` TO `slug`,
            RENAME INDEX `uniq_site_system_key` TO `uniq_site_slug`
        '
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `faqs`
            RENAME COLUMN `slug` TO `system_key`,
            RENAME INDEX `uniq_site_slug` TO `uniq_site_system_key`
        '
        );
    }
}
