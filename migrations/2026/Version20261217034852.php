<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261217034852 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `site_settings`
            ADD `code_block_header`  TEXT DEFAULT NULL,
            ADD `code_block_content` TEXT DEFAULT NULL,
            ADD `code_block_bottom`  TEXT DEFAULT NULL
        '
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
        /** @lang MySQL */ '
        ALTER TABLE `site_settings`
            DROP `code_block_header`,
            DROP `code_block_content`,
            DROP `code_block_bottom`
        '
        );
    }
}
