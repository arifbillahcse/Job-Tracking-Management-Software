<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Relationships, step 4: Customer (v1.40.0). There is no customer list (the old app had none either): a customer is the name and phone on a
 * job or an invoice line. This puts together everything one customer has: matched by phone (digits only, so "(555) 010-0100" and
 * "555-010-0100" are the same) when a phone is given, otherwise by name (letter case and extra spaces ignored). Read-only.
 */
final class CustomerService
{
    public const MAX_ROWS = 200;
    private const MIN_PHONE_DIGITS = 7;

    /** Digits only. */
    public static function digits(?string $phone): string
    {
        return (string) preg_replace('/\D+/', '', (string) $phone);
    }

    /** One space between words, trimmed, lower case. */
    public static function nameKey(?string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $name)));
    }

    /**
     * How a customer is looked up: by phone when it has enough digits, else by name; null when there is nothing to look for.
     *
     * @return array{by:string,value:string}|null
     */
    public static function key(string $name, string $phone): ?array
    {
        $d = self::digits($phone);
        if (strlen($d) >= self::MIN_PHONE_DIGITS) {
            return ['by' => 'phone', 'value' => $d];
        }
        $n = self::nameKey($name);
        return $n === '' ? null : ['by' => 'name', 'value' => $n];
    }

    /** The URL of a customer's page, or '' when there is nothing to look for. */
    public static function url(?string $name, ?string $phone): string
    {
        $key = self::key((string) $name, (string) $phone);
        if ($key === null) {
            return '';
        }
        return list_url('/customers', $key['by'] === 'phone' ? ['phone' => (string) $phone, 'name' => trim((string) $name)] : ['name' => trim((string) $name)]);
    }

    /** SQL that turns a phone column into digits only (same on MariaDB and SQLite). */
    private static function digitsSql(string $column): string
    {
        $sql = "COALESCE({$column}, '')";
        foreach ([' ', '-', '(', ')', '.', '+', '/'] as $ch) {
            $sql = "REPLACE({$sql}, '{$ch}', '')";
        }
        return $sql;
    }

    /** @return array<int,array<string,mixed>> the customer's (not deleted) jobs, newest first */
    public static function jobs(array $key): array
    {
        $select = 'SELECT j.id, j.job_number, j.status, j.customer_first_name, j.customer_last_name, j.customer_phone, j.from_location, j.to_location, j.loaded_date, j.delivery_date, j.broker, j.carrier_name FROM jobs j WHERE j.deleted_at IS NULL AND ';
        if ($key['by'] === 'phone') {
            return Database::fetchAll($select . self::digitsSql('j.customer_phone') . ' = ? ORDER BY j.id DESC LIMIT ' . self::MAX_ROWS, [$key['value']]);
        }
        // By name: the last name ends with the name's last word ("ann de la cruz" -> last name like "%cruz"); the full name is checked here.
        $words = explode(' ', $key['value']);
        $last = strtr((string) end($words), ['!' => '!!', '%' => '!%', '_' => '!_']);
        $rows = Database::fetchAll(
            $select . "LOWER(j.customer_last_name) LIKE ? ESCAPE '!' ORDER BY j.id DESC LIMIT " . (self::MAX_ROWS * 5),
            ['%' . $last]
        );
        $rows = array_values(array_filter($rows, fn (array $r): bool => self::nameKey($r['customer_first_name'] . ' ' . $r['customer_last_name']) === $key['value']));
        return array_slice($rows, 0, self::MAX_ROWS);
    }

    /** @return array<int,array<string,mixed>> the invoices with a line for this customer, newest first (cancelled ones included, marked by voided_at) */
    public static function invoices(array $key): array
    {
        $where = $key['by'] === 'phone' ? self::digitsSql('il.phone') . ' = ?' : 'LOWER(TRIM(il.customer)) = ?';
        return Database::fetchAll(
            "SELECT DISTINCT iv.id, iv.type, iv.seq, iv.invoice_date, iv.broker, iv.driver, iv.carrier, iv.total, iv.paid_on, iv.voided_at
             FROM invoices iv JOIN invoice_lines il ON il.invoice_id = iv.id WHERE {$where} ORDER BY iv.id DESC LIMIT " . self::MAX_ROWS,
            [$key['value']]
        );
    }
}
