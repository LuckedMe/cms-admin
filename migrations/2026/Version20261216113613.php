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
        RENAME TABLE `banner_translations` TO `site_banner_translations`
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `site_banner_translations`
            DROP FOREIGN KEY `FK_F8B8D8B232D562B`
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `site_banner_translations`
            RENAME INDEX `IDX_F8B8D8B232D562B` TO `IDX_E5F41C1F232D562B`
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
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
        /** @lang MySQL */ '
        RENAME TABLE `site_banner_translations` TO `banner_translations`
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `banner_translations`
            DROP FOREIGN KEY `FK_E5F41C1F232D562B`
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `banner_translations`
            RENAME INDEX `IDX_E5F41C1F232D562B` TO `IDX_F8B8D8B232D562B`
        '
        );

        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `banner_translations`
            ADD CONSTRAINT `FK_F8B8D8B232D562B`
                FOREIGN KEY (`object_id`)
                REFERENCES `site_banners` (`id`)
                ON DELETE CASCADE
        '
        );
    }
}
