<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216113613 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
        /** @lang MySQL */ '
        CREATE TABLE `site_banner_translations` (
            `id`        INT AUTO_INCREMENT NOT NULL,
            `locale`    VARCHAR(8) NOT NULL,
            `field`     VARCHAR(32) NOT NULL,
            `content`   LONGTEXT DEFAULT NULL,
            `object_id` BINARY(16) NOT NULL,

            UNIQUE INDEX `uniq_locale_object_field` (`locale`, `object_id`, `field`),
            INDEX `IDX_E5F41C1F232D562B`            (`object_id`),
            PRIMARY KEY                             (`id`)

        ) DEFAULT CHARACTER SET utf8mb4
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `site_banner_translations`
            ADD CONSTRAINT `FK_E5F41C1F232D562B`
                FOREIGN KEY (`object_id`)
                REFERENCES `site_banners` (`id`)
                ON DELETE CASCADE
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `banner_translations`
            DROP FOREIGN KEY `FK_F8B8D8B232D562B`
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        DROP TABLE `banner_translations`
        '
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
        /** @lang MySQL */ '
        CREATE TABLE `banner_translations` (
            `id`        INT AUTO_INCREMENT NOT NULL,
            `locale`    VARCHAR(8) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_ai_ci`,
            `field`     VARCHAR(32) CHARACTER SET utf8mb4 NOT NULL COLLATE `utf8mb4_0900_ai_ci`,
            `content`   LONGTEXT CHARACTER SET utf8mb4 DEFAULT NULL COLLATE `utf8mb4_0900_ai_ci`,
            `object_id` BINARY(16) NOT NULL,

            INDEX `IDX_F8B8D8B232D562B`             (`object_id`),
            UNIQUE INDEX `uniq_locale_object_field` (`locale`, `object_id`, `field`),
            PRIMARY KEY                             (`id`)

        ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_0900_ai_ci` ENGINE = InnoDB COMMENT = \'\'
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `banner_translations`
            ADD CONSTRAINT `FK_F8B8D8B232D562B`
                FOREIGN KEY (`object_id`)
                REFERENCES `site_banners` (`id`)
                ON UPDATE NO ACTION
                ON DELETE CASCADE
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `site_banner_translations`
            DROP FOREIGN KEY `FK_E5F41C1F232D562B`
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        DROP TABLE `site_banner_translations`
        '
        );
    }
}
