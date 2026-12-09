<?php

declare(strict_types=1);

namespace App\Support\Database;

use Illuminate\Database\PostgresConnection;

/** The PostgreSQL connection with a schema builder that drops tables in batches. */
final class BatchedDropPostgresConnection extends PostgresConnection
{
    public function getSchemaBuilder(): BatchedDropPostgresBuilder
    {
        if ($this->schemaGrammar === null) {
            $this->useDefaultSchemaGrammar();
        }

        return new BatchedDropPostgresBuilder($this);
    }
}
