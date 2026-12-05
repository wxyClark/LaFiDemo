<?php

use App\Models\User;
use App\Modules\Tenancy\Domain\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(RefreshDatabase::class);

/** 租户 Panel 访问边界（canAccessPanel + ResolveTenantContext 可信解析）。 */
test('unauthenticated requests to the tenant panel redirect to login', function (): void {
    /** @var TestCase $this */
    $this->get('/tenant')
        ->assertRedirect(route('filament.tenant.auth.login'));
});

test('a tenant user with an active tenant can access the tenant panel', function (): void {
    /** @var TestCase $this */
    $tenant = Tenant::factory()->create();

    $this->actingAs(User::factory()->tenantUser($tenant)->create())
        ->get('/tenant')
        ->assertOk();
});

test('a tenant user without a bound tenant cannot access the tenant panel', function (): void {
    /** @var TestCase $this */
    $this->actingAs(User::factory()->tenantUser()->create())
        ->get('/tenant')
        ->assertForbidden();
});

test('a platform user cannot access the tenant panel', function (): void {
    /** @var TestCase $this */
    $this->actingAs(User::factory()->platform()->create())
        ->get('/tenant')
        ->assertForbidden();
});

test('a tenant user of a disabled tenant cannot access the tenant panel', function (): void {
    /** @var TestCase $this */
    $tenant = Tenant::factory()->disabled()->create();

    $this->actingAs(User::factory()->tenantUser($tenant)->create())
        ->get('/tenant')
        ->assertForbidden();
});

/** 阶段 1 行为锁：租户面板所有资源 index 页可渲染（只读/列表）。
 *  解耦 Filament 入口时，这些页面必须保持可访问（ADR-0002 §3 锁①）。 */
test('tenant panel resource index pages render for a tenant user', function (): void {
    /** @var TestCase $this */
    $tenant = Tenant::factory()->create();
    $this->actingAs(User::factory()->tenantUser($tenant)->create())
        ->get('/tenant')
        ->assertOk();

    $routes = app('router')->getRoutes();
    $index = collect($routes)
        ->filter(fn ($r) => str_starts_with($r->getName() ?? '', 'filament.tenant.resources.')
            && str_ends_with($r->getName(), '.index'))
        ->map(fn ($r) => trim($r->uri(), '/'))
        ->unique()
        ->values()
        ->all();

    foreach ($index as $path) {
        $code = $this->get('/'.$path)->getStatusCode();
        expect($code)->toBe(200);
    }
});
