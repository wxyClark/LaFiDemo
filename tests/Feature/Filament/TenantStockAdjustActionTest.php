<?php

use App\Filament\Tenant\Resources\StockResource\Pages\ListStock;
use App\Models\User;
use App\Modules\Catalog\Infrastructure\ProductVariant;
use App\Modules\Inventory\Infrastructure\Stock;
use App\Modules\Inventory\Infrastructure\StockLedger;
use App\Modules\Tenancy\Application\CurrentTenant;
use App\Modules\Tenancy\Application\TenantContext;
use App\Modules\Tenancy\Domain\Tenant;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

uses(RefreshDatabase::class);

/**
 * 阶段 1 行为锁：库存「调整库存」Filament Action 到 AdjustStock 用例的接线。
 * 重构 Filament 入口时，此行为必须保持不变（ADR-0002 §3 锁①）。
 */
test('the stock adjust action wires to AdjustStock and appends a ledger row', function (): void {
    /** @var TestCase $this */
    $tenant = Tenant::factory()->create();
    $variant = ProductVariant::factory()->forTenant($tenant)->create();
    $stock = Stock::factory()->forVariant($tenant, $variant)->available(10)->create();

    $user = User::factory()->tenantUser($tenant)->create();
    $this->actingAs($user);
    app(CurrentTenant::class)->set(TenantContext::forTenant($tenant->id));
    Filament::setCurrentPanel(Filament::getPanel('tenant'));

    Livewire::test(ListStock::class)
        ->callTableAction('adjust', $stock, data: [
            'movement' => 'in',
            'quantity' => 5,
            'reason' => 'test-adjust',
            'idempotency_key' => Str::uuid()->toString(),
        ])
        ->assertHasNoTableActionErrors();

    $stock->refresh();
    expect($stock->on_hand)->toBe(15);

    expect(StockLedger::query()
        ->where('variant_id', $variant->getKey())
        ->where('quantity_delta', 5)
        ->exists())->toBeTrue();
});
