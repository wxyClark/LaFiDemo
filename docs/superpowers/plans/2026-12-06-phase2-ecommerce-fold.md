# 阶段 2 电商核心折叠实施计划（Catalog/Cart/Order/Payment/AfterSale/Fulfillment）

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 把扁平 `Domains\{Catalog,Cart,Order,Payment,AfterSale,Fulfillment}` 折叠为四层域模块。**Catalog 并入既有 `app/Modules/Catalog/`**（已有 ProductVariant/ProductPolicy 等），其余 5 个新建四层模块。纯命名空间/移动、逻辑不动（ADR-0002 §4 阶段 2）。

**Architecture（沿既有裁定）:**
- `Models/*`→`Infrastructure/`、`Repositories/*`（接口+实现同层）→`Infrastructure/`、`Database/Factories/*`→`Infrastructure/Factories/`、`Services/*`→`Application/`、`Enums/*`（纯）→`Domain/`、`Gateways/*`（Payment，接口+实现同层，接口签名引用 Eloquent 模型）→`Infrastructure/`。

**Tech Stack:** PHP 8.4 / Laravel 13 / Filament 5 / Pest 4 / MySQL 8.4（Docker 测试库）。

**Spec:** `docs/superpowers/specs/2026-12-05-phase2-crosssell-ownership-design.md`（§7.4 电商核心最后处理）。

## Global Constraints

- 折叠 = 纯命名空间/移动，**逻辑不动**；不新增/删除迁移（冻结）、不改表结构/契约（锁③）。
- 验收用 Docker `lafi-php-dev` + 测试库 `lafidemo_test`（**不触开发库**），测试须 `-e CACHE_STORE=array`。
- 每 Task 独立可回滚 commit（锁④）。
- **Catalog 特殊**：折叠会引入跨模块 `Catalog\Infrastructure\*` 引用（CrossSell/Domains/Order/Cart/AfterSale/Fulfillment/Notification）→ 命中 `CrossModuleDependencyTest` 守卫。**按用户裁定：加 no-growth 快照**（ADR-0002 §f：现有遗留债容忍、新增阻断），折叠与快照同 commit。
- 既有 `AdminPanelSmokeTest` 已覆盖 Product/Order/Payment/AfterSale/Fulfillment 资源页渲染。

## Review Focus

- Filament 资源页仍渲染；`CheckoutTest`（Order 集成）仍绿；`CatalogStatusUseCaseTest` 仍绿。
- `CrossModuleDependencyTest`：折叠前 5 个（非 Catalog）零违规；Catalog 折叠后仅快照内遗留债，无新增。
- 旧命名空间 `Domains\{Catalog,Cart,Order,Payment,AfterSale,Fulfillment}\*` 代码零残留（grep）。

---

### Task 1: 折叠 Cart（新建模块）
**Files:** Models/{Cart,CartItem}→`Cart/Infrastructure`；Services/CartService→`Cart/Application`；Database/Factories/{CartFactory,CartItemFactory}→`Cart/Infrastructure/Factories`。
- [ ] **Step 1: git mv + 命名空间替换（perl 全仓 `\b`）**
- [ ] **Step 2: 全量门禁**（test/analyse/style）——Expected 全绿（62 passed 基线不减）
- [ ] **Step 3: 零残留 grep** + **Commit**

### Task 2: 折叠 Order（新建模块）
**Files:** Models/{Order,OrderItem}→`Order/Infrastructure`；Services/OrderService→`Order/Application`；Enums/OrderStatus→`Order/Domain`；Database/Factories/{OrderFactory,OrderItemFactory}→`Order/Infrastructure/Factories`。
- [ ] Steps 1-3（同上）

### Task 3: 折叠 Payment（新建模块）
**Files:** Models/{PaymentRecord,Wallet}→`Payment/Infrastructure`；Services/PaymentService→`Payment/Application`；Enums/{PaymentGatewayType,PaymentType}→`Payment/Domain`；Gateways/{BalanceGateway,PaymentGateway}→`Payment/Infrastructure`；Database/Factories/{PaymentRecordFactory,WalletFactory}→`Payment/Infrastructure/Factories`。
- [ ] Steps 1-3（同上）

