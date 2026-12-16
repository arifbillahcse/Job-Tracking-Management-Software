<?php

declare(strict_types=1);

namespace App\Database;

/**
 * DEVELOPMENT / TEST ONLY. Production runs on MySQL/MariaDB. This rewrites the
 * handful of MySQL-specific tokens used in our migrations so the same files can
 * be applied to SQLite for automated tests where no MySQL server is available.
 */
final class SqliteCompat
{
    public static function translate(string $sql): string
    {
        // `id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY` -> SQLite rowid alias
        $sql = preg_replace(
            '/\b(?:TINYINT|SMALLINT|MEDIUMINT|BIGINT|INT)(?:\(\d+\))?(?:\s+UNSIGNED)?\s+NOT\s+NULL\s+AUTO_INCREMENT\s+PRIMARY\s+KEY/i',
            'INTEGER PRIMARY KEY AUTOINCREMENT',
            $sql
        ) ?? $sql;

        // Trailing table options: ENGINE=InnoDB DEFAULT CHARSET=... COLLATE=...
        $sql = preg_replace('/\)\s*ENGINE\s*=[^;]*;/i', ');', $sql) ?? $sql;

        // `DROP INDEX i ON t` (MySQL) is `DROP INDEX IF EXISTS i` in SQLite.
        $sql = preg_replace('/DROP\s+INDEX\s+(\w+)\s+ON\s+\w+\s*;/i', 'DROP INDEX IF EXISTS $1;', $sql) ?? $sql;

        // v1.77.0: `ALTER TABLE t MODIFY col DATE NULL` lets a NOT NULL date column be empty. SQLite cannot change a column, so the
        // column is rebuilt: a new nullable column takes the values, the old one is dropped and the new one takes its name
        // (indexes on it must be dropped first and made again by the migration, as 045 does).
        $sql = preg_replace_callback('/ALTER\s+TABLE\s+(\w+)\s+MODIFY\s+(\w+)\s+DATE\s+NULL\s*;/i', static function (array $m): string {
            [$t, $c] = [$m[1], $m[2]];
            return "ALTER TABLE {$t} ADD COLUMN {$c}__new DATE NULL;\nUPDATE {$t} SET {$c}__new = {$c};\nALTER TABLE {$t} DROP COLUMN {$c};\nALTER TABLE {$t} RENAME COLUMN {$c}__new TO {$c};";
        }, $sql) ?? $sql;

        // `ALTER TABLE t MODIFY col DECIMAL(10,4)` only widens a column; SQLite stores any number as it is, so there is nothing to do.
        $sql = preg_replace('/ALTER\s+TABLE\s+\w+\s+MODIFY\s+[^;]*;/i', 'SELECT 1;', $sql) ?? $sql;

        return $sql;
    }
}
