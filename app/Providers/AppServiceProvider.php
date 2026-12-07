<?php

namespace App\Providers;

use App\Modules\Address\Domain\CanonicalCode;
use App\Modules\Auth\Infrastructure\AdminRepository;
use App\Modules\Auth\Infrastructure\AdminRepositoryInterface;
use App\Modules\Catalog\Application\ProductPolicy;
use App\Modules\Catalog\Application\VariantPolicy;
use App\Modules\Catalog\Infrastructure\Product;
use App\Modules\Catalog\Infrastructure\ProductVariant;
use App\Modules\Inventory\Application\StockLedgerPolicy;
use App\Modules\Inventory\Application\StockPolicy;
use App\Modules\Inventory\Infrastructure\Stock;
use App\Modules\Inventory\Infrastructure\StockLedger;
use App\Modules\Tenancy\Application\CurrentTenant;
use App\Modules\Tenancy\Application\TenantPolicy;
use App\Modules\Tenancy\Domain\Tenant;
use App\Modules\User\Infrastructure\CustomerRepository;
use App\Modules\User\Infrastructure\CustomerRepositoryInterface;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // 兼容别名：冻结迁移 2026_07_22_000003_add_multi_source_fields_to_addresses_table
        // 以旧 FQCN `App\Modules\Domains\Address\Support\CanonicalCode` 回填地址码。
        // 迁移目录冻结（只增不改不删），空库安装仍会执行它，故该命名空间必须可解析。
        // CanonicalCode 已收敛为 `App\Modules\Address\Domain\CanonicalCode`。
        // 移除条件：该迁移被新的幂等迁移取代后，删除本行即可（届时 `Domains/` 无残留）。
        // 兜底：误删会导致 CI 的 `migrate:fresh --seed` 失败。
        //
        // 必须幂等：测试进程内每个用例都会重建应用实例并重跑 provider，
        // 而 class_alias 对已存在的别名会抛 Cannot redeclare 致命错误。
        // `class_exists(..., false)` 只查符号表、不触发自动加载。
        if (! class_exists('App\Modules\Domains\Address\Support\CanonicalCode', false)) {
            class_alias(CanonicalCode::class, 'App\Modules\Domains\Address\Support\CanonicalCode');
        }

        // 请求作用域的当前租户上下文：必须单例（中间件写入、资源/用例读取
        // 同一实例；默认 auto-resolution 每次 make 新实例会丢失上下文）。
        $this->app->singleton(CurrentTenant::class);

        // 遗留业务接口的仓储实现：AuthService/CustomerService 按接口注入，
        // 此前从未绑定，routes/laf/* 的鉴权与客户接口因此全部 500。
        $this->app->bind(AdminRepositoryInterface::class, AdminRepository::class);
        $this->app->bind(CustomerRepositoryInterface::class, CustomerRepository::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // 模块 Policy 显式注册（ADR-0001 c 条：模块自有资源的 Policy 放模块内；
        // Eloquent 自动解析约定 App\Models\* -> App\Policies\* 不适用于模块命名空间，
        // 故在组合根显式绑定）。基线默认全拒绝（TenantPolicy），待 RBAC/membership 落地放宽。
        Gate::policy(Tenant::class, TenantPolicy::class);
        Gate::policy(Product::class, ProductPolicy::class);
        Gate::policy(ProductVariant::class, VariantPolicy::class);
        Gate::policy(Stock::class, StockPolicy::class);
        Gate::policy(StockLedger::class, StockLedgerPolicy::class);
    }
}
