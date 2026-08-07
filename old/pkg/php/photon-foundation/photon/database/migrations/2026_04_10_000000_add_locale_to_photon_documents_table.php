<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('photon_documents')) {
            return;
        }

        $defaultLocale = $this->defaultLocale();

        if (! Schema::hasColumn('photon_documents', 'locale')) {
            Schema::table('photon_documents', function (Blueprint $table) use ($defaultLocale): void {
                $table->string('locale')->default($defaultLocale)->after('document_key');
            });
        }

        DB::table('photon_documents')
            ->whereNull('locale')
            ->update([
                'locale' => $defaultLocale,
            ]);

        if ($this->hasIndex('photon_documents', 'photon_documents_document_key_unique')) {
            Schema::table('photon_documents', function (Blueprint $table): void {
                $table->dropUnique('photon_documents_document_key_unique');
            });
        }

        Schema::table('photon_documents', function (Blueprint $table): void {
            $table->unique(
                ['document_key', 'locale'],
                'photon_documents_document_key_locale_unique',
            );
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('photon_documents') || ! Schema::hasColumn('photon_documents', 'locale')) {
            return;
        }

        $defaultLocale = $this->defaultLocale();

        DB::table('photon_documents')
            ->where('locale', '!=', $defaultLocale)
            ->delete();

        if ($this->hasIndex('photon_documents', 'photon_documents_document_key_locale_unique')) {
            Schema::table('photon_documents', function (Blueprint $table): void {
                $table->dropUnique('photon_documents_document_key_locale_unique');
            });
        }

        Schema::table('photon_documents', function (Blueprint $table): void {
            $table->dropColumn('locale');
            $table->unique('document_key', 'photon_documents_document_key_unique');
        });
    }

    protected function defaultLocale(): string
    {
        $locale = (string) config('app.fallback_locale', config('app.locale', 'en'));

        return trim(strtolower($locale)) !== '' ? trim(strtolower($locale)) : 'en';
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
