<?php

declare(strict_types=1);

/*
 * ADR-0001 §e / ADR-0002 e 的静态兜底 —— 意图口径（业务模块边界）。
 *
 * 规则：`app/Modules/**` 内的业务代码，不得 use 其他模块（四层域模块
 * Tenancy/Catalog/Inventory）的 Infrastructure\ 持久化层；跨模块业务只允许
 * 经目标模块公开 Application\ 用例或只读查询接口。
 *
 * 范围说明（意图口径，ADR-0002 收敛清单）：
 * - 本测试只守「业务模块之间的边界」。Filament `$model` 绑定、组合根
 *   Gate::policy 注册属**结构性/声明式**引用（ADR-0001 §h 约束的是业务动作，
 *   且现有 Filament 资源动作已调用 Application 用例），故不在业务边界范围内，
 *   不作为违规。
 * - 扁平遗留模块（Domains/*、CrossSell/*）内部相互直取对方 Models\（100+ 处）
 *   与跨容器（如 Catalog ↔ Domains\Catalog）属**遗留债**，随 ADR-0002 §f 收敛
 *   逐步清零；收敛前暂不硬拦，收敛后纳入 no-growth 快照守卫。
 *
 * 本测试为 lint 式架构守卫：扫描 app/Modules/ 下 PHP 文件的 use 语句，
 * 不依赖数据库/网络，可在任意顺序、任意引擎下运行。
 */

/**
 * ADR-0002 §f no-growth 快照：阶段 2 电商核心折叠后，跨模块直取
 * Catalog\Infrastructure\* 的**既有遗留债**（容忍；新增引用仍阻断）。
 *
 * 这些是 Domains 扁平时代互相直取对方 Models\ 的遗留依赖，随 ADR-0002 §f
 * 收敛逐步清零（把跨模块访问改经目标模块公开 Application\ 用例/只读查询接口）。
 * 快照格式 = 守卫 violations 的完整字符串（'<file> 依赖 <namespace>（<layer>）'）。
 */
const LEGACY_INFRASTRUCTURE_REFS = [
    'app/Modules/AfterSale/Application/AfterSaleService.php 依赖 App\Modules\Catalog\Infrastructure\Sku（Infrastructure）',
    'app/Modules/Cart/Infrastructure/CartItem.php 依赖 App\Modules\Catalog\Infrastructure\Sku（Infrastructure）',
    'app/Modules/Cart/Infrastructure/Factories/CartItemFactory.php 依赖 App\Modules\Catalog\Infrastructure\Sku（Infrastructure）',
    'app/Modules/Cart/Application/CartService.php 依赖 App\Modules\Catalog\Infrastructure\Sku（Infrastructure）',
    'app/Modules/Order/Infrastructure/OrderItem.php 依赖 App\Modules\Catalog\Infrastructure\Sku（Infrastructure）',
    'app/Modules/Order/Infrastructure/Factories/OrderItemFactory.php 依赖 App\Modules\Catalog\Infrastructure\Sku（Infrastructure）',
    'app/Modules/Order/Application/OrderService.php 依赖 App\Modules\Catalog\Infrastructure\Sku（Infrastructure）',
    'app/Modules/Notification/Application/SendLowStockNotification.php 依赖 App\Modules\Catalog\Infrastructure\Product（Infrastructure）',
    'app/Modules/CrossSell/Product/Models/ProductBundle.php 依赖 App\Modules\Catalog\Infrastructure\Factories\ProductBundleFactory（Infrastructure）',
];

/**
 * 判断被 use 的命名空间是否命中「四层域模块」的持久化内部层。
 *
 * @return array{key: string, layer: string}|null
 */
function archFourLayerForbidden(string $namespace): ?array
{
    if (preg_match('#^App\\\\Modules\\\\(Tenancy|Catalog|Inventory)\\\\Infrastructure\\\\#', $namespace, $m)) {
        return ['key' => $m[1], 'layer' => 'Infrastructure'];
    }

    return null;
}

/** 由相对路径推导其所属四层模块 key；非四层模块代码返回 null。 */
function archFourLayerModuleKey(string $relPath): ?string
{
    if (preg_match('#app/Modules/(Tenancy|Catalog|Inventory)/#', $relPath, $m)) {
        return $m[1];
    }

    return null;
}

it('业务模块代码不得 use 其他四层域模块的 Infrastructure 层', function () {
    $violations = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path('Modules')));

    foreach ($iterator as $file) {
        if (! $file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }

        $abs = $file->getPathname();
        $rel = ltrim(str_replace(base_path(), '', $abs), '/');
        $rel = str_replace('\\', '/', $rel);

        $src = file_get_contents($abs);
        if ($src === false) {
            continue;
        }

        preg_match_all(
            '#use\s+(?:function\s+|const\s+)?App\\\\Modules\\\\[A-Za-z0-9_\\\\]+\s*;#',
            $src,
            $matches
        );

        $importing = archFourLayerModuleKey($rel);

        foreach ($matches[0] as $stmt) {
            $namespace = rtrim(trim(preg_replace('#^use\s+(?:function\s+|const\s+)?#', '', $stmt)), ';');
            $target = archFourLayerForbidden($namespace);

            if ($target === null) {
                continue; // 目标非四层模块 Infrastructure -> 允许
            }

            if ($importing === $target['key']) {
                continue; // 本模块使用自己的 Infrastructure -> 允许
            }

            $violations[] = sprintf('%s 依赖 %s（%s）', $rel, $namespace, $target['layer']);
        }
    }

    // no-growth（ADR-0002 §f）：快照内的既有遗留债容忍，快照外新增引用阻断。
    $unexpected = array_values(array_diff($violations, LEGACY_INFRASTRUCTURE_REFS));

    expect($unexpected)->toBe([]);
});
