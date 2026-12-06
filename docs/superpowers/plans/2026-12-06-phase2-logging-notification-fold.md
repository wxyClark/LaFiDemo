# 阶段 2 Logging → Base + Notification 独立模块折叠实施计划

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 把扁平 `Domains\Logging` 折叠进 `Base`（#17 已定决策，用户确认），把 `Domains\Notification` 折叠为独立四层域模块 `app/Modules/Notification/`。纯命名空间/移动、逻辑不动（ADR-0002 §4 阶段 2）。

**Architecture:**
- **Logging → Base**：`Enums\LogLevel`→`Base\Domain`；`Models\{BusinessLog,RequestLog}`→`Base\Infrastructure`；`Services\LogService`+`Facades\Log`→`Base\Application`（Facade 解析同层 LogService，避免 Infrastructure→Application 倒置）。`Base` 现有 `Infrastructure\AdminAuditLog` 保留。
- **Notification → 独立模块**：`Models\AdminNotification`→`Infrastructure`；`Events\*`→`Application`（事件负载携带 Eloquent 模型 → 放 Domain 会倒置，沿 Auth/User 裁定）；`Listeners\*`→`Application`。无 Domain 层（无纯枚举）。

**Tech Stack:** PHP 8.4 / Laravel 13 / Filament 5 / Pest 4 / MySQL 8.4（Docker 测试库）。

**Spec:** `docs/superpowers/specs/2026-12-05-phase2-crosssell-ownership-design.md`（§4 / §7 折叠顺序）

## Global Constraints

- 折叠 = 纯命名空间/移动，**逻辑不动**；不新增/删除迁移（冻结）、不改表结构/契约（锁③）。
- 验收用 Docker `lafi-php-dev` + 测试库 `lafidemo_test`（**不触开发库**），测试须 `-e CACHE_STORE=array`。
- 每 Task 独立可回滚 commit（锁④）。
- 既有 `AdminPanelSmokeTest` 自动扫描 Filament 资源页，已覆盖 `business-logs`/`logging`/`admin-notifications` 渲染 → 本批无需新增行为锁（锁①由既有套件承担）。

## Review Focus

- Filament `BusinessLogResource`/`LoggingResource`/`AdminNotificationResource` 仍渲染（AdminPanelSmokeTest）。
- `helpers.php` 的 `LogService`/`BusinessLog` 引用解析正常。
- `CrossSell\Order\Order` / `CrossSell\Warehouse\Inventory` 派发 `OrderStatusChanged`/`LowStockDetected` 的 `use` 同步。
- 旧命名空间 `Domains\Logging\*` / `Domains\Notification\*` 代码零残留（grep）。

---

### Task 1: 折叠 Logging 进 Base（命名空间移动）

**Files:**
- Move `Enums/LogLevel` → `app/Modules/Base/Domain/LogLevel.php`
- Move `Models/{BusinessLog,RequestLog}` → `app/Modules/Base/Infrastructure/`
- Move `Services/LogService` + `Facades/Log` → `app/Modules/Base/Application/`
- Modify（仅 `use` 更新）: `app/Filament/Admin/Resources/{BusinessLogResource,LoggingResource}.php`、`app/Modules/helpers.php`

**Interfaces:** Consumes: 无。 Produces: `App\Modules\Base\{Application\Log,Application\LogService,Domain\LogLevel,Infrastructure\BusinessLog,Infrastructure\RequestLog}`。

- [ ] **Step 1: git mv + 命名空间替换**

```bash
mkdir -p app/Modules/Base/{Application,Domain,Infrastructure}
# Domains\Logging\Enums\   → Base\Domain\
# Domains\Logging\Models\  → Base\Infrastructure\
# Domains\Logging\Services\→ Base\Application\
# Domains\Logging\Facades\ → Base\Application\
```

- [ ] **Step 2: 更新外部引用**（`use` 同步，perl 全仓）

- [ ] **Step 3: 全量门禁**

Run: `docker exec -e APP_ENV=testing -e DB_DATABASE=lafidemo_test -e CACHE_STORE=array lafi-php-dev composer run test` 与 `composer run analyse -- --memory-limit=512M --debug` 与 `composer run style`
Expected: 全绿（62 passed 基线不减）、`[OK]`、`PASS`

- [ ] **Step 4: 旧命名空间零残留**

Run: `grep -rnF 'Domains\Logging' app routes database config resources tests`
Expected: 无输出

- [ ] **Step 5: Commit**

