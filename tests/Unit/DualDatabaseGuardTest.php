<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

/*
 * The application runs on MySQL and on PostgreSQL (docs/architecture/dual-database.md).
 * These are source scans for the mistakes that passed on one engine and
 * stopped the other on 2026-12-09.
 */

function dualDatabasePhpFiles(array $directories): Finder
{
    return Finder::create()->files()->name('*.php')->in(array_map('base_path', $directories))->sortByName();
}

it('declares the primary key before a foreign key to the same table', function (): void {
    // PostgreSQL adds a fluent ->primary() after the foreign keys of a create block, so a table
    // that points at itself found no key to point at. An inline key ($table->id()) or an explicit
    // $table->primary('id') straight after the column is in place when the foreign key is added.
    $offenders = [];

    foreach (dualDatabasePhpFiles(['database/migrations', 'Modules']) as $file) {
        if (! str_contains(str_replace('\\', '/', $file->getPathname()), '/migrations/') && ! str_contains(str_replace('\\', '/', $file->getPathname()), '/Migrations/')) {
            continue;
        }

        preg_match_all("/Schema::create\\(\\s*'([a-z0-9_]+)'\\s*,\\s*(?:static\\s+)?function[^{]*\\{(.*?)\\n\\s*\\}\\);/s", $file->getContents(), $blocks, PREG_SET_ORDER);

        foreach ($blocks as [, $table, $body]) {
            if (preg_match("/constrained\\(\\s*'{$table}'|->on\\(\\s*'{$table}'\\s*\\)/", $body, $reference, PREG_OFFSET_CAPTURE) !== 1) {
                continue;
            }

            $before = substr($body, 0, $reference[0][1]);
            $keyInPlace = preg_match('/\\$table->(id|bigIncrements|increments)\\(|\\$table->primary\\(/', $before) === 1;

            if (! $keyInPlace) {
                $offenders[] = $file->getFilename().' :: '.$table;
            }
        }
    }

    expect($offenders)->toBe([], 'Write $table->uuid(\'id\'); $table->primary(\'id\'); before the self-referencing foreign key.');
});

it('casts an id to text through SqlText, never with a raw VARCHAR cast', function (): void {
    // MySQL has no CAST(... AS VARCHAR) and stops with a syntax error (retention pruning did).
    $helpers = ['SqlText.php', 'SituationSql.php', 'BusinessQueries.php'];
    $offenders = [];

    foreach (dualDatabasePhpFiles(['app', 'Modules', 'database/seeders']) as $file) {
        if (in_array($file->getFilename(), $helpers, true)) {
            continue;
        }

        if (preg_match('/CAST\\([^)]*\\bAS\\s+VARCHAR/i', $file->getContents()) === 1) {
            $offenders[] = $file->getRelativePathname();
        }
    }

    expect($offenders)->toBe([], 'Use App\\Support\\Database\\SqlText::idText().');
});
