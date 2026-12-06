<?php

use App\Modules\Domains\Auth\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(RefreshDatabase::class);

/**
 * 阶段 2 行为锁：Auth JWT 认证 API。
 *
 * 折叠 Domains\Auth 为四层模块时，这些行为必须原样保持
 * （ADR-0002 §3 锁① / §3.2 阶段 2：纯命名空间移动，逻辑不动）。
 */
test('api register creates admin and returns token', function (): void {
    /** @var TestCase $this */
    $this->postJson('/api/register', [
        'name' => 'Admin',
        'email' => 'a@x.dev',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ])->assertSuccessful()
        ->assertJsonStructure([
            'success',
            'data' => ['user', 'token', 'token_type', 'expires_in'],
        ]);

    expect(Admin::where('email', 'a@x.dev')->exists())->toBeTrue();
});

test('api login returns token for valid credentials', function (): void {
    /** @var TestCase $this */
    Admin::create(['name' => 'Admin', 'email' => 'b@x.dev', 'password' => 'password123']);

    $this->postJson('/api/login', ['email' => 'b@x.dev', 'password' => 'password123'])
        ->assertSuccessful()
        ->assertJsonStructure([
            'success',
            'data' => ['user', 'token', 'token_type', 'expires_in'],
        ]);
});
