# 阶段 2 CrossSell 折叠实施计划（独立四层模块，最后一批）

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 把扁平 `CrossSell/*`（35 文件，子域结构）折叠为独立四层模块 `app/Modules/CrossSell/`（spec §6.1 方案 A，不并入主域）。**用户裁定：拍平为 `{Infrastructure, Domain}`**。纯命名空间/移动、逻辑不动（ADR-0002 §4 阶段 2）。

**Architecture（拍平）：**
- 所有子域 `Models/*` + 无 Services/Repositories → `CrossSell\Infrastructure\`
- 所有子域 `Enums/*` + 顶层 `CrossSell\Enums/*` → `CrossSell\Domain\`
- 无 Application/Http（CrossSell 仅 Models+Enums，无服务/控制器）

**Tech Stack:** PHP 8.4 / Laravel 13 / Filament 5 / Pest 4 / MySQL 8.4（Docker 测试库）。

**Spec:** `docs/superpowers/specs/2026-12-05-phase2-crosssell-ownership-design.md`（§6.1 方案 A：独立四层，不并入主域）。

## Global Constraints

- 折叠 = 纯命名空间/移动，**逻辑不动**；不新增/删除迁移（冻结）、不改表结构/契约（锁③）。
- 验收用 Docker `lafi-php-dev` + 测试库 `lafidemo_test`（**不触开发库**），测试须 `-e CACHE_STORE=array`。
- 每 Task 独立可回滚 commit（锁④）。
- **守卫快照路径更新**：折叠后 `CrossSell/Product/Models/ProductBundle.php` → `CrossSell/Infrastructure/ProductBundle.php`，`CrossModuleDependencyTest` 快照该条目的文件路径需同步更新（同 commit）。
- 既有 `AdminPanelSmokeTest` 已覆盖 `cross-sell-*` Filament 资源页渲染。

## Review Focus

- Filament `CrossSell*Resource`（6 个）仍渲染（AdminPanelSmokeTest）。
- Notification 事件 `LowStockDetected`/`OrderStatusChanged` 携带 `CrossSell\Infrastructure\{SKU,Order}` 正常。
- 守卫：CrossSell 不在守卫名单（Tenancy|Catalog|Inventory）→ 无新增违规；仅快照内 Catalog 遗留债路径更新。
- 旧命名空间 `CrossSell\{Product,Tenant,Warehouse,Order,Fulfillment}\*`、`CrossSell\Enums\*` 代码零残留（grep）。

---

### Task 1: 折叠 CrossSell（拍平）+ 守卫快照路径更新

**Files:**
- 顶层 `Enums/{AfterSaleStatus,AfterSaleType,FulfillmentStatus,FulfillmentType,PaymentType,ProductType}` → `CrossSell/Domain/`
- `Fulfillment/{Enums/ShipmentStatus, Models/{ShipmentItem,Shipment,VirtualCode}}` → `CrossSell/{Domain,Infrastructure}/`
- `Order/{Enums/{OrderStatus,RefundStatus}, Models/{OrderItem,Order,RefundItem,Refund}}` → `CrossSell/{Domain,Infrastructure}/`
- `Product/{Enums/ProductStatus, Models/{BundleItem,Department,ProductBundle,ProductCategory,Product,ProductTranslation,Role,SKU,SKUTranslation,User}}` → `CrossSell/{Domain,Infrastructure}/`
- `Tenant/{Enums/{TenantPlan,TenantStatus}, Models/Tenant}` → `CrossSell/{Domain,Infrastructure}/`
- `Warehouse/{Enums/PlatformType, Models/{Inventory,LogisticsChannel,PlatformConfig,Warehouse}}` → `CrossSell/{Domain,Infrastructure}/`
- Modify: `app/Modules/Notification/Application/{LowStockDetected,OrderStatusChanged}.php`（事件负载 `use`）、`app/Filament/Admin/Resources/CrossSell*/**`（use 同步）、`tests/Architecture/CrossModuleDependencyTest.php`（快照路径更新）

**Interfaces:** Consumes: 无。 Produces: `App\Modules\CrossSell\{Domain\*, Infrastructure\*}`。

- [ ] **Step 1: git mv（35 文件拍平）+ 命名空间替换（perl 全仓 `\b`）**
- [ ] **Step 2: 更新守卫快照路径**（`CrossSell/Product/Models/ProductBundle.php` → `CrossSell/Infrastructure/ProductBundle.php`）
- [ ] **Step 3: 全量门禁**（test/analyse/style）——Expected 全绿（62 passed 基线不减、守卫绿）
- [ ] **Step 4: 旧命名空间零残留 grep** + **Commit**

### Task 2: 空库安装验证 + 收尾

- [ ] **Step 1: 空库 `migrate:fresh --seed`**（成功，表结构零变化）
- [ ] **Step 2: 全量门禁**（62 passed 基线不减）
- [ ] **Step 3: 无未提交改动**

---

## 备注

- **拍平无同名冲突**：22 个模型（ShipmentItem/Shipment/VirtualCode/OrderItem/Order/RefundItem/Refund/BundleItem/Department/ProductBundle/ProductCategory/Product/ProductTranslation/Role/SKU/SKUTranslation/User/Tenant/Inventory/LogisticsChannel/PlatformConfig/Warehouse）与 13 个枚举均不重名；与主域 `Order\Infrastructure\Order` 等命名空间不同（模块前缀 `CrossSell\`），不冲突。
- **守卫**：CrossSell 不在守卫名单（Tenancy|Catalog|Inventory）→ 拍平后 `CrossSell\Infrastructure\*` 引用不产生新违规；Notification 事件负载 `CrossSell\Infrastructure\SKU/Order` 亦不违规。仅快照内 `CrossSell\Product\Models\ProductBundle` → `Catalog\Infrastructure\Factories\ProductBundleFactory` 条目路径需同步为 `CrossSell\Infrastructure\ProductBundle`。
- **顶层 `CrossSell\Enums\*`（6 个）零引用**：疑死代码（与 Notification 监听器/Base 孤岛同类），按锁④本批仅移动不删除，记 deferred。
- **blade**：`resources/views/shop/index.blade.php` 仅文字提及 "CrossSell"（非类引用），无需处理；perl 已覆盖 `resources` 下 `*.blade.php`。
