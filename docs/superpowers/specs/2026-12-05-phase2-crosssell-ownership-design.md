# 阶段 2 归属决策方案（CrossSell 独立域 + 折叠顺序）

> 状态：**已执行（2026-12-07，见文末执行结果）**
> 日期：2026-12-05
> 关联：ADR-0002 模块布局对齐、ADR-0002-convergence §4 阶段 2
> 目的：在把扁平 `Domains/*`、`CrossSell/*` 折叠为四层域模块前，先定 `CrossSell` 归属与折叠顺序，避免移动时撞名/破坏数据。

---

## 1. 意图与为什么

阶段 2 要把 170 个扁平文件（`Domains/*` 135 + `CrossSell/*` 38）折叠为四层域模块。**前置难题**：`Order/Payment/AfterSale/Fulfillment` 在 `Domains` 与 `CrossSell` 双容器**命名重叠**（"权威不明"），且 `CrossSell\Product/Tenant/Warehouse` 是一整套独立特性。若直接按名字并入主域，会**同名不同表合并 = 数据事故**。本方案先定归属，再定顺序。

## 2. 目标 / 非目标 / 反目标

**目标**：
- 明确 `CrossSell` 折叠去向（独立四层域模块）。
- 明确重叠域（Order/Payment/AfterSale/Fulfillment）在 CrossSell 侧是独立数据还是重复模型。
- 给出可执行的折叠顺序（低耦合 → 高耦合），每子域一次一个、可回滚、有测试。
- 迁移仍在 `database/migrations/`（ADR-0001 d），表结构零变化。

**非目标**：
- 不在此阶段跨容器重构 `Domains\Notification` 事件负载（锁③ 冻结契约）。
- 不引入新依赖、不改业务规则、不改 HTTP/DB 契约。

**反目标**（即使成功也算失败）：
- 合并同名不同表 → 数据/表结构冲突。
- 折叠某子域后 CI 红（MySQL 引擎）或行为测试碎。
- 空库安装（`migrate:fresh --seed`）被破坏。

## 3. 约束（不可妥协）

- **锁③ 冻结契约**：重构期间不得改 HTTP 路由/JSON 字段、DB 表列、**事件负载**、Webhook 签名、OpenAPI。
- **锁④ 每子域独立小步、可回滚、CI 绿**：折叠 = 纯命名空间/移动（`Models`→`Infrastructure`、`Services`→`Application`、枚举→`Domain`），**逻辑不动**。
- **验收**：PHP 8.4 + MySQL 引擎（Docker 测试库 `lafidemo_test`，不触开发库）；未运行不得声称通过。
- 架构守卫（阶段 0，意图口径）保持绿；扁平 `Models` 直取**暂不硬拦**（no-growth 快照留到阶段 3）。

## 4. 侦察结论（决策依据，2026-12-05 实测）

### 4.1 CrossSell 与 Domains 的真实关系（按表名判定）

| 域 | Domains 表 | CrossSell 表 | 判定 |
|---|---|---|---|
| **Order** | `orders`/`order_items` | `cross_sell_orders`/`cross_sell_order_items`/`cross_sell_refund_items` | ❌ 独立数据（两套表） |
| **Payment** | `payment_records`/`wallets` | **同表** | ⚠️ 真重复模型 |
| **AfterSale** | `after_sales` | **同表** | ⚠️ 真重复模型 |
| **Fulfillment** | `fulfillments`/`shipments`/`virtual_codes` | `cross_sell_shipments`/`cross_sell_shipment_items`/`virtual_codes` | ⚠️ 部分重叠（virtual_codes 共享、发货独立） |

**结论**：`CrossSell\Order`/`Fulfillment` 使用 `cross_sell_*` 表——**与主域是两套数据**，名字撞车但非同一物。`CrossSell\Product`（含 Role/User/Department/SKU/ProductCategory…）、`CrossSell\Tenant`、`CrossSell\Warehouse`（含 Inventory/PlatformConfig/LogisticsChannel）是一整套独立 cross-sell 特性（自建表）。`CrossSell\Payment`、`CrossSell\AfterSale` **无外部引用**（0 处）→ 重复/死模型。

### 4.2 CrossSell 外部引用（11 处）

- **9 个 Filament `CrossSell*` 资源**（Inventory/Order/PlatformConfig/Product/Shipment/Tenant + 3 exporter）——独立 UI，折叠后改命名空间即可。
- **2 个 `Domains\Notification` 事件**（`LowStockDetected` 带 `CrossSell\Product\SKU`、`OrderStatusChanged` 带 `CrossSell\Order\Order`）——由 CrossSell 派发、Notification 监听；负载按锁③**冻结**，折叠时仅更新 `use` 命名空间。

### 4.3 CrossSell 内部跨子域耦合（扁平栈内部）

`Tenant`(15) / `Warehouse`(7) / `Product`(7) / `Order`(6) / `Enums`(3) / `Fulfillment`(2) —— 同属一个 CrossSell 模块，折叠后为模块内部依赖，无跨模块越权。

## 5. 方案（Approaches）

| 方案 | 说明 | 取舍 | 结论 |
|---|---|---|---|
| **A 独立域**（选中） | `CrossSell/*` 折叠为独立四层模块 `app/Modules/CrossSell/`，不并入 Domains 主域 | 模块数 +1；不破坏 `cross_sell_*` 数据；语义清晰 | ✅ **推荐并选中** |
| B 并入主域 | `CrossSell\Order`→Order、`Product`→Catalog、`Tenant`→Tenancy、`Warehouse`→Inventory | 模块数少；但**同名不同表合并**需先拆表/重命名，跨容器耦合最深、风险最高 | ✗ 拒绝 |
| C 先清理再定 | 先删 `CrossSell\Payment`/`AfterSale`（死）+ `ViewAddressDetail`（死），再做 A 或 B | 前置清理干净；但把清理与折叠混在一起，增评审面 | ✗ 并入 A 作为子步骤 |

