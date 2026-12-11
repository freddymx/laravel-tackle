<?php

namespace Tackle\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Tools\Request;
use Tackle\Support\SqlGuard;

class QueryDatabase extends AbstractTool
{
    private const MAX_ROWS = 100;

    public function description(): string
    {
        return 'Run a read-only SQL SELECT query against the default database connection and return results as JSON. Only SELECT statements are permitted. Results capped at '.self::MAX_ROWS.' rows.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()
                ->description('A SQL SELECT query to execute.')
                ->required(),
        ];
    }

    public function handle(Request $request): string
    {
        $sql = trim($this->arg($request, 'query', ''));

        if ($sql === '') {
            return 'A non-empty query is required.';
        }

        // A SELECT can still write (INTO OUTFILE) and can still be a second
        // statement wearing a SELECT as a hat. The checks run against the
        // statement's skeleton, so a keyword inside a string cannot pass for
        // structure.
        if ($refusal = SqlGuard::readOnlyRefusal($sql)) {
            return $refusal;
        }

        // Enforce the row cap. Wrapping the query — rather than appending a
        // LIMIT — keeps the cap in force even when the query already carries
        // one of its own.
        if (! preg_match('/\bLIMIT\b/i', SqlGuard::skeleton($sql))) {
            $sql = 'SELECT * FROM ('.$sql.') AS tackle_capped LIMIT '.self::MAX_ROWS;
        }

        try {
            $rows = DB::select($sql);
        } catch (\Throwable $e) {
            return 'Query error: '.$e->getMessage();
        }

        if (empty($rows)) {
            return 'Query returned no rows.';
        }

        $rows = array_slice($rows, 0, self::MAX_ROWS);

        $output = json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        if (count($rows) >= self::MAX_ROWS) {
            $output .= "\n\n[Results capped at ".self::MAX_ROWS.' rows.]';
        }

        return $output;
    }
}
