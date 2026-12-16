<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216093403 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
        /** @lang MySQL */ '
        CREATE TABLE `faq_item_translations` (
            `id`        INT AUTO_INCREMENT NOT NULL,
            `locale`    VARCHAR(8) NOT NULL,
            `field`     VARCHAR(32) NOT NULL,
            `content`   LONGTEXT DEFAULT NULL,
            `object_id` BINARY(16) NOT NULL,

            UNIQUE INDEX `uniq_locale_object_field` (`locale`, `object_id`, `field`),
            INDEX `IDX_930C1CBA232D562B`            (`object_id`),
            PRIMARY KEY                             (`id`)

        ) DEFAULT CHARACTER SET utf8mb4
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        CREATE TABLE `faq_items` (
            `id`         BINARY(16) NOT NULL,
            `created_at` DATETIME(6) DEFAULT NULL,
            `updated_at` DATETIME(6) DEFAULT NULL,
            `title`      VARCHAR(255) DEFAULT NULL,
            `content`    TEXT DEFAULT NULL,
            `active`     TINYINT DEFAULT 1 NOT NULL,
            `position`   INT UNSIGNED DEFAULT 0 NOT NULL,
            `faq_id`     BINARY(16) DEFAULT NULL,

            INDEX `idx_active`     (`active`),
            INDEX `idx_position`   (`position`),
            INDEX `fk_faq_id`      (`faq_id`),
            INDEX `idx_created_at` (`created_at`),
            INDEX `idx_updated_at` (`updated_at`),
            UNIQUE INDEX `uniq_id` (`id`),
            PRIMARY KEY            (`id`)

        ) DEFAULT CHARACTER SET utf8mb4
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        CREATE TABLE `faq_translations` (
            `id`        INT AUTO_INCREMENT NOT NULL,
            `locale`    VARCHAR(8) NOT NULL,
            `field`     VARCHAR(32) NOT NULL,
            `content`   LONGTEXT DEFAULT NULL,
            `object_id` BINARY(16) NOT NULL,

            UNIQUE INDEX `uniq_locale_object_field` (`locale`, `object_id`, `field`),
            INDEX `IDX_99569DA2232D562B`            (`object_id`),
            PRIMARY KEY                             (`id`)

        ) DEFAULT CHARACTER SET utf8mb4
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        CREATE TABLE `faqs` (
            `id`         BINARY(16) NOT NULL,
            `created_at` DATETIME(6) DEFAULT NULL,
            `updated_at` DATETIME(6) DEFAULT NULL,
            `title`      VARCHAR(255) DEFAULT NULL,
            `active`     TINYINT DEFAULT 1 NOT NULL,
            `position`   INT UNSIGNED DEFAULT 0 NOT NULL,
            `site_id`    BINARY(16) DEFAULT NULL,

            INDEX `idx_active`     (`active`),
            INDEX `idx_position`   (`position`),
            INDEX `fk_site_id`     (`site_id`),
            INDEX `idx_created_at` (`created_at`),
            INDEX `idx_updated_at` (`updated_at`),
            UNIQUE INDEX `uniq_id` (`id`),
            PRIMARY KEY            (`id`)

        ) DEFAULT CHARACTER SET utf8mb4
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `faq_item_translations`
            ADD CONSTRAINT `FK_930C1CBA232D562B`
                FOREIGN KEY (`object_id`)
                REFERENCES `faq_items` (`id`)
                ON DELETE CASCADE
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `faq_items`
            ADD CONSTRAINT `FK_45CA334881BEC8C2`
                FOREIGN KEY (`faq_id`)
                REFERENCES `faqs` (`id`)
                ON DELETE CASCADE
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `faq_translations`
            ADD CONSTRAINT `FK_99569DA2232D562B`
                FOREIGN KEY (`object_id`)
                REFERENCES `faqs` (`id`)
                ON DELETE CASCADE
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `faqs`
            ADD CONSTRAINT `FK_8934BEE5F6BD1646`
                FOREIGN KEY (`site_id`)
                REFERENCES `sites` (`id`)
                ON DELETE CASCADE
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        CREATE INDEX `idx_position` ON `navigations` (`position`)
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        CREATE INDEX `idx_position` ON `page_related_articles` (`position`)
        '
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `faq_item_translations`
            DROP FOREIGN KEY `FK_930C1CBA232D562B`
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `faq_items`
            DROP FOREIGN KEY `FK_45CA334881BEC8C2`
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `faq_translations`
            DROP FOREIGN KEY `FK_99569DA2232D562B`
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `faqs`
            DROP FOREIGN KEY `FK_8934BEE5F6BD1646`
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        DROP TABLE `faq_item_translations`
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        DROP TABLE `faq_items`
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        DROP TABLE `faq_translations`
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        DROP TABLE `faqs`
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        DROP INDEX `idx_position` ON `navigations`
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        DROP INDEX `idx_position` ON `page_related_articles`
        '
        );
    }
}
