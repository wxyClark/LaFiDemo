<?php

use App\Modules\Auth\Infrastructure\Admin;
use App\Modules\User\Infrastructure\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(RefreshDatabase::class);

/**
 * 阶段 2 行为锁：User API 路由授权。
 *
 * 折叠 Domains\User 为四层模块时，路由与中间件行为必须原样保持
 * （ADR-0002 §3 锁① / §3.2 阶段 2：纯命名空间移动，逻辑不动）。
 */
test('api users index requires admin-api auth', function (): void {
    /** @var TestCase $this */
    $this->getJson('/api/users')->assertStatus(401);
    $this->postJson('/api/users', [])->assertStatus(401);
});

test('api users index is reachable for an authenticated admin', function (): void {
    /** @var TestCase $this */
    Customer::create(['name' => 'Customer', 'email' => 'c@x.dev', 'password' => 'password123']);
    $admin = Admin::create(['name' => 'Admin', 'email' => 'adm@x.dev', 'password' => 'password123']);

    $this->actingAs($admin, 'admin-api')
        ->getJson('/api/users')
        ->assertSuccessful();
});
