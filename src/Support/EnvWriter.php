<?php

namespace Tackle\Support;

/**
 * Writes values into an environment file without disturbing the rest of it.
 *
 * A key that is already there is replaced in place, so the file keeps its
 * order and its comments. A key that is not there is appended. Nothing else
 * is touched: an environment file belongs to the application, not to the
 * package that suggests a change to it.
 */
class EnvWriter
{
    /**
     * Set keys in an environment file.
     *
     * @param  array<string, string|int|float|bool>  $values
     * @return array<string, string> the values as they were written
     */
    public function set(string $path, array $values): array
    {
        $contents = is_file($path) ? (string) file_get_contents($path) : '';
        $lines = $contents === '' ? [] : explode("\n", str_replace("\r\n", "\n", $contents));

        $written = [];

        foreach ($values as $key => $value) {
            $value = $this->format((string) $value);
            $replaced = false;

            foreach ($lines as $index => $line) {
                if (preg_match('/^\s*'.preg_quote((string) $key, '/').'\s*=/', $line) === 1) {
                    $lines[$index] = $key.'='.$value;
                    $replaced = true;

                    break;
                }
            }

            if (! $replaced) {
                // Keep the trailing blank line at the end of the file.
                if (end($lines) === '') {
                    array_pop($lines);
                }

                $lines[] = $key.'='.$value;
                $lines[] = '';
            }

            $written[(string) $key] = $value;
        }

        $output = implode("\n", $lines);

        if ($output !== '' && ! str_ends_with($output, "\n")) {
            $output .= "\n";
        }

        file_put_contents($path, $output);

        return $written;
    }

    /**
     * Quote a value that would not survive a bare assignment.
     */
    private function format(string $value): string
    {
        if ($value === '' || preg_match('/[\s#"\']/', $value) === 1) {
            return '"'.str_replace('"', '\"', $value).'"';
        }

        return $value;
    }
}
