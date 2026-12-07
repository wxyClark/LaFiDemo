# 阶段 2 子步骤 0（清理死/重复代码）实施计划

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** 删除阶段 2 侦察确认的死/重复代码（`CrossSell\Payment`、`CrossSell\AfterSale` 重复模型，`ViewAddressDetail` 死页面），为折叠扫清障碍。

**Architecture:** 纯删除已确认零引用的死代码。无表结构/契约变化（锁③）。删除前逐一 grep 确认零引用，删除后全量套件 + PHPStan + Pint 绿。

**Tech Stack:** PHP 8.4 / Laravel 13 / Filament 5 / Pest 4 / MySQL 8.4（Docker 测试库）。

**Spec:** `docs/superpowers/specs/2026-12-05-phase2-crosssell-ownership-design.md`（§5 方案 A / §6.2 清理子步骤）

## Global Constraints

- 删除前必须确认目标类在 `app/`、`database/`、`routes/`、`config/`、`resources/` 中**零引用**（排除自身文件与 vendor/node_modules）。
- 表结构零变化；不新增/删除迁移；不触碰 `.env`、密钥。
- 验收用 Docker `lafi-php-dev` 容器 + 测试库 `lafidemo_test`（**不触开发库 `lafidemo_dev`**）。
- 每子步骤独立可回滚 commit（锁④）。

## Review Focus

- 是否有遗漏引用藏在 `config/`、`database/seeders/`、`database/factories/`、`routes/`——删除后全量套件（含迁移/Seeder）绿即证明无遗漏；若绿则无遗漏，不绿则回滚。
- 删除后是否留下孤立命名空间目录（`app/Modules/CrossSell/Payment/`、`AfterSale/`）——应在同一 commit 内移除空目录，避免后续阶段误以为仍有效。

---

### Task 1: 删除 CrossSell\Payment 与 CrossSell\AfterSale 死模型

**Files:**
- Delete: `app/Modules/CrossSell/Payment/Models/PaymentRecord.php`, `app/Modules/CrossSell/Payment/Models/Wallet.php`
- Delete: `app/Modules/CrossSell/AfterSale/Models/AfterSale.php`
- (空目录 `app/Modules/CrossSell/Payment/`、`app/Modules/CrossSell/AfterSale/` 一并移除)

**Interfaces:**
- Consumes: 无（零引用已确认）
- Produces: 无

- [ ] **Step 1: 确认零引用**

Run: `grep -rnE 'CrossSell\\\\(Payment|AfterSale)\\\\Models' app database routes config resources | grep -v 'app/Modules/CrossSell/(Payment|AfterSale)/'`
Expected: 无输出（零引用）

- [ ] **Step 2: 删除文件与空目录**

```bash
git rm app/Modules/CrossSell/Payment/Models/PaymentRecord.php \
       app/Modules/CrossSell/Payment/Models/Wallet.php \
       app/Modules/CrossSell/AfterSale/Models/AfterSale.php
rmdir app/Modules/CrossSell/Payment/Models app/Modules/CrossSell/Payment \
     app/Modules/CrossSell/AfterSale/Models app/Modules/CrossSell/AfterSale 2>/dev/null || true
```

- [ ] **Step 3: 全量测试绿（证明无遗漏引用）**

Run: `docker exec -e APP_ENV=testing -e DB_DATABASE=lafidemo_test lafi-php-dev composer run test`
Expected: 全部通过（现基线 55 passed / 204 assertions，不允许减少）

- [ ] **Step 4: 静态检查**

Run: `docker exec lafi-php-dev composer run analyse -- --memory-limit=512M --debug` 与 `composer run style`
Expected: `[OK] No errors` 与 `PASS`

- [ ] **Step 5: Commit**

```bash
git add -A app/Modules/CrossSell/Payment app/Modules/CrossSell/AfterSale
git commit -m "chore(phase2): 删除 CrossSell\\Payment / CrossSell\\AfterSale 死重复模型

侦察确认：二者与 Domains\\Payment / Domains\\AfterSale 指向同一表
(payment_records / wallets / after_sales)，且全仓库零外部引用，属死代码。
纯删除，无表结构/契约变化（锁③）。"
```

---

### Task 2: 删除 ViewAddressDetail 死页面

**Files:**
- Delete: `app/Filament/Admin/Pages/ViewAddressDetail.php`

**Interfaces:**
- Consumes: 无
- Produces: 无

- [ ] **Step 1: 确认零引用**

Run: `grep -rn 'ViewAddressDetail' app database routes config resources | grep -v 'app/Filament/Admin/Pages/ViewAddressDetail.php'`
Expected: 无输出（零引用）

- [ ] **Step 2: 删除文件**

```bash
git rm app/Filament/Admin/Pages/ViewAddressDetail.php
```

- [ ] **Step 3: 全量测试绿**

Run: `docker exec -e APP_ENV=testing -e DB_DATABASE=lafidemo_test lafi-php-dev composer run test`
Expected: 全部通过（与 Task 1 后基线一致，不允许减少）

- [ ] **Step 4: 静态检查**

Run: `docker exec lafi-php-dev composer run analyse -- --memory-limit=512M --debug` 与 `composer run style`
Expected: `[OK] No errors` 与 `PASS`

- [ ] **Step 5: Commit**

```bash
git add -A app/Filament/Admin/Pages/ViewAddressDetail.php
git commit -m "chore(phase2): 删除 ViewAddressDetail 死页面

视图 filament.pages.address-detail 不存在、未注册进 AdminPanelProvider
(仅 ViewAddressList 注册)、不在导航，属死代码。纯删除。"
```

---

## 备注

- 阶段 2 后续子域折叠（Address/ApiTesting/Xinfutong/Base/Logging/Auth/User/Catalog/Cart/Order/Payment/AfterSale/Fulfillment/CrossSell）各为**独立计划**（逐子域、可回滚），待本清理计划合并后再逐一编写。

---

## 执行结果（PR #20，已合并）

删除 `CrossSell\Payment`、`CrossSell\AfterSale` 死模型与 `ViewAddressDetail` 死页面，为折叠扫清障碍。门禁 62 passed / 227 assertions、PHPStan `[OK]`、Pint `PASS`。
