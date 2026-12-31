<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

#[Signature('shop:copy-to-tidb {--force : Replace the online data even when it has sales that are not here}')]
#[Description('Copy the shop data on this computer to TiDB Cloud, replacing what is there')]
class CopyToTidb extends Command
{
    /** Parents before children. Sign-ins, cache and queue stay behind. */
    private const TABLES = ['users', 'categories', 'products', 'customers', 'sales', 'sale_items', 'stock_movements', 'settings'];

    public function handle(): int
    {
        $here = DB::connection();
        if ($here->getName() === 'tidb') {
            $this->error('This app already runs on TiDB: there is nothing to copy.');

            return self::FAILURE;
        }

        $this->createDatabase();
        Artisan::call('migrate', ['--database' => 'tidb', '--force' => true], $this->output);
        $online = DB::connection('tidb');

        $onlyOnline = $online->table('sales')->pluck('invoice_no')->diff($here->table('sales')->pluck('invoice_no'));
        if ($onlyOnline->isNotEmpty() && ! $this->option('force')) {
            $this->error("TiDB has {$onlyOnline->count()} sale(s) that are not on this computer, from {$onlyOnline->first()}. Nothing was changed.");

            return self::FAILURE;
        }

        // All or nothing: a dropped connection leaves the online data as it was.
        $online->transaction(function () use ($here, $online) {
            foreach (array_reverse(self::TABLES) as $table) {
                $online->table($table)->delete();
            }
            foreach (self::TABLES as $table) {
                $columns = Schema::connection('tidb')->getColumnListing($table);
                $here->table($table)->orderBy($columns[0])->get($columns)->chunk(400)
                    ->each(fn ($rows) => $online->table($table)->insert($rows->map(fn ($row) => (array) $row)->values()->all()));
            }
            foreach (self::TABLES as $table) {
                if ($this->fingerprint($here, $table) !== $this->fingerprint($online, $table)) {
                    throw new \RuntimeException("{$table} is not the same after copying. Nothing was changed.");
                }
            }
        });

        $this->table(['Table', 'Rows'], array_map(fn ($t) => [$t, $online->table($t)->count()], self::TABLES));

        return self::SUCCESS;
    }

    private function createDatabase(): void
    {
        $name = config('database.connections.tidb.database');
        config(['database.connections.tidb_server' => ['database' => null] + config('database.connections.tidb')]);
        DB::connection('tidb_server')->statement("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        DB::purge('tidb_server');
    }

    /** Every value of every row; numbers and JSON are written the same way first, since each database has its own style. */
    private function fingerprint(Connection $db, string $table): string
    {
        $columns = Schema::connection('tidb')->getColumnListing($table);
        $plain = fn ($value) => match (true) {
            $value === null => null,
            is_numeric($value) && ! preg_match('/^(0\d|\+)/', (string) $value) => (string) (float) $value,
            is_string($value) && preg_match('/^[\[{]/', $value) && json_validate($value) => json_decode($value, true),
            default => (string) $value,
        };

        return md5(json_encode($db->table($table)->orderBy($columns[0])->get($columns)
            ->map(fn ($row) => array_map($plain, array_values((array) $row)))->all()));
    }
}
