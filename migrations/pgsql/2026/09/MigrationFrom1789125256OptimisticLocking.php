<?php

declare(strict_types=1);

namespace App\Migrations;

use Articulate\Modules\Migrations\Generator\BaseMigration;

class MigrationFrom1789125256OptimisticLocking extends BaseMigration
{
    protected function up(): void
    {
        $this->addSql('CREATE TABLE "documents" ("id" INTEGER GENERATED ALWAYS AS IDENTITY NOT NULL, "view_count" INTEGER NOT NULL DEFAULT \'0\', "title" VARCHAR(120) NOT NULL DEFAULT \'\', "tags" VARCHAR(255) NOT NULL DEFAULT \'\', "version_metadata" INTEGER NOT NULL DEFAULT \'0\', "content" VARCHAR(255) NOT NULL, "version_content" INTEGER NOT NULL DEFAULT \'0\', "version_content_alt" INTEGER NOT NULL DEFAULT \'0\', PRIMARY KEY ("id"))');
    }

    protected function down(): void
    {
        $this->addSql('DROP TABLE "documents"');
    }
}
