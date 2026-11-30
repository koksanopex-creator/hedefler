<?php

namespace Tests\Feature;

use App\Models\PermissionM;
use App\Models\RoleM;
use App\Models\UserM;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DashboardSummaryCardPermissionsTest extends TestCase
{
    private PermissionM $summaryCardsPerm;
    private PermissionM $formTemplatesManagePerm;
    private PermissionM $usersViewPerm;
    private PermissionM $usersManagePerm;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createMinimalSqliteSchema();

        $this->summaryCardsPerm = PermissionM::create([
            'module' => 'dashboard',
            'action' => 'summary_cards',
            'slug' => 'dashboard.summary_cards',
            'name' => 'Özet Kartları',
        ]);

        $this->formTemplatesManagePerm = PermissionM::create([
            'module' => 'form_templates',
            'action' => 'manage',
            'slug' => 'form_templates.manage',
            'name' => 'Form Şablonları Yönetimi',
        ]);

        $this->usersViewPerm = PermissionM::create([
            'module' => 'users',
            'action' => 'view',
            'slug' => 'users.view',
            'name' => 'Kullanıcı Görüntüleme',
        ]);

        $this->usersManagePerm = PermissionM::create([
            'module' => 'users',
            'action' => 'manage',
            'slug' => 'users.manage',
            'name' => 'Kullanıcı Yönetimi',
        ]);
    }

    public function test_manager_without_form_templates_permission_does_not_see_form_template_card_link(): void
    {
        $role = RoleM::create([
            'name' => 'Veri Giriş Yöneticisi',
            'slug' => 'veri_giris_yoneticisi',
        ]);
        $role->permissions()->attach([
            $this->summaryCardsPerm->id,
            $this->usersViewPerm->id,
        ]);

        $user = UserM::create([
            'name' => 'Özgür BAYKAL',
            'email' => 'ozgur.baykal@koksan.com',
            'password' => bcrypt('password'),
            'role_id' => $role->id,
            'is_active' => true,
            'approval_status' => 'approved',
        ]);

        Cache::flush();

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertDontSee(route('form-templates.index'), false);
        $response->assertSee(route('users.index'), false);
    }

    public function test_user_with_summary_cards_only_does_not_see_form_template_or_users_card_links(): void
    {
        $role = RoleM::create([
            'name' => 'Veri Girişi',
            'slug' => 'veri_girisi',
        ]);
        $role->permissions()->attach([
            $this->summaryCardsPerm->id,
        ]);

        $user = UserM::create([
            'name' => 'Standart Kullanıcı',
            'email' => 'standart@koksan.com',
            'password' => bcrypt('password'),
            'role_id' => $role->id,
            'is_active' => true,
            'approval_status' => 'approved',
        ]);

        Cache::flush();

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertDontSee(route('form-templates.index'), false);
        $response->assertDontSee(route('users.index'), false);
    }

    public function test_user_with_manage_permissions_sees_both_summary_card_links(): void
    {
        $role = RoleM::create([
            'name' => 'Yönetim Tam',
            'slug' => 'yonetim_tam',
        ]);
        $role->permissions()->attach([
            $this->summaryCardsPerm->id,
            $this->formTemplatesManagePerm->id,
            $this->usersManagePerm->id,
        ]);

        $user = UserM::create([
            'name' => 'Yetkili Kullanıcı',
            'email' => 'yetkili@koksan.com',
            'password' => bcrypt('password'),
            'role_id' => $role->id,
            'is_active' => true,
            'approval_status' => 'approved',
        ]);

        Cache::flush();

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertSee(route('form-templates.index'), false);
        $response->assertSee(route('users.index'), false);
    }

    private function createMinimalSqliteSchema(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('module');
            $table->string('action');
            $table->string('slug')->unique();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('role_permission', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
            $table->timestamps();
        });

        Schema::create('user_permission', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('permission_id');
            $table->boolean('allowed')->default(true);
            $table->timestamps();
        });

        Schema::create('groups', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('group_manager', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('group_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->unsignedBigInteger('role_id')->nullable();
            $table->unsignedBigInteger('group_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('approval_status')->default('approved');
            $table->json('preferences')->nullable();
            $table->string('locale')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('form_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->text('description')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('show_row_totals')->default(false);
            $table->boolean('allow_partition_entry')->default(false);
            $table->unsignedBigInteger('partition_field_id')->nullable();
            $table->timestamps();
        });

        Schema::create('form_schedules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('form_template_id');
            $table->string('target_type');
            $table->unsignedBigInteger('target_id')->nullable();
            $table->boolean('is_locked')->default(false);
            $table->timestamp('start_at')->nullable();
            $table->timestamp('end_at')->nullable();
            $table->timestamps();
        });

        Schema::create('form_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('form_template_id');
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->unsignedBigInteger('partition_field_id')->nullable();
            $table->string('partition_value')->nullable();
            $table->string('title')->nullable();
            $table->boolean('is_consolidated')->default(false);
            $table->unsignedBigInteger('user_id');
            $table->date('entry_date');
            $table->string('status')->default('draft');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamps();
        });

        Schema::create('form_revision_requests', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('form_entry_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('status')->default('pending');
            $table->boolean('is_dismissed_by_user')->default(false);
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->string('notifiable_type');
            $table->unsignedBigInteger('notifiable_id');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('sso_applications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('email');
            $table->string('status')->default('pending');
            $table->timestamps();
        });
    }
}
