<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\CategoryService;
use App\Services\CustomerService;
use App\Services\ProductService;
use App\Services\SystemNotificationService;
use App\Repositories\Interfaces\UserRepositoryInterface;
use App\Services\AuthService;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UserRoleManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->string('department')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->foreignId('role_id')->nullable();
            $table->string('phone')->nullable();
            $table->string('avatar')->nullable();
            $table->string('status')->default('active');
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->string('notifiable_type');
            $table->unsignedBigInteger('notifiable_id');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['notifiable_type', 'notifiable_id']);
        });

        Schema::create('internal_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sender_id')->nullable();
            $table->string('subject', 150);
            $table->text('body');
            $table->boolean('is_broadcast')->default(false);
            $table->timestamps();
        });

        Schema::create('internal_message_recipients', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('internal_message_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->unique(['internal_message_id', 'user_id']);
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('module');
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('role_permission', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
            $table->primary(['role_id', 'permission_id']);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('stock_qty')->default(0);
            $table->unsignedInteger('min_stock_level')->default(0);
            $table->timestamps();
        });
    }

    public function test_admin_can_filter_users_and_receives_summary_stats(): void
    {
        $adminRole = Role::create(['name' => 'Admin', 'slug' => 'admin']);
        $staffRole = Role::create(['name' => 'Staff', 'slug' => 'staff']);
        $admin = User::create([
            'name' => 'Admin User',
            'email' => 'admin@example.test',
            'password' => 'password',
            'role_id' => $adminRole->id,
        ]);
        User::create([
            'name' => 'Inactive User',
            'email' => 'inactive@example.test',
            'password' => 'password',
            'role_id' => $staffRole->id,
            'status' => 'inactive',
        ]);

        $this->actingAs($admin)
            ->getJson('/api/users?status=inactive&per_page=1')
            ->assertOk()
            ->assertJsonPath('data.current_page', 1)
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.email', 'inactive@example.test')
            ->assertJsonPath('stats.total_users', 2)
            ->assertJsonPath('stats.active_users', 1)
            ->assertJsonPath('stats.inactive_users', 1)
            ->assertJsonPath('stats.total_roles', 2);
    }

    public function test_admin_can_sync_role_permissions_and_cannot_delete_own_user(): void
    {
        $adminRole = Role::create(['name' => 'Admin', 'slug' => 'admin']);
        $admin = User::create([
            'name' => 'Admin User',
            'email' => 'admin@example.test',
            'password' => 'password',
            'role_id' => $adminRole->id,
        ]);
        $permission = Permission::create([
            'name' => 'View products',
            'slug' => 'products.view',
            'module' => 'Products',
        ]);

        $this->actingAs($admin)
            ->putJson("/api/roles/{$adminRole->id}/permissions", ['permission_ids' => [$permission->id]])
            ->assertOk()
            ->assertJsonPath('data.permissions.0.slug', 'products.view');

        $this->deleteJson("/api/users/{$admin->id}")
            ->assertStatus(422)
            ->assertJsonPath('message', 'You cannot delete your own account.');
    }

    public function test_profile_includes_role_and_permission_slugs(): void
    {
        $role = Role::create(['name' => 'Cashier', 'slug' => 'cashier']);
        $permission = Permission::create([
            'name' => 'View dashboard',
            'slug' => 'dashboard.view',
            'module' => 'Dashboard',
        ]);
        $role->permissions()->attach($permission);
        $user = User::create([
            'name' => 'Cashier User',
            'email' => 'cashier@example.test',
            'password' => 'password',
            'role_id' => $role->id,
        ]);

        $this->actingAs($user)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('role.name', 'Cashier')
            ->assertJsonPath('permissions.0', 'dashboard.view');
    }

    public function test_role_and_user_endpoints_require_the_matching_permissions(): void
    {
        $role = Role::create(['name' => 'Supervisor', 'slug' => 'supervisor']);
        $viewUsers = Permission::create([
            'name' => 'View users',
            'slug' => 'users.view',
            'module' => 'Users',
        ]);
        $viewRoles = Permission::create([
            'name' => 'View roles',
            'slug' => 'roles.view',
            'module' => 'Roles',
        ]);
        $role->permissions()->attach([$viewUsers->id, $viewRoles->id]);
        $user = User::create([
            'name' => 'Supervisor User',
            'email' => 'supervisor@example.test',
            'password' => 'password',
            'role_id' => $role->id,
        ]);

        $this->actingAs($user)
            ->getJson('/api/users')
            ->assertOk();
        $this->getJson('/api/roles')
            ->assertOk();
        $this->postJson('/api/users', [])
            ->assertForbidden();
        $this->putJson("/api/roles/{$role->id}/permissions", ['permission_ids' => []])
            ->assertForbidden();
    }

    public function test_super_admin_can_access_admin_protected_user_endpoints(): void
    {
        $role = Role::create(['name' => 'Super Admin', 'slug' => 'super-admin']);
        $user = User::create([
            'name' => 'Super Admin User',
            'email' => 'super-admin@example.test',
            'password' => 'password',
            'role_id' => $role->id,
        ]);

        $this->actingAs($user)
            ->getJson('/api/users')
            ->assertOk();
    }

    public function test_cashier_with_customer_view_permission_can_read_but_not_create_customers(): void
    {
        $role = Role::create(['name' => 'Cashier', 'slug' => 'cashier']);
        $viewCustomers = Permission::create([
            'name' => 'View Customers',
            'slug' => 'customers.view',
            'module' => 'Customers',
        ]);
        $role->permissions()->attach($viewCustomers);
        $user = User::create([
            'name' => 'Cashier User',
            'email' => 'customer-cashier@example.test',
            'password' => 'password',
            'role_id' => $role->id,
        ]);

        $this->mock(CustomerService::class, function ($mock) {
            $mock->shouldReceive('all')->once()->with(10, [])->andReturn([]);
            $mock->shouldReceive('stats')->once()->andReturn([]);
        });

        $this->actingAs($user)
            ->getJson('/api/customer')
            ->assertOk();
        $this->getJson('/api/customer/stats')->assertOk();
        $this->postJson('/api/customer', [])->assertForbidden();
    }

    public function test_staff_with_sales_permission_can_read_pos_catalogs_but_not_manage_them(): void
    {
        $role = Role::create(['name' => 'Staff', 'slug' => 'staff']);
        $salesPermission = Permission::create([
            'name' => 'Create Sales',
            'slug' => 'sales.create',
            'module' => 'Sales',
        ]);
        $role->permissions()->attach($salesPermission);
        $user = User::create([
            'name' => 'Staff User',
            'email' => 'pos-staff@example.test',
            'password' => 'password',
            'role_id' => $role->id,
        ]);

        $this->mock(ProductService::class, function ($mock) {
            $mock->shouldReceive('getAllProduct')->once()->with(10, [])->andReturn([]);
        });
        $this->mock(CategoryService::class, function ($mock) {
            $mock->shouldReceive('getCategory')->once()->with(10, [])->andReturn([]);
        });

        $this->actingAs($user)->getJson('/api/product')->assertOk();
        $this->getJson('/api/category')->assertOk();
        $this->postJson('/api/product', [])->assertForbidden();
        $this->postJson('/api/category', [])->assertForbidden();
    }

    public function test_public_registration_endpoint_is_disabled(): void
    {
        $this->postJson('/api/register', [
            'name' => 'New User',
            'email' => 'new-user@example.test',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertForbidden()
            ->assertJsonPath('message', 'Public registration is disabled.');
    }

    public function test_google_login_does_not_create_an_unregistered_user(): void
    {
        $googleUser = new class {
            public function getEmail(): string { return 'new-google-user@example.test'; }
            public function getName(): string { return 'New Google User'; }
            public function getId(): string { return 'google-user-id'; }
        };
        $repository = \Mockery::mock(UserRepositoryInterface::class);
        $repository->shouldReceive('updateOrCreateGoogleUser')->once()->andReturn(null);

        $result = (new AuthService($repository))->handleGoogleLogin($googleUser);

        $this->assertSame('error', $result['status']);
        $this->assertStringContainsString('Contact your administrator', $result['message']);
    }

    public function test_user_can_update_profile_email_password_and_avatar_with_current_password(): void
    {
        Storage::fake('public');
        $role = Role::create(['name' => 'Staff', 'slug' => 'staff']);
        $user = User::create([
            'name' => 'Profile User',
            'email' => 'profile@example.test',
            'password' => 'current-password',
            'role_id' => $role->id,
        ]);

        $response = $this->actingAs($user)->patch('/api/user/profile', [
            'email' => 'updated@example.test',
            'current_password' => 'current-password',
            'new_password' => 'new-password-123',
            'new_password_confirmation' => 'new-password-123',
            'avatar' => UploadedFile::fake()->image('profile.png'),
        ], ['Accept' => 'application/json']);

        $response->assertOk()
            ->assertJsonPath('email', 'updated@example.test');

        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => 'updated@example.test']);
        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));
        $this->assertStringContainsString('/storage/users/avatars/', $response->json('avatar_url'));
        Storage::disk('public')->assertExists($response->json('avatar'));
    }

    public function test_profile_email_or_password_change_requires_the_correct_current_password(): void
    {
        $user = User::create([
            'name' => 'Profile User',
            'email' => 'profile-locked@example.test',
            'password' => 'current-password',
        ]);

        $this->actingAs($user)
            ->patchJson('/api/user/profile', [
                'email' => 'should-not-change@example.test',
                'current_password' => 'wrong-password',
            ])
            ->assertUnprocessable();

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => 'profile-locked@example.test',
        ]);
    }

    public function test_forgot_password_sends_reset_link_without_disclosing_unknown_emails(): void
    {
        Notification::fake();
        $user = User::create([
            'name' => 'Reset User',
            'email' => 'reset@example.test',
            'password' => 'old-password',
        ]);

        $this->postJson('/api/forgot-password', ['email' => $user->email])
            ->assertOk()
            ->assertJsonPath('message', 'If an account exists for this email, a password reset link has been sent.');
        Notification::assertSentTo($user, ResetPasswordNotification::class);

        $this->postJson('/api/forgot-password', ['email' => 'unknown@example.test'])
            ->assertOk()
            ->assertJsonPath('message', 'If an account exists for this email, a password reset link has been sent.');
    }

    public function test_valid_reset_token_changes_password_and_cannot_be_reused(): void
    {
        $user = User::create([
            'name' => 'Reset User',
            'email' => 'reset-token@example.test',
            'password' => 'old-password',
        ]);
        $token = Password::createToken($user);
        $payload = [
            'email' => $user->email,
            'token' => $token,
            'password' => 'replacement-password',
            'password_confirmation' => 'replacement-password',
        ];

        $this->postJson('/api/reset-password', $payload)
            ->assertOk()
            ->assertJsonPath('message', 'Password reset successfully.');
        $this->assertTrue(Hash::check('replacement-password', $user->fresh()->password));

        $this->postJson('/api/reset-password', $payload)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This password reset link is invalid or expired.');
    }

    public function test_system_notifications_are_role_targeted_and_private_to_each_user(): void
    {
        $adminRole = Role::create(['name' => 'Admin', 'slug' => 'admin']);
        $managerRole = Role::create(['name' => 'Manager', 'slug' => 'manager']);
        $staffRole = Role::create(['name' => 'Staff', 'slug' => 'staff']);
        $admin = User::create([
            'name' => 'Admin User',
            'email' => 'alerts-admin@example.test',
            'password' => 'password',
            'role_id' => $adminRole->id,
        ]);
        $manager = User::create([
            'name' => 'Manager User',
            'email' => 'alerts-manager@example.test',
            'password' => 'password',
            'role_id' => $managerRole->id,
        ]);
        $staff = User::create([
            'name' => 'Staff User',
            'email' => 'alerts-staff@example.test',
            'password' => 'password',
            'role_id' => $staffRole->id,
        ]);

        app(SystemNotificationService::class)->notifyAdminsAndManagers(
            (int) $manager->id,
            'New sale recorded',
            'Sale POS-1 was completed.',
            'sales',
            '/saleorder',
        );

        $this->assertDatabaseCount('notifications', 1);
        $notificationId = $admin->notifications()->firstOrFail()->id;

        $this->actingAs($staff)
            ->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        $this->actingAs($admin)
            ->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('data.0.data.category', 'sales');

        $this->actingAs($admin)
            ->patchJson("/api/notifications/{$notificationId}/read")
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        $this->actingAs($staff)
            ->patchJson("/api/notifications/{$notificationId}/read")
            ->assertNotFound();
    }

    public function test_admin_and_manager_can_send_broadcast_and_direct_inbox_messages(): void
    {
        $managerRole = Role::create(['name' => 'Manager', 'slug' => 'manager']);
        $staffRole = Role::create(['name' => 'Staff', 'slug' => 'staff']);
        $manager = User::create([
            'name' => 'Manager User',
            'email' => 'inbox-manager@example.test',
            'password' => 'password',
            'role_id' => $managerRole->id,
        ]);
        $firstStaff = User::create([
            'name' => 'First Staff',
            'email' => 'first-staff@example.test',
            'password' => 'password',
            'role_id' => $staffRole->id,
        ]);
        $secondStaff = User::create([
            'name' => 'Second Staff',
            'email' => 'second-staff@example.test',
            'password' => 'password',
            'role_id' => $staffRole->id,
        ]);

        $this->actingAs($manager)
            ->postJson('/api/messages', [
                'subject' => 'Store announcement',
                'body' => 'Please read this update.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_broadcast', true)
            ->assertJsonPath('data.recipients_count', 2);

        $this->actingAs($firstStaff)
            ->getJson('/api/messages')
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('data.data.0.subject', 'Store announcement');

        $this->actingAs($firstStaff)
            ->postJson('/api/messages', [
                'subject' => 'Not allowed',
                'body' => 'Staff cannot send messages.',
            ])
            ->assertForbidden();

        $this->actingAs($manager)
            ->postJson('/api/messages', [
                'recipient_id' => $firstStaff->id,
                'subject' => 'Direct message',
                'body' => 'Only you should see this.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.is_broadcast', false);

        $this->actingAs($secondStaff)
            ->getJson('/api/messages')
            ->assertOk()
            ->assertJsonPath('data.total', 1);

        $this->actingAs($firstStaff)
            ->getJson('/api/messages')
            ->assertOk()
            ->assertJsonPath('data.total', 2);
    }

    public function test_low_stock_alert_is_created_only_when_stock_crosses_the_minimum(): void
    {
        $adminRole = Role::create(['name' => 'Admin', 'slug' => 'admin']);
        $managerRole = Role::create(['name' => 'Manager', 'slug' => 'manager']);
        $staffRole = Role::create(['name' => 'Staff', 'slug' => 'staff']);
        $admin = User::create([
            'name' => 'Admin User',
            'email' => 'stock-admin@example.test',
            'password' => 'password',
            'role_id' => $adminRole->id,
        ]);
        $manager = User::create([
            'name' => 'Manager User',
            'email' => 'stock-manager@example.test',
            'password' => 'password',
            'role_id' => $managerRole->id,
        ]);
        $staff = User::create([
            'name' => 'Staff User',
            'email' => 'stock-staff@example.test',
            'password' => 'password',
            'role_id' => $staffRole->id,
        ]);
        $product = Product::create([
            'name' => 'Test product',
            'stock_qty' => 5,
            'min_stock_level' => 5,
        ]);
        $notifications = app(SystemNotificationService::class);

        $notifications->notifyLowStockCrossing($product, 6, 5, (int) $staff->id);
        $notifications->notifyLowStockCrossing($product, 5, 4, (int) $staff->id);

        $this->assertDatabaseCount('notifications', 2);
        $this->assertSame(1, $admin->unreadNotifications()->count());
        $this->assertSame(1, $manager->unreadNotifications()->count());
    }
}
