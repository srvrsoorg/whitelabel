<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Countries, states and cities from database/world.sql, which drops and makes its own tables. */
class CountryTableSeeder extends Seeder
{
    public function run(): void
    {
        $this->import();
        $this->command?->info('Countries imported successfully!');
    }

    /** One statement at a time, each ending with `;` at the end of a line. */
    public function import(): void
    {
        $file = fopen(database_path('world.sql'), 'rb');
        if ($file === false) {
            throw new RuntimeException('database/world.sql is missing.');
        }

        try {
            $statement = '';
            while (($line = fgets($file)) !== false) {
                $statement .= $line;
                if (str_ends_with(rtrim($line), ';')) {
                    DB::unprepared($statement);
                    $statement = '';
                }
            }
        } finally {
            fclose($file);
        }
    }
}
