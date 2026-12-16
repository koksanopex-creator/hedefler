<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('form_entries', function (Blueprint $table) {
            $table->boolean('is_master_merge')->default(false)->index()->after('is_consolidated');
            $table->json('master_merge_meta')->nullable()->after('is_master_merge');
            $table->unsignedSmallInteger('target_year')->nullable()->index()->after('entry_date');
            $table->boolean('is_archived')->default(false)->index()->after('status');
            $table->timestamp('archived_at')->nullable()->after('is_archived');
            $table->unsignedBigInteger('archived_by')->nullable()->after('archived_at');

            $table->foreign('archived_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        Schema::table('form_entry_rows', function (Blueprint $table) {
            $table->unsignedBigInteger('source_entry_id')->nullable()->index()->after('row_order');
            $table->string('source_status', 32)->nullable()->after('source_entry_id');
            $table->string('source_user_name', 150)->nullable()->after('source_status');
        });

        // Mevcut tüm form_entries kayıtları için target_year alanını doldur:
        // Öncelik 1: Form içindeki type='year' alanlarındaki en sık geçen geçerli 4 haneli yıl
        // Öncelik 2: entry_date yılı
        $yearFieldIds = DB::table('form_fields')
            ->where('type', 'year')
            ->pluck('id')
            ->all();

        $yearCountsByEntry = [];
        if (!empty($yearFieldIds)) {
            $rawYearCounts = DB::table('form_entry_values as v')
                ->join('form_entry_rows as r', 'r.id', '=', 'v.form_entry_row_id')
                ->whereIn('v.form_field_id', $yearFieldIds)
                ->whereNotNull('v.value')
                ->where('v.value', '!=', '')
                ->select('r.form_entry_id', 'v.value', DB::raw('COUNT(*) as cnt'))
                ->groupBy('r.form_entry_id', 'v.value')
                ->orderByDesc('cnt')
                ->get();

            foreach ($rawYearCounts as $row) {
                $eid = (int) $row->form_entry_id;
                if (isset($yearCountsByEntry[$eid])) {
                    continue;
                }
                $valTrim = trim((string) $row->value);
                if (preg_match('/^(\d{4})$/', $valTrim, $m)) {
                    $y = (int) $m[1];
                    if ($y >= 1900 && $y <= 2200) {
                        $yearCountsByEntry[$eid] = $y;
                    }
                }
            }
        }

        $entries = DB::table('form_entries')->get(['id', 'entry_date']);
        foreach ($entries as $entry) {
            $eid = (int) $entry->id;
            $resolvedYear = $yearCountsByEntry[$eid] ?? null;
            if ($resolvedYear === null) {
                $resolvedYear = !empty($entry->entry_date)
                    ? (int) date('Y', strtotime((string) $entry->entry_date))
                    : (int) date('Y');
            }
            DB::table('form_entries')
                ->where('id', $eid)
                ->update(['target_year' => $resolvedYear]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('form_entry_rows', function (Blueprint $table) {
            $table->dropIndex(['source_entry_id']);
            $table->dropColumn(['source_entry_id', 'source_status', 'source_user_name']);
        });

        Schema::table('form_entries', function (Blueprint $table) {
            $table->dropForeign(['archived_by']);
            $table->dropIndex(['is_master_merge']);
            $table->dropIndex(['target_year']);
            $table->dropIndex(['is_archived']);
            $table->dropColumn([
                'is_master_merge',
                'master_merge_meta',
                'target_year',
                'is_archived',
                'archived_at',
                'archived_by',
            ]);
        });
    }
};
