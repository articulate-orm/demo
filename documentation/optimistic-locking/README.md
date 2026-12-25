# Optimistic Locking

Detect lost updates when two contexts write the same row, without holding a database lock between the read and the write.

**Runnable feature command:** `app:billing:optimistic-lock`

## What This Covers

- `#[Version]` — a checked-and-bumped version column
- `#[VersionAware([...])]` — an inert acknowledgement marker for a sibling that writes guarded columns
- `OptimisticLockException` — a stale-version conflict surfaced as zero rows matched
- Recovery after a conflict without a poisoned unit of work
- The `articulate:validate` version-column coverage check

Optimistic locking is the clearest expression of Articulate's differentiator. A naive version-per-entity-class lock *breaks* under context-bounded entities: if only one sibling class mapping a table bumps and checks the version column, another sibling can silently overwrite changes undetected. Articulate makes the contract explicit and per-class, so every class writing a version-guarded column must account for the version column — either with its own `#[Version]` check or by acknowledging that it has none (`#[VersionAware]`).

Contrast with [pessimistic locking](../transactions-locking/README.md): `SELECT ... FOR UPDATE` blocks other writers for the duration of a transaction, while optimistic locking never locks and instead detects the conflict at write time.

## The Two Bounded-Context Classes

The Billing feature maps one physical `invoices` table through two classes:

```php
#[Entity(tableName: 'invoices')]
final class Invoice
{
    #[PrimaryKey]
    #[AutoIncrement]
    public ?int $id = null;

    #[Property(name: 'title', maxLength: 160)]
    public string $title;

    // The canonical version column: bumped AND checked on every UPDATE.
    #[Property]
    #[Version]
    public int $version = 0;
}

#[Entity(tableName: 'invoices')]
#[VersionAware(['version'])]
final class InvoiceTitleEdit
{
    #[PrimaryKey]
    #[AutoIncrement]
    public ?int $id = null;

    // Narrow edit path: neither bumps nor checks the shared version column.
    #[Property(name: 'title', maxLength: 160)]
    public string $title;
}
```

- `Invoice` carries `#[Version]`. Every UPDATE through this class runs `version = version + 1` **and** guards the write with `WHERE version = ?`.
- `InvoiceTitleEdit` declares class-level `#[VersionAware(['version'])]`. The attribute is inert: no SET, no WHERE, no version bump. It only tells `articulate:validate` that this class knowingly writes columns `Invoice` guards, without lost-update detection of its own.

## Happy Path

A fresh insert starts at `version = 0`; the next UPDATE guards on the version it read and bumps the row to `1`:

```php
$invoice = new Invoice();
$invoice->number = 'INV-1001';
$invoice->title = 'Initial invoice';
$em->persist($invoice);
$em->flush();               // version = 0 after INSERT

$invoice->amount = 150.0;
$em->persist($invoice);
$em->flush();               // UPDATE ... WHERE version = 0 → row is now version = 1
```

The in-memory `#[Version]` property is bumped to match the committed row.

## Conflict

When a concurrent writer moves the row on first, the stale flush guards on a version the row no longer holds, so the UPDATE matches zero rows and Articulate throws:

```php
$invoice = $em->find(Invoice::class, $id);          // reads version = 1

// A separate EntityManager loads, mutates, and commits first → row goes to version = 2.

$invoice->amount = 175.0;
$em->persist($invoice);

try {
    $em->flush();                                   // UPDATE ... WHERE version = 1 matches 0 rows
} catch (OptimisticLockException $e) {
    // stale-version conflict detected
}
```

`OptimisticLockException` does not distinguish a stale version from a deleted row — both are "zero rows matched." Telling them apart would need an extra `SELECT` the exception is meant to avoid.

## Recovery

A failed flush does not poison in-memory state: the in-memory `#[Version]` is not bumped past its pre-flush value, and there is no "manager is closed" state to reset. Re-`find()` the current row and flush again:

```php
$em->clear();
$fresh = $em->find(Invoice::class, $id);            // reads the current version
$fresh->amount = 200.0;
$em->persist($fresh);
$em->flush();                                       // succeeds against the up-to-date version
```

## Unchecked Sibling

Editing through the `#[VersionAware]` sibling leaves the shared column unchanged:

```php
$titleEdit = $em->find(InvoiceTitleEdit::class, $id);
$titleEdit->title = 'Retitled by the narrow edit path';
$em->persist($titleEdit);
$em->flush();                                       // no version bump, no WHERE version = ? guard
```

A write through this class is not seen by `Invoice`'s version check. An `Invoice` loaded before the title edit still flushes without an `OptimisticLockException`, and if it also changes `title`, it silently overwrites the edit.

## Validate Coverage (CI-critical)

There is **no runtime enforcement** that every class mapping a versioned table accounts for the version column. A class that writes a guarded `invoices` column with neither `#[Version]` nor `#[VersionAware]` silently drops out of lost-update detection until `articulate:validate` catches it:

```
Class "App\Features\Billing\Entity\InvoiceUntracked" does not account for version column "version" on table "invoices".
```

Run `articulate:validate` in CI so a new bounded-context class can't quietly opt out of the version contract. A table may have several `#[Version]` columns if they guard different columns; if their guard sets overlap, `validate` reports rival counters as an error.

## Common Pitfalls

- A `#[Version]` property must be typed `int`.
- Do **not** write the same row through two different `#[Version]`-checking classes in one flush — the first UPDATE bumps the shared column and the second conflicts with itself. A `#[VersionAware]` sibling avoids the self-conflict for a secondary write path, but its writes are not seen by the version check.
- `OptimisticLockException` cannot tell a stale version from a deleted row; treat both as "the row moved on."
- Adding a class that writes a guarded column without declaring `#[Version]` or `#[VersionAware]` compiles and runs — only `articulate:validate` surfaces the gap.

## Navigation

Previous: [Transactions and Locking](../transactions-locking/README.md)  
Base: [Documentation Index](../README.md)  
Next: [Performance](../performance/README.md)
