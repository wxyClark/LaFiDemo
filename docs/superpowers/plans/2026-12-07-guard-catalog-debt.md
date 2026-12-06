# 阶段 2 守卫 Catalog 遗留债清理实施计划（两部分）

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 清除 `CrossModuleDependencyTest` 的 8 条 Catalog `Infrastructure\` 遗留债快照条目：①守卫精细化豁免 Infrastructure 层结构性引用（5 条）；②Catalog `Application` 新增 Sku 只读查询 + 库存调整用例，把 3 个业务服务改走用例（3 条）。快照清空（no-growth 基线归零）。

**Tech Stack:** PHP 8.4 / Laravel 13 / Filament 5 / Pest 4 / MySQL 8.4（Docker 测试库）。

**Spec:** ADR-0001 §e/§h、ADR-0002 §f（守卫约束的是业务动作；结构性/声明式引用豁免）。

## 8 条引用分类（已核实用法）

**结构性（5 条）→ 豁免**（Eloquent 关联 + 工厂 = 数据映射，非业务动作）：
1. `Cart\Infrastructure\CartItem::sku()` → `belongsTo(Sku::class)`
2. `Cart\Infrastructure\Factories\CartItemFactory` → `Sku::factory()`
3. `Order\Infrastructure\OrderItem::sku()` → `belongsTo(Sku::class)`
4. `Order\Infrastructure\Factories\OrderItemFactory` → `Sku::factory()`
5. `CrossSell\Infrastructure\ProductBundle::newFactory()` → `Catalog\Infrastructure\Factories\ProductBundleFactory`

**业务逻辑（3 条）→ 改走 Catalog Application**：
6. `Cart\Application\CartService::addItem` → `Sku::findOrFail($skuId)`（读 `stock`）
7. `Order\Application\OrderService::checkout` → `Sku::lockForUpdate()->findOrFail()`（读 `stock/price/id/product_id`）+ `decrementStock()`
8. `AfterSale\Application\AfterSaleService::approve` → `Sku::where('id',...)->increment('stock',...)`

**关键**：`Catalog\Infrastructure\Sku` 的 `stock` 字段是**旧库存**，与 `Inventory` 模块的 `Stock`/`AdjustStock`（ProductVariant 账本）是**两套不同数据模型**——故 3 条必须经 **Catalog Application**，不是 Inventory。

## Global Constraints

- 行为**不变**：只换访问路径，不改 SQL 语义（锁④"逻辑不动"此处放宽为"行为不变"）。
- 验收 Docker `lafi-php-dev` + `lafidemo_test`（**不触开发库**），测试须 `-e CACHE_STORE=array`。
- 每 Task 独立可回滚 commit（锁④）。

## Review Focus

- Cart addItem 库存不足仍抛 `RuntimeException`；checkout 仍扣减库存并按 Sku 价格/商品落 OrderItem；AfterSale approve 仍回补库存。
- 守卫：8 条快照条目**全部移除**，且 8 条引用均不再违规（5 条结构性豁免 + 3 条改走用例）。
- `Catalog\Infrastructure\Sku` 不再被 `Cart/Order/AfterSale` 的 Application 层 `use`。

---

### Task 1: 补 Cart 库存校验 + AfterSale 回补库存行为锁（锁①）

**Files:** Create `tests/Feature/Modules/Cart/CartAddItemTest.php`、`tests/Feature/Modules/AfterSale/AfterSaleRestockTest.php`
- [x] **Step 1: Cart addItem 库存不足拒绝**（锁 CartService 的 Sku 读路径）
- [x] **Step 2: AfterSale approve 回补库存**（锁 increment 路径：paid 订单 + RETURN 型售后 → approve → Sku stock 回补）
- [x] **Step 3: 运行确认通过（锁现行为）** + **Commit**

### Task 2: 新增 Catalog Application Sku 用例（只读查询 + 库存调整）

**Files:** Create `Catalog/Application/SkuSnapshot.php`（readonly DTO：`id/stock/price/productId`）、`Catalog/Application/SkuQueries.php`（`findOrFail`、`lockForUpdateOrFail`）、`Catalog/Application/AdjustSkuStock.php`（`decrement`、`increment`，qty≤0 时 no-op）
- [x] **Step 1: SkuSnapshot（`from(Sku)` 显式 `(int)` 转换，过 PHPStan level 5）**
- [x] **Step 2: SkuQueries**（`Sku::findOrFail` / `Sku::lockForUpdate()->findOrFail`）
- [x] **Step 3: AdjustSkuStock**（`Sku::where('id',..)->{decrement,increment}('stock',..)`，与 `Sku::decrementStock` 语义一致）
- [x] **Step 4: 门禁（analyse/style/test）** + **Commit**

### Task 3: 3 个业务服务改走用例（删 `use Catalog\Infrastructure\Sku`）

**Files:** Modify `Cart/Application/CartService.php`（构造注入 `SkuQueries`）、`Order/Application/OrderService.php`（注入 `SkuQueries` + `AdjustSkuStock`）、`AfterSale/Application/AfterSaleService.php`（注入 `AdjustSkuStock`）
- [x] **Step 1: CartService**：`$sku = $this->queries->findOrFail($skuId)`，`$sku->stock` 不变
- [x] **Step 2: OrderService**：`$sku = $this->queries->lockForUpdateOrFail(...)`；`$this->stock->decrement($sku->id, $item->qty)`；`$sku->price/id/productId`
- [x] **Step 3: AfterSaleService**：`$this->stock->increment($item->sku_id, $item->qty)`
- [x] **Step 4: 门禁（Task 1 行为锁须原样绿）** + **Commit**

### Task 4: 守卫精细化（豁免 Infrastructure 层）+ 清空快照

**Files:** Modify `tests/Architecture/CrossModuleDependencyTest.php`
- [x] **Step 1: 加 `archImporterIsInfrastructureLayer($rel)`**（导入方在 `app/Modules/<X>/Infrastructure/` 下 → 结构性数据映射，豁免）
- [x] **Step 2: 移除全部 8 条 `LEGACY_INFRASTRUCTURE_REFS`**（常量清空；保留 no-growth 机制：新引用仍阻断）
- [x] **Step 3: 门禁**——Expected 守卫 1 passed、62+ passed 不减、`[OK]`、`PASS`
- [x] **Step 4: Commit**

### Task 5: 空库安装验证 + 收尾
- [x] **Step 1: `migrate:fresh --seed`**（成功，表结构零变化）
- [x] **Step 2: 全量门禁**
- [x] **Step 3: 无未提交改动**

---

## 备注

- **豁免口径**：守卫 docblock 已豁免 Filament `$model` 绑定、`Gate::policy` 注册（结构性/声明式）。Eloquent 关联（`belongsTo`）与工厂（`newFactory`/`::factory()`）同类——数据映射，非业务动作（ADR §h）。故豁免 `Infrastructure/` 层导入方；`Application/`、`Domain/`、`Http/` 层导入方仍受约束。
- **`SkuSnapshot` 放 Application**：与 `Auth\Data\AuthResult` 一致（引用 Eloquent 模型的读模型 DTO 放 Application，放 Domain 会倒置）。
- **`AdjustSkuStock` 语义**：`decrement/increment` 均 qty≤0 时 no-op（与 `Sku::decrementStock` 一致）；按 `id` 条件更新（与现有 SQL 一致）。
- **行为不变验证**：Task 1 行为锁在 Task 3 重构后须原样绿；Task 4 清空快照后守卫仍绿（说明 8 条引用均已消除）。

---

## 执行结果（PR #33，已合并进 main `f2ac4c1`）

| Task | 结果 |
|---|---|
| 1 行为锁 | `CartAddItemTest`（addItem 库存不足拒绝）、`AfterSaleRestockTest`（退货 approve 回补库存）——重构前锁现行为，重构后原样绿 |
| 2 Catalog Application 出口 | `SkuSnapshot` / `SkuQueries` / `AdjustSkuStock` 已落地 |
| 3 服务改走用例 | Cart/Order/AfterSale 三服务的 Application 层不再 `use Catalog\Infrastructure\Sku` |
| 4 守卫精细化 + 清空快照 | 加 `archImporterIsInfrastructureLayer()` 豁免；`LEGACY_INFRASTRUCTURE_REFS` 归空 |
| 5 空库安装 | `migrate:fresh --seed` 成功 |

**门禁**：64 passed / 233 assertions（+2 新增行为锁）、PHPStan `[OK]`、Pint `PASS`（448 files）、守卫 1 passed（快照归空）。

**守卫约束力验证**：注入 `User\Application` 直取 `Catalog\Infrastructure\Sku` → 被拦下；注入 `Infrastructure/` 层 Eloquent 关联探针 → 放行（豁免口径正确）。探针已删。

**文档同步**：ADR-0002 §2 结构性引用豁免清单收敛为单点（新增 `Infrastructure/` 层导入方豁免条目）。
