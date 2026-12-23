<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AuthTokenTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'sanctum.stateful' => ['adaptposkh.com'],
        ]);
        DB::purge('sqlite');

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->foreignId('role_id')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    public function test_login_issues_a_bearer_token_for_stateful_frontend_origin(): void
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => 'user@example.test',
            'password' => Hash::make('secret-password'),
        ]);

        $response = $this->withHeader('Origin', 'https://adaptposkh.com')
            ->postJson('/api/login', [
                'email' => 'user@example.test',
                'password' => 'secret-password',
            ])
            ->assertOk()
            ->assertJsonStructure(['token', 'data' => ['id']]);

        $this->withHeader('Origin', 'https://adaptposkh.com')
            ->withToken($response->json('token'))
            ->getJson('/api/test-auth')
            ->assertOk()
            ->assertJsonPath('id', $user->id);
    }

    public function test_logout_revokes_the_current_bearer_token(): void
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => 'user@example.test',
            'password' => Hash::make('secret-password'),
        ]);
        $token = $user->createToken('test-token')->plainTextToken;

        $this->withHeader('Origin', 'https://adaptposkh.com')
            ->withToken($token)
            ->postJson('/api/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);

        app('auth')->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/test-auth')
            ->assertUnauthorized();
    }

    public function test_stateful_cookie_requests_use_the_configured_same_site_value(): void
    {
        config(['session.same_site' => 'none']);
        $user = User::create([
            'name' => 'Test User',
            'email' => 'user@example.test',
            'password' => Hash::make('secret-password'),
        ]);

        $response = $this->actingAs($user)
            ->withHeader('Origin', 'https://adaptposkh.com')
            ->getJson('/api/test-auth')
            ->assertOk();

        $this->assertStringContainsString(
            'samesite=none',
            strtolower($response->headers->get('Set-Cookie', ''))
        );
    }
}
