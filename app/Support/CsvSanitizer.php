<?php

namespace App\Support;

/**
 * CSV formula-injection defence (2026-12-05).
 *
 * A spreadsheet app (Excel, LibreOffice, Google Sheets) executes a
 * cell that starts with `=`, `+`, `-` or `@` (or a tab / carriage
 * return) as a FORMULA - so a value an attacker controls (an
 * employee name, a department name, an audit-log change string)
 * can run commands when an admin merely opens an exported CSV
 * (OWASP "CSV Injection"). Prefixing such a cell with a single
 * quote forces the spreadsheet to treat it as plain text.
 *
 * Apply to EVERY fputcsv row in the app (audit-trail export,
 * payroll export and employee export - the three CSV exports;
 * verified by grep for fputcsv / text/csv). Numbers pass through untouched (only
 * strings are checked), and values that do not start with a
 * dangerous character are returned byte-identical.
 */
class CsvSanitizer
{
    /** First characters (after leading whitespace) that make a cell a formula. */
    private const DANGEROUS_FIRST_CHARS = ['=', '+', '-', '@', "\t", "\r"];

    /**
     * Sanitize one cell value. Non-strings and safe strings are
     * returned unchanged.
     */
    public static function sanitize(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }
        // Leading whitespace does not save a cell: "=2+5" hidden
        // behind spaces still executes in some spreadsheet apps,
        // so the check runs on the left-trimmed value while the
        // quote is prefixed to the ORIGINAL value.
        $trimmed = ltrim($value, " \t\r\n");
        if ($trimmed === '') {
            return $value;
        }
        if (in_array($trimmed[0], self::DANGEROUS_FIRST_CHARS, true)) {
            return "'".$value;
        }

        return $value;
    }

    /** Sanitize a whole fputcsv row (header rows are static literals and need no call). */
    public static function sanitizeRow(array $row): array
    {
        return array_map([self::class, 'sanitize'], $row);
    }
}
