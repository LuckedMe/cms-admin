<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216233728 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `faqs`
            ADD `show_title` TINYINT DEFAULT 1 NOT NULL,
            DROP `admin_title`
        '
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `faqs`
            ADD `admin_title` VARCHAR(255) DEFAULT NULL,
            DROP `show_title`
        '
        );
    }
}
