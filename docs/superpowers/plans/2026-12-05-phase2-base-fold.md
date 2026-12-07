# 阶段 2 Base 子域折叠实施计划

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 把扁平 `Domains\Base`（含 Logging 子结构）折叠为四层域模块 `app/Modules/Base/`，纯命名空间/移动、逻辑不动（ADR-0002 §4 阶段 2）。

**Architecture:** `Logging\Models`→`Infrastructure`、`Logging\Database\Factories`→`Infrastructure\Factories`、`Logging\Services`→`Application`、`Logging\Facades\Log`→`Application`（与 LogService 同层，避免 Infrastructure→Application 倒置）、`Logging\Enums`→`Domain`。**逻辑不动**（锁④），仅改命名空间与 `use`。

**Tech Stack:** PHP 8.4 / Laravel 13 / Filament 5 / Pest 4 / MySQL 8.4（Docker 测试库）。

**Spec:** `docs/superpowers/specs/2026-12-05-phase2-crosssell-ownership-design.md`（§6.4 / §7.2 自包含子域）

## Global Constraints

- 折叠 = 纯命名空间/移动，**逻辑不动**；不新增/删除迁移（冻结）、不改表结构/契约（锁③）。
- 验收用 Docker `lafi-php-dev` + 测试库 `lafidemo_test`（**不触开发库**），测试须 `-e CACHE_STORE=array`。
- 每 Task 独立可回滚 commit（锁④）；行为锁已由 AdminPanel 冒烟 + Filament 资源查询测试覆盖。
- 迁移冻结：`2026_07_23_create_admin_audit_logs` 仅以 **docblock 注释**引用 AdminAuditLog（无 use），**不编辑迁移**；注释残留记 deferred。

## Review Focus

- 折叠后 7 个 Filament 资源（AuditLog/Customer/Order/Product × Create/Edit）仍渲染。
- Facade `Log` 与 LogService 同放 Application（同层）。
- 旧命名空间 `App\Modules\Domains\Base\*` 除冻结迁移注释外零残留（grep 排除迁移）。

---

### Task 1: 折叠 Base 为四层模块（命名空间移动）

**Files:**
- Move `Logging/Models/{AdminAuditLog,BusinessLog,RequestLog}` → `Infrastructure/`
- Move `Logging/Database/Factories/{BusinessLog,RequestLog}Factory` → `Infrastructure/Factories/`
- Move `Logging/Services/LogService` → `Application/`；`Logging/Facades/Log` → `Application/`
- Move `Logging/Enums/LogLevel` → `Domain/`
- Modify（仅 `use`/docblock 更新）: 7 Filament 资源（AuditLog/Customer×2/Order×2/Product×2）

**Interfaces:**
- Consumes: 无
- Produces: `App\Modules\Base\{Infrastructure\*,Application\*,Domain\*}`

- [ ] **Step 1: git mv + 更新命名空间**

```bash
mkdir -p app/Modules/Base/{Infrastructure/Factories,Application,Domain}
# Logging\Models → Infrastructure；Logging\Database\Factories → Infrastructure/Factories
# Logging\Services → Application；Logging\Facades → Application；Logging\Enums → Domain
# 命名空间替换（perl，用 \\ 匹配字面反斜杠）：
#   Domains\Base\Logging\Models\             → Base\Infrastructure\
#   Domains\Base\Logging\Database\Factories\ → Base\Infrastructure\Factories\
#   Domains\Base\Logging\Services\           → Base\Application\
#   Domains\Base\Logging\Facades\            → Base\Application\
#   Domains\Base\Logging\Enums\              → Base\Domain\
# （moved 文件内 docblock \App\Modules\Domains\Base\Logging\Models\ 同步替换）
```

- [ ] **Step 2: 更新外部引用（7 Filament 资源）**

`*Resource.php` 中 `App\Modules\Domains\Base\Logging\Models\AdminAuditLog` → `App\Modules\Base\Infrastructure\AdminAuditLog`（仅 `use` 行）。

- [ ] **Step 3: 运行行为锁测试（折叠后原样绿）**

Run: `docker exec -e APP_ENV=testing -e DB_DATABASE=lafidemo_test -e CACHE_STORE=array lafi-php-dev composer run test -- tests/Feature/Filament/AdminPanelSmokeTest.php`
Expected: 全部通过（行为未变）

- [ ] **Step 4: 全量门禁**

Run: `docker exec -e APP_ENV=testing -e DB_DATABASE=lafidemo_test -e CACHE_STORE=array lafi-php-dev composer run test` 与 `composer run analyse -- --memory-limit=512M --debug` 与 `composer run style`
Expected: 全绿（58 passed 基线不减）、`[OK] No errors`、`PASS`

- [ ] **Step 5: 确认旧命名空间零残留（排除冻结迁移）**

Run: `grep -rn 'Domains\\Base' app routes database config resources tests | grep -v '2026_07_23_000001_create_admin_audit_logs_table.php'`
Expected: 无输出

- [ ] **Step 6: Commit**

```bash
git add -A app/Modules/Base app/Modules/Domains/Base app/Filament/Admin/Resources
git commit -m "refactor(phase2): 折叠 Domains\\Base 为四层域模块 app/Modules/Base

纯命名空间/移动（逻辑不动）：Logging\\Models→Infrastructure、
Logging\\Database\\Factories→Infrastructure\\Factories、Logging\\Services→
Application、Logging\\Facades→Application（与 LogService 同层）、
Logging\\Enums→Domain。7 个 Filament 资源 use 同步更新。
冻结迁移仅注释引用，不编辑；注释残留记 deferred。"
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

- `Domains\Base` 折叠后，其余自包含子域（Logging）已并入；后续子域（Auth/User/Catalog/Cart/Order/Payment/AfterSale/Fulfillment/CrossSell）各为独立计划。
- Facade 放 Application 的裁定：Facade 解析 LogService（Application）；放 Infrastructure 会造成 Infrastructure→Application 倒置。

---

## 执行结果（PR #17，已合并）

Base 折叠为 `app/Modules/Base/`（四层，含 Logging 子结构的 `Infrastructure`/`Application`/`Domain` 拆分）。纯命名空间/移动，无逻辑变化。门禁 62 passed / 227 assertions、PHPStan `[OK]`、Pint `PASS`。

**后续**：Base 内无引用日志孤岛在 PR #25 单独清理；Logging 归属裁定（跨切面基础设施，Facade+服务同放 `Base\Application`）见 PR #26。
