<?php

namespace Tackle\Support;

/**
 * Checks SQL statements for the things a regex over the raw text gets wrong.
 *
 * A keyword check on the raw statement is fooled by the keyword appearing
 * inside a string literal or a comment:
 *
 *     UPDATE users SET name = 'WHERE'   -- no WHERE clause, but \bWHERE\b matches
 *
 * And a statement that starts with SELECT can still write:
 *
 *     SELECT * FROM users INTO OUTFILE '/tmp/users.csv'
 *
 * So the statements are reduced to a skeleton first — the same characters,
 * with string literals and comments blanked out — and the checks run against
 * that. What is left is the statement's own structure, which is what the
 * rules are about.
 */
final class SqlGuard
{
    /**
     * The statement with its string literals and comments blanked out.
     *
     * Blanked, not removed: the positions still line up, so nothing shifts.
     */
    public static function skeleton(string $sql): string
    {
        $out = '';
        $length = strlen($sql);
        $i = 0;

        // MySQL backtick-quoted identifiers.
        $backtick = chr(96);

        while ($i < $length) {
            $char = $sql[$i];

            // -- line comment
            if ($char === '-' && ($sql[$i + 1] ?? '') === '-') {
                while ($i < $length && $sql[$i] !== "\n") {
                    $i++;
                }

                continue;
            }

            // /* block comment */
            if ($char === '/' && ($sql[$i + 1] ?? '') === '*') {
                $end = strpos($sql, '*/', $i + 2);
                $i = $end === false ? $length : $end + 2;

                continue;
            }

            // '...' "..." and backtick-quoted identifiers
            if ($char === "'" || $char === '"' || $char === $backtick) {
                $quote = $char;
                $i++;

                while ($i < $length) {
                    if ($sql[$i] === '\\' && $quote !== $backtick) {
                        $i += 2;

                        continue;
                    }

                    // A doubled quote is an escaped quote, not the end.
                    if ($sql[$i] === $quote) {
                        if (($sql[$i + 1] ?? '') === $quote) {
                            $i += 2;

                            continue;
                        }

                        $i++;

                        break;
                    }

                    $i++;
                }

                $out .= "''";

                continue;
            }

            $out .= $char;
            $i++;
        }

        return $out;
    }

    /**
     * Whether the statement really carries a WHERE clause.
     */
    public static function hasWhere(string $sql): bool
    {
        return (bool) preg_match('/\bWHERE\b/i', self::skeleton($sql));
    }

    /**
     * Whether the statement is a single read-only SELECT.
     *
     * Refuses a second statement, and the constructs a SELECT can use to
     * write: INTO OUTFILE, INTO DUMPFILE, LOAD_FILE, a table assignment.
     */
    public static function isSingleReadOnlyStatement(string $sql): bool
    {
        return self::readOnlyRefusal($sql) === null;
    }

    /**
     * Why a statement is not a single read-only SELECT, or null when it is.
     */
    public static function readOnlyRefusal(string $sql): ?string
    {
        $statement = rtrim(trim($sql), "; \t\n\r");
        $skeleton = self::skeleton($statement);

        if ($skeleton === '') {
            return 'A non-empty query is required.';
        }

        if (! preg_match('/^SELECT\b/i', $skeleton)) {
            return 'Only SELECT queries are permitted.';
        }

        if (str_contains($skeleton, ';')) {
            return 'Only one statement at a time. A read-only query does not need a second statement.';
        }

        foreach ([
            'INTO OUTFILE' => 'writes a result to a file',
            'INTO DUMPFILE' => 'writes a result to a file',
            'INTO @' => 'assigns to a variable',
            'LOAD_FILE' => 'reads a file from the server',
            'FOR UPDATE' => 'takes a row lock',
            'LOCK IN SHARE MODE' => 'takes a row lock',
        ] as $construct => $why) {
            if (stripos($skeleton, $construct) !== false) {
                return "Refused: the query {$why}, which a read-only query has no business doing.";
            }
        }

        return null;
    }
}
