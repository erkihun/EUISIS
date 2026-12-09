<?php

declare(strict_types=1);

use App\Models\Organization;
use App\Support\Database\BatchedDropPostgresBuilder;
use App\Support\Database\BatchedDropPostgresConnection;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Route;

/*
 * Behaviour that must be the same on MySQL and PostgreSQL
 * (docs/architecture/dual-database.md). CI runs this file on both.
 */

it('gives PostgreSQL a schema builder that drops tables in batches', function (): void {
    // One "drop table a, b, c, ..." for 600+ tables needs more locks than a default
    // PostgreSQL server holds, so migrate:fresh stopped before the first test.
    $resolver = Connection::getResolver('pgsql');
    expect($resolver)->not->toBeNull();

    $connection = $resolver(static fn () => null, 'database', '', ['driver' => 'pgsql']);

    expect($connection)->toBeInstanceOf(BatchedDropPostgresConnection::class)
        ->and($connection->getSchemaBuilder())->toBeInstanceOf(BatchedDropPostgresBuilder::class);
});

it('answers a malformed id in the address with not found, not a server error', function (): void {
    // PostgreSQL refuses to compare a uuid column with text that is not a uuid; MySQL finds no row.
    Route::middleware('web')->get('/__dual-database/lookup/{id}', fn (string $id) => Organization::query()->whereKey($id)->firstOrFail()->getKey());
    Route::middleware('web')->get('/__dual-database/filter', fn () => ['found' => Organization::query()->where('id', (string) request('organization_id'))->exists()]);

    $this->get('/__dual-database/lookup/not-a-uuid')->assertNotFound();
    expect($this->get('/__dual-database/filter?organization_id=')->getStatusCode())->toBeIn([200, 404]);
});