```bash
git add -A app/Modules/Base app/Modules/Domains/Logging app/Filament app/Modules/helpers.php
git commit -m "refactor(phase2): 折叠 Domains\Logging 进 Base（#17 定案）
纯命名空间/移动（逻辑不动）：Enums→Domain、Models→Infrastructure、
Services+Facades→Application。BusinessLogResource/LoggingResource/
helpers.php use 同步。无迁移依赖。"
```

---

### Task 2: 折叠 Notification 为独立模块（命名空间移动）

**Files:**
- Move `Models/AdminNotification` → `app/Modules/Notification/Infrastructure/AdminNotification.php`
- Move `Events/{LowStockDetected,OrderStatusChanged}` → `app/Modules/Notification/Application/`
- Move `Listeners/{SendLowStockNotification,SendOrderStatusNotification}` → `app/Modules/Notification/Application/`
- Modify（仅 `use` 更新）: `app/Filament/Admin/Resources/AdminNotificationResource.php`、`app/Modules/CrossSell/Order/Models/Order.php`、`app/Modules/CrossSell/Warehouse/Models/Inventory.php`

**Interfaces:** Consumes: 无。 Produces: `App\Modules\Notification\{Infrastructure\AdminNotification, Application\{LowStockDetected,OrderStatusChanged,SendLowStockNotification,SendOrderStatusNotification}}`。

- [ ] **Step 1: git mv + 命名空间替换**

```bash
mkdir -p app/Modules/Notification/{Infrastructure,Application}
# Domains\Notification\Models\   → Notification\Infrastructure\
# Domains\Notification\Events\   → Notification\Application\
# Domains\Notification\Listeners\→ Notification\Application\
```

- [ ] **Step 2: 更新外部引用**（`use` 同步，perl 全仓）

- [ ] **Step 3: 全量门禁**

Run: 同 Task 1 Step 3。Expected: 全绿（62 passed 基线不减）、`[OK]`、`PASS`

- [ ] **Step 4: 旧命名空间零残留**

Run: `grep -rnF 'Domains\Notification' app routes database config resources tests`
Expected: 无输出

- [ ] **Step 5: Commit**

```bash
git add -A app/Modules/Notification app/Modules/Domains/Notification app/Filament app/Modules/CrossSell
git commit -m "refactor(phase2): 折叠 Domains\Notification 为独立四层域模块 app/Modules/Notification
纯命名空间/移动（逻辑不动）：Models→Infrastructure、Events+Listeners→Application。
AdminNotificationResource 与 CrossSell Order/Inventory 事件派发 use 同步。
无迁移依赖。"
```

---

### Task 3: 空库安装验证 + 收尾

**Files:** 无（仅验证）

- [ ] **Step 1: 空库安装 + 种子**

Run: `docker exec -e APP_ENV=testing -e DB_DATABASE=lafidemo_test -e CACHE_STORE=array lafi-php-dev php artisan migrate:fresh --seed --force`
Expected: 成功（表结构零变化）

- [ ] **Step 2: 全量门禁**

Run: 同 Task 1 Step 3。Expected: 全绿（62 passed 基线不减）

- [ ] **Step 3: 无未提交改动**

Run: `git status --short`
Expected: 无代码改动

---

## 备注

- **Logging 归 Base 的裁定**：#17 已把 Logging 折叠进 `Base`（含 `Base\Application\Log` Facade 解析同层 `LogService`）。#17 遗留问题 = 保留 `Domains\Logging` 原副本未删（本会话已单独立 PR #25 删除无引用的 `Base` 孤岛）。本 Task 把**活跃** `Domains\Logging` 移入 `Base` 并删源，完成折叠；3 处外部引用（BusinessLogResource/LoggingResource/helpers.php）重指向 `Base`。
- **Notification 独立模块裁定**：spec §4 把 `Notification` 列为主域模块（非自包含，事件负载携带 `CrossSell` 模型 + 监听器引用 `Auth\Admin`/`Domains\Catalog\Product`）。事件/监听器放 `Application`（避免 Domain→Infrastructure 倒置）。
- **Deferred 发现（本批不处理）**：`SendLowStockNotification`/`SendOrderStatusNotification` **全仓零注册**（无 `#[Listen]`、无 EventServiceProvider、无 bootstrap 事件发现）——是死代码（从未被绑定为事件监听器）。按锁④本批仅移动不删除，建议后续单独 PR 清理。事件仍照常派发（CrossSell Order/Inventory），删除监听器不影响任何可观察行为。
