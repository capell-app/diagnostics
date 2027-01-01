<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Support;

use Closure;
use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Answers "is this table there" from one list of the tables while the health checks run. The checks of all packages together
 * ask it hundreds of times, a query each. Everything else, and any table that is not on the list, still goes to the database.
 */
final readonly class KnownTablesSchema
{
    /** @param array<string, true> $tables */
    private function __construct(private Builder $schema, private array $tables) {}

    /** @param array<array-key, mixed> $arguments */
    public function __call(string $method, array $arguments): mixed
    {
        return $this->schema->{$method}(...$arguments);
    }

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $work
     * @return TResult
     */
    public static function during(Closure $work): mixed
    {
        // Something already stands in for the schema: an outer run of this, or a test's own.
        if (app()->isShared('db.schema')) {
            return $work();
        }

        try {
            $schema = Schema::getFacadeRoot();

            if (! $schema instanceof Builder) {
                return $work();
            }

            $tables = $schema->getTableListing($schema->getCurrentSchemaListing(), schemaQualified: false);
        } catch (Throwable) {
            return $work();
        }

        Schema::swap(new self($schema, array_fill_keys($tables, true)));

        try {
            return $work();
        } finally {
            app()->forgetInstance('db.schema');
            Schema::clearResolvedInstance('db.schema');
        }
    }

    public function hasTable(string $table): bool
    {
        return isset($this->tables[$this->schema->getConnection()->getTablePrefix() . $table]) || $this->schema->hasTable($table);
    }
}
