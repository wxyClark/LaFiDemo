<?php

use App\Filament\Tenant\Resources\VariantResource\Pages\ListVariants;
use App\Models\User;
use App\Modules\Catalog\Infrastructure\ProductVariant;
use App\Modules\Tenancy\Application\CurrentTenant;
use App\Modules\Tenancy\Application\TenantContext;
use App\Modules\Tenancy\Domain\Tenant;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

uses(RefreshDatabase::class);

/**
 * 阶段 1 行为锁：变体「状态切换」Filament Action 到 UpdateVariantStatus 用例的接线。
 * 重构 Filament 入口时，此行为必须保持不变（ADR-0002 §3 锁①）。
 */
test('the variant toggle action flips status via the use case', function (): void {
    /** @var TestCase $this */
    $tenant = Tenant::factory()->create();
    $variant = ProductVariant::factory()->forTenant($tenant)->create();
    $initialStatus = $variant->status;

    $user = User::factory()->tenantUser($tenant)->create();
    $this->actingAs($user);
    app(CurrentTenant::class)->set(TenantContext::forTenant($tenant->id));
    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    Livewire::test(ListVariants::class)
        ->callTableAction('toggleStatus', $variant, data: ['reason' => 'test-toggle'])
        ->assertHasNoTableActionErrors();

    $variant->refresh();
    expect($variant->status)->not->toBe($initialStatus);
});
