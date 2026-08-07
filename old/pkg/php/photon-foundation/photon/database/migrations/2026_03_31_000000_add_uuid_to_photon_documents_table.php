<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('photon_documents')) {
            return;
        }

        if (! Schema::hasColumn('photon_documents', 'uuid')) {
            Schema::table('photon_documents', function (Blueprint $table): void {
                $table->uuid('uuid')->nullable()->unique();
            });
        }

        DB::table('photon_documents')
            ->whereNull('uuid')
            ->orderBy('id')
            ->get(['id'])
            ->each(function (object $record): void {
                DB::table('photon_documents')
                    ->where('id', $record->id)
                    ->update([
                        'uuid' => (string) Str::uuid(),
                    ]);
            });
    }

    public function down(): void
    {
        if (! Schema::hasTable('photon_documents')) {
            return;
        }

        if (Schema::hasColumn('photon_documents', 'uuid')) {
            if ($this->hasIndex('photon_documents', 'photon_documents_uuid_unique')) {
                Schema::table('photon_documents', function (Blueprint $table): void {
                    $table->dropUnique('photon_documents_uuid_unique');
                });
            }

            Schema::table('photon_documents', function (Blueprint $table): void {
                $table->dropColumn('uuid');
            });
        }
    }

    protected function hasIndex(string $table, string $indexName): bool
    {
        $driver = DB::connection()->getDriverName();

        return match ($driver) {
            'sqlite' => collect(DB::select(sprintf('PRAGMA index_list("%s")', $table)))
                ->contains(static fn (object $index): bool => ($index->name ?? null) === $indexName),
            'mysql' => collect(DB::select(
                'SHOW INDEX FROM `' . str_replace('`', '``', $table) . '` WHERE Key_name = ?',
                [$indexName],
            ))->isNotEmpty(),
            'pgsql' => collect(DB::select(
                'SELECT indexname FROM pg_indexes WHERE schemaname = current_schema() AND tablename = ? AND indexname = ?',
                [$table, $indexName],
            ))->isNotEmpty(),
            default => false,
        };
    }
};
