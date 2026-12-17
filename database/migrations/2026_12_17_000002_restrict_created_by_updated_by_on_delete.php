<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->changeOnDelete('restrict');
    }

    public function down(): void
    {
        $this->changeOnDelete('set null');
    }

    private function changeOnDelete(string $action): void
    {
        foreach (['cobros_pacifico', 'envio_logs'] as $table) {
            if (DB::getDriverName() === 'sqlite') {
                $this->rebuildTable($table, $action);
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropForeign(['created_by']);
                $blueprint->dropForeign(['updated_by']);
            });

            Schema::table($table, function (Blueprint $blueprint) use ($action) {
                foreach (['created_by', 'updated_by'] as $column) {
                    $foreign = $blueprint->foreign($column)->references('id')->on('users');
                    if ($action === 'restrict') {
                        $foreign->restrictOnDelete();
                    } else {
                        $foreign->nullOnDelete();
                    }
                }
            });
        }
    }

    private function rebuildTable(string $table, string $action): void
    {
        $row = DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?", [$table]);
        $createSql = $row->sql;
        $newTable = $table . '_new_rb';
        $newSql = str_replace('CREATE TABLE "' . $table . '"', 'CREATE TABLE "' . $newTable . '"', $createSql);
        $newSql = str_ireplace('on delete set null', 'on delete ' . $action, $newSql);
        $newSql = str_ireplace('on delete restrict', $action === 'restrict' ? 'on delete restrict' : 'on delete set null', $newSql);

        $indexes = DB::select("SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = ? AND sql IS NOT NULL", [$table]);

        DB::statement('PRAGMA foreign_keys = OFF');
        DB::statement($newSql);
        DB::statement("INSERT INTO \"{$newTable}\" SELECT * FROM \"{$table}\"");
        DB::statement("DROP TABLE \"{$table}\"");
        DB::statement("ALTER TABLE \"{$newTable}\" RENAME TO \"{$table}\"");
        foreach ($indexes as $index) {
            DB::statement($index->sql);
        }
        DB::statement('PRAGMA foreign_keys = ON');
    }
};
