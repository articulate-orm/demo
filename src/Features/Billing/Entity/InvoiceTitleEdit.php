<?php

namespace App\Features\Billing\Entity;

use Articulate\Attributes\Entity;
use Articulate\Attributes\Indexes\AutoIncrement;
use Articulate\Attributes\Indexes\PrimaryKey;
use Articulate\Attributes\Property;
use Articulate\Attributes\VersionAware;

/**
 * A second bounded-context class mapping the same `invoices` table: a narrow
 * title/notes-only edit path.
 *
 * It declares class-level #[VersionAware(['version'])], an inert marker: no SET,
 * no WHERE, no version bump. It only tells articulate:validate that this class
 * knowingly writes columns guarded by Invoice's #[Version]. A write through this
 * class is therefore not seen by Invoice's version check: a stale Invoice flushes
 * without a conflict, and overwrites this edit if it changes the same column.
 */
#[Entity(tableName: 'invoices')]
#[VersionAware(['version'])]
final class InvoiceTitleEdit
{
    #[PrimaryKey]
    #[AutoIncrement]
    public ?int $id = null;

    #[Property(name: 'title', maxLength: 160)]
    public string $title;

    #[Property(maxLength: 500, nullable: true)]
    public ?string $notes = null;
}
