<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $permissions = [
            [
                'slug' => 'form_entries.master_merge',
                'action' => 'master_merge',
                'name' => 'Hibrit Ana Veri Formu Birleştirme, Düzenleme ve Farklı Kaydetme',
                'roles' => ['sistem_yoneticisi'],
            ],
            [
                'slug' => 'form_entries.view_folders',
                'action' => 'view_folders',
                'name' => 'Yıl Bazlı Klasörleri ve Arşivi Görüntüleme',
                'roles' => ['sistem_yoneticisi', 'yonetim', 'veri_giris_yoneticisi', 'veri_girisi'],
            ],
            [
                'slug' => 'form_entries.archive',
                'action' => 'archive',
                'name' => 'Formları Arşivleme ve Arşivden Çıkarma',
                'roles' => ['sistem_yoneticisi'],
            ],
        ];

        $rolesBySlug = DB::table('roles')->pluck('id', 'slug')->all();

        foreach ($permissions as $permDef) {
            $existing = DB::table('permissions')->where('slug', $permDef['slug'])->first();
            $permId = $existing?->id;

            if (!$existing) {
                $permId = DB::table('permissions')->insertGetId([
                    'module' => 'form_entries',
                    'action' => $permDef['action'],
                    'slug' => $permDef['slug'],
                    'name' => $permDef['name'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            foreach ($permDef['roles'] as $roleSlug) {
                $roleId = $rolesBySlug[$roleSlug] ?? null;
                if (!$roleId || !$permId) {
                    continue;
                }
                $existsPivot = DB::table('role_permission')
                    ->where('role_id', $roleId)
                    ->where('permission_id', $permId)
                    ->exists();
                if (!$existsPivot) {
                    DB::table('role_permission')->insert([
                        'role_id' => $roleId,
                        'permission_id' => $permId,
                    ]);
                }
            }
        }

        Cache::flush();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $slugs = [
            'form_entries.master_merge',
            'form_entries.view_folders',
            'form_entries.archive',
        ];

        $permIds = DB::table('permissions')->whereIn('slug', $slugs)->pluck('id')->all();
        if (!empty($permIds)) {
            DB::table('role_permission')->whereIn('permission_id', $permIds)->delete();
            DB::table('user_permission')->whereIn('permission_id', $permIds)->delete();
            DB::table('permissions')->whereIn('id', $permIds)->delete();
        }

        Cache::flush();
    }
};