### Task 4: 折叠 AfterSale（新建模块）
**Files:** Models/AfterSale→`AfterSale/Infrastructure`；Services/AfterSaleService→`AfterSale/Application`；Enums/{AfterSaleStatus,AfterSaleType}→`AfterSale/Domain`；Database/Factories/AfterSaleFactory→`AfterSale/Infrastructure/Factories`。
- [ ] Steps 1-3（同上）

### Task 5: 折叠 Fulfillment（新建模块）
**Files:** Models/{Fulfillment,Shipment,VirtualCode}→`Fulfillment/Infrastructure`；Services/FulfillmentService→`Fulfillment/Application`；Enums/{FulfillmentStatus,FulfillmentType}→`Fulfillment/Domain`；Database/Factories/FulfillmentFactory→`Fulfillment/Infrastructure/Factories`。
- [ ] Steps 1-3（同上）

### Task 6: 折叠 Catalog（并入既有模块）+ 守卫快照
**Files:** Enums/{ProductStatus,ProductType}→`Catalog/Domain`；Models/{Product,ProductBundle,BundleItem,Sku}+Repositories/ProductRepositoryInterface→`Catalog/Infrastructure`；Services/CatalogService→`Catalog/Application`；Database/Factories/{ProductBundleFactory,ProductFactory,SkuFactory}→`Catalog/Infrastructure/Factories`。
- [ ] **Step 1: git mv + 命名空间替换**
- [ ] **Step 2: 运行守卫，捕获跨模块 `Catalog\Infrastructure\*` 违规清单**
- [ ] **Step 3: 在 `CrossModuleDependencyTest` 加 no-growth 快照**（`LEGACY_INFRASTRUCTURE_REFS` 常量 + 断言改 `expect(array_diff($violations,$snapshot))->toBe([])`）
- [ ] **Step 4: 全量门禁**——Expected 全绿（62 passed 基线不减；守卫仅快照内遗留债）
- [ ] **Step 5: 零残留 grep** + **Commit**

### Task 7: 空库安装验证 + 收尾
- [ ] **Step 1: 空库 `migrate:fresh --seed`**（成功，表结构零变化）
- [ ] **Step 2: 全量门禁**（62 passed 基线不减）
- [ ] **Step 3: 无未提交改动**

---

## 备注

- **Catalog 并入既有模块**：现有 `Catalog/{Domain/VariantStatus, Infrastructure/ProductVariant, Application/*}`；新增 `Catalog/Domain/{ProductStatus,ProductType}`、`Catalog/Infrastructure/{Product,ProductBundle,BundleItem,Sku,ProductRepositoryInterface}`、`Catalog/Application/CatalogService`、`Catalog/Infrastructure/Factories/*`——**无同名冲突**（`ProductVariant` 映射 `product_variants` 表，新增 `Product` 映射 `products` 表，不同类）。
- **守卫快照机制（ADR-0002 §f）**：`CrossModuleDependencyTest` 现断言 `expect($violations)->toBe([])`。改为维护 `LEGACY_INFRASTRUCTURE_REFS` 常量（跨模块 Catalog Infrastructure 遗留债，折叠后生成），断言 `array_diff($violations, $snapshot) === []`——现有引用容忍、新增阻断（no-growth）。
- **顺序**：Cart→Order→Payment→AfterSale→Fulfillment→Catalog。前 5 个不命中守卫（Cart/Order/Payment/AfterSale/Fulfillment 不在守卫名单）；Catalog 最后折（唯一产生 `Catalog\Infrastructure\*` 跨模块引用），与快照同 commit 保持守卫绿。
- **迁移**：`0003_01_01_000000_create_products_table.php` 仅在注释提及 `Domains\Catalog\Models\Product`（非代码引用，不阻塞）；`ProductVariantFactory`（`database/factories`）引用 `Domains\Catalog\Models\Product` → 随折叠 perl 重指，守卫不扫 database/。`Domains\Address\Support\CanonicalCode` 为冻结迁移代码引用（Address 已 deferred），与本批无关。
- **Deferred 发现**：Payment `Gateways` 接口签名引用 Eloquent 模型 → 同层放 `Infrastructure`（沿 Repositories 裁定）。后续若需让 `PaymentService`（Application）面向端口，可在 Application 定义端口、Infrastructure 实现（届时单独 ADR）。
