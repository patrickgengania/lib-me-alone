<?php

namespace App\Services;

class Csv
{
    public static function writeRow(mixed $stream, array $row): void
    {
        $safe = array_map(function ($value) {
            $value = (string) $value;

            return preg_match('/^(?:\s*[=+@-]|[\t\r\n])/', $value) ? "'".$value : $value;
        }, $row);
        fputcsv($stream, $safe, escape: '');
    }
}