**选中 A，理由**：`cross_sell_*` 是独立数据集，与主域 `orders`/`fulfillments` 等**不可合并**；独立模块最安全、语义最清晰。B 会引发表结构/数据冲突（反目标）。C 的清理作为 A 的第一个子步骤。

## 6. 已定的实现方向（How）

1. **CrossSell → 独立四层模块** `app/Modules/CrossSell/`：
   - 保留 `CrossSell` 命名空间（加 `Domain/Application/Infrastructure/Http` 分层）。
   - `Models`→`Infrastructure`、`Services`→`Application`（用例）、枚举→`Domain`。
   - 命名重叠靠 CrossSell 前缀命名空间消歧，不与 Domains 主域合并。
2. **先清理死/重复**（子步骤 0）：
   - 删 `CrossSell\Payment`、`CrossSell\AfterSale`（真重复模型、0 外部引用）。
   - 删 `app/Filament/Admin/Pages/ViewAddressDetail.php`（死代码：视图不存在、未注册、不在导航）。
   - 删除前逐一确认无引用；有引用则改为留待。
3. **事件负载**（锁③）：`LowStockDetected`/`OrderStatusChanged` 的负载类型不动，仅更新 `use` 到新 CrossSell 模块命名空间（纯命名空间变化，逻辑不动）。
4. **Domains 主域折叠**：按 §7 顺序，`Domains\*` → 对应四层模块（`Order`/`Payment`/`Cart`/`AfterSale`/`Fulfillment`/`Catalog`/`Auth`/`User`/`Notification`/`Xinfutong`/`Address`/`ApiTesting`；`Base`→Infrastructure；`Logging`→Infrastructure 或独立）。

## 7. 折叠顺序（低耦合 → 高耦合）

1. **子步骤 0 清理**：删死/重复模型（§6.2）。
2. **自包含**：`Address`、`ApiTesting`、`Xinfutong`、`Base`（→Infrastructure）、`Logging`（合并 `Base/Logging` 重复栈）。
3. **认证/用户**：`Auth`、`User`（含 `Domains\Base\Logging` 与 `Domains\Logging` 重复 `LogService`/`LogLevel`/`Log` 合并）。
4. **电商核心**：`Catalog`、`Cart`、`Order`、`Payment`、`AfterSale`、`Fulfillment`（相互 Models 依赖最重，最后处理）。
5. **CrossSell**：独立四层模块（§6.1）。

## 8. 留给执行者的（写实施计划时细化）

- 每子域折叠前先补行为契约测试（锁①），后做**纯命名空间/移动**（逻辑不动），验证 = 该子域行为测试绿 + `git diff` 仅 import/namespace 变化 + `migrate:fresh --seed` 空库安装绿。
- 折叠顺序内每个子域一个可回滚 commit；`composer run ci`（MySQL）绿才合并。
- `CrossSell\Payment`/`AfterSale`、`ViewAddressDetail` 删除前确认零引用；若有遗漏引用，降级为"留待"并记录。

## 9. 风险与回滚

- **最高风险**：Filament（UI + Eloquent 强耦合）与 `CrossSell`/`Domains` 命名重叠——已用"独立域 + 命名空间消歧"化解；每个子域独立回滚。
- **命名空间移动**：`Models`→`Infrastructure` 会触发大量 import 更新；用 PHPStan + 行为测试兜底。
- **回滚**：任一子域折叠后 CI 红 → `git revert` 该子域 commit（可回滚）。

## 10. 验收标准（阶段 2 完成判据）

1. `app/Modules/` 无 `Domains/`、`CrossSell/` 扁平结构（仅四层域模块 + Infrastructure + Dev/Exports/Jobs）。
2. 架构测试绿、无白名单；`composer run ci`（MySQL）绿。
3. `migrate:fresh --seed` 空库安装通过；迁移表结构零变化（ADR-0001 d）。
4. 每子域行为契约测试折叠后原样绿。

---

## 执行结果（2026-12-07，阶段 2 折叠全部完成）

- §6.1 **CrossSell 独立四层、不并入主域**：已按此执行（PR #30）。用户裁定结构**拍平**为 `CrossSell/{Domain, Infrastructure}`（13 枚举 → `Domain`，22 模型 → `Infrastructure`；无 `Application`/`Http`，CrossSell 仅 Models+Enums）。
- 折叠顺序（§7.4）：Xinfutong #16 → Base/Logging #17 → 阶段 2 清理 #20 → Address #21 → ApiTesting #22 → Auth/User #23 → Base 日志孤岛清理 #25 → Logging/Notification #26 → 电商核心 #28 → CrossSell #30。
- 文件数说明：侦察时记 `CrossSell/*` 38 文件，其中 3 个死模型已在 PR #20 清理，实际折叠 35 文件（22 模型 + 13 枚举，其中顶层 `Enums/*` 6 个为零引用死代码——PR #32 已删除）。
- 归属争议的 8 条跨模块 `Catalog\Infrastructure\` 引用（本方案 §6 遗留项）已在 PR #33 清零：5 条归入守卫 `Infrastructure/` 层结构性豁免，3 条改走 `Catalog\Application` 用例（`SkuQueries`/`AdjustSkuStock`）。
