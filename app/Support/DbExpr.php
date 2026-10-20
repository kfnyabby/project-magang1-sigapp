<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class DbExpr
{
    /**
     * Return SQL expression string to format date/timestamp column into 'YYYY-MM'.
     *
     * pgsql         -> to_char(kolom, 'YYYY-MM')
     * mysql/mariadb -> DATE_FORMAT(kolom, '%Y-%m')
     * sqlite        -> strftime('%Y-%m', kolom)
     */
    public static function yearMonth(string $kolom, ?string $driver = null): string
    {
        $driver = $driver ?? DB::connection()->getDriverName();

        return match ($driver) {
            'pgsql' => "to_char({$kolom}, 'YYYY-MM')",
            'mysql', 'mariadb' => "DATE_FORMAT({$kolom}, '%Y-%m')",
            'sqlite' => "strftime('%Y-%m', {$kolom})",
            default => "strftime('%Y-%m', {$kolom})",
        };
    }
}
