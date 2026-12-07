# 阶段 2 Xinfutong 子域折叠实施计划

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 把扁平 `Domains\Xinfutong` 折叠为四层域模块 `app/Modules/Xinfutong/`，纯命名空间/移动、逻辑不动（ADR-0002 §4 阶段 2）。

**Architecture:** `Models`→`Infrastructure`、`Services`→`Application`、`Enums`→`Domain`、`Database\Factories`→`Infrastructure\Factories`、`Contracts`→`Application`（由 Application 服务实现且引用 Infrastructure 模型，放 Application 避免 Domain→Infrastructure 倒置）。**逻辑不动**（锁④），仅改命名空间与 `use`。无迁移/路由依赖。

**Tech Stack:** PHP 8.4 / Laravel 13 / Filament 5 / Pest 4 / MySQL 8.4（Docker 测试库）。

**Spec:** `docs/superpowers/specs/2026-12-05-phase2-crosssell-ownership-design.md`（§6.4 / §7.2 自包含子域）

## Global Constraints

- 折叠 = 纯命名空间/移动，**逻辑不动**；不新增/删除迁移（冻结）、不改表结构/契约（锁③）。
- 验收用 Docker `lafi-php-dev` + 测试库 `lafidemo_test`（**不触开发库**），测试须 `-e CACHE_STORE=array`。
- 每 Task 独立可回滚 commit（锁④）；行为锁已由 AdminPanel 冒烟 + Filament 资源查询测试覆盖。
- 无冻结迁移依赖 → 旧命名空间可完全清零（无 deferred）。

## Review Focus

- 折叠后 4 个 Filament 资源（XinfutongAccount/Approval/Employee/SyncLog）仍渲染。
- Contracts 放 Application（服务契约，与实现同层），Domain 保持纯枚举。
- 旧命名空间 `App\Modules\Domains\Xinfutong\*` 全仓库零残留。

---

### Task 1: 折叠 Xinfutong 为四层模块（命名空间移动）

**Files:**
- Move `Models/{4}` → `Infrastructure/`；`Database/Factories/{4}` → `Infrastructure/Factories/`
- Move `Services/{5}` → `Application/`；`Contracts/{8}` → `Application/`
- Move `Enums/{3}` → `Domain/`
- Move `README.md` → `app/Modules/Xinfutong/README.md`
- Modify（仅 `use`/namespace 更新）: `app/Filament/Admin/Resources/{XinfutongAccount,XinfutongApproval,XinfutongEmployee,XinfutongSyncLog}Resource.php`

**Interfaces:**
- Consumes: 无
- Produces: `App\Modules\Xinfutong\{Infrastructure\*,Application\*,Domain\*}`

- [ ] **Step 1: git mv + 更新命名空间**

```bash
mkdir -p app/Modules/Xinfutong/{Infrastructure/Factories,Application,Domain}
# Models → Infrastructure；Database/Factories → Infrastructure/Factories
# Services → Application；Contracts → Application；Enums → Domain
# 命名空间替换（perl，用 \\ 匹配字面反斜杠）：
#   Domains\Xinfutong\Models\              → Xinfutong\Infrastructure\
#   Domains\Xinfutong\Database\Factories\  → Xinfutong\Infrastructure\Factories\
#   Domains\Xinfutong\Services\            → Xinfutong\Application\
#   Domains\Xinfutong\Contracts\           → Xinfutong\Application\
#   Domains\Xinfutong\Enums\               → Xinfutong\Domain\
```

- [ ] **Step 2: 更新外部引用（4 Filament 资源）**

`Xinfutong*Resource.php` 中 `App\Modules\Domains\Xinfutong\*` → 新命名空间（仅 `use` 行，逻辑不动）。

- [ ] **Step 3: 运行行为锁测试（折叠后原样绿）**

Run: `docker exec -e APP_ENV=testing -e DB_DATABASE=lafidemo_test -e CACHE_STORE=array lafi-php-dev composer run test -- tests/Feature/Filament/AdminPanelSmokeTest.php`
Expected: 全部通过（行为未变）

- [ ] **Step 4: 全量门禁**

Run: `docker exec -e APP_ENV=testing -e DB_DATABASE=lafidemo_test -e CACHE_STORE=array lafi-php-dev composer run test` 与 `composer run analyse -- --memory-limit=512M --debug` 与 `composer run style`
Expected: 全绿（58 passed 基线不减）、`[OK] No errors`、`PASS`

- [ ] **Step 5: 确认旧命名空间零残留**

Run: `grep -rn 'Domains\\Xinfutong' app routes database config resources tests`
Expected: 无输出

- [ ] **Step 6: Commit**

```bash
git add -A app/Modules/Xinfutong app/Modules/Domains/Xinfutong app/Filament/Admin/Resources
git commit -m "refactor(phase2): 折叠 Domains\\Xinfutong 为四层域模块 app/Modules/Xinfutong

纯命名空间/移动（逻辑不动）：Models→Infrastructure、Database\\Factories→
Infrastructure\\Factories、Services→Application、Contracts→Application
（服务契约与实现同层）、Enums→Domain。4 个 Filament 资源 use 同步更新。
无迁移/路由依赖，旧命名空间全仓库零残留。"
```

---

### Task 2: 空库安装验证 + 收尾

**Files:** 无（仅验证）

**Interfaces:** Consumes: Task 1 产物

- [ ] **Step 1: 空库安装 + 种子**

Run: `docker exec -e APP_ENV=testing -e DB_DATABASE=lafidemo_test -e CACHE_STORE=array lafi-php-dev php artisan migrate:fresh --seed`
Expected: 成功（表结构零变化）

- [ ] **Step 2: 架构守卫 + 全量门禁**

Run: `docker exec -e APP_ENV=testing -e DB_DATABASE=lafidemo_test -e CACHE_STORE=array lafi-php-dev composer run test`
Expected: 全绿（58 passed 基线不减）

- [ ] **Step 3: Commit（如无代码改动则跳过）**

```bash
git status --short
```
Expected: 无未提交改动（Task 1 已含全部代码改动）

---

## 备注

- `Domains\Xinfutong` 折叠后，其余自包含子域（Base/Logging）与后续子域（Auth/User/Catalog/Cart/Order/Payment/AfterSale/Fulfillment/CrossSell）各为独立计划。
- Contracts 放 Application 的裁定：由 Application 服务实现且引用 Infrastructure 模型；放 Domain 会造成 Domain→Infrastructure 倒置。Domain 保持纯枚举（与 Catalog/Inventory 一致）。

---

## 执行结果（PR #16，已合并）

Xinfutong 折叠为 `app/Modules/Xinfutong/`（四层：`Infrastructure`/`Application`/`Domain`）。纯命名空间/移动，无逻辑变化。门禁 62 passed / 227 assertions、PHPStan `[OK]`、Pint `PASS`。
