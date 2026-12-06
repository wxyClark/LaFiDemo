# ADR-0002 模块布局对齐：域模块分层标准与遗留扁平模块收敛

> 状态：**Accepted**
> 起草：2026-11-28（规范一致性评审）
> 决策人 / 批准日期：wxyClark（项目负责人）/ 2026-11-28（按项目持续指令批准）

## 背景

ADR-0001 §a 固定模块集合为 Tenancy、Catalog、Inventory、Cart、Checkout、Order、Payment、Promotion、Store、Distribution + Shared，并要求模块代码落在 `app/Modules/<Domain>/`。但评审发现 **`app/Modules/` 下实际并存两套结构**，ADR-0001 未覆盖其中一套：

1. **ADR 合规四层模块**：`Tenancy/`、`Catalog/`、`Inventory/`（`Domain/ Application/ Infrastructure/ Http/`，见 `docs/architecture/architecture.md:57`）。
2. **遗留扁平模块**：`Domains/`（15 个子域：Address、AfterSale、ApiTesting、Auth、Base、Cart、Catalog、Fulfillment、Logging、Notification、Order、Payment、User、Xinfutong，共 132 个 PHP 文件）、`CrossSell/`（7 个子域，38 个文件），采用 `Services/ Models/ Enums/ Database/ Http/ Repositories/` 扁平布局，**无 Domain/Application/Infrastructure/Http 分层**。
3. **共享基础设施**：规范（`docs/rules/application-flow-and-data-access.md:39`、ADR-0001 §f）要求 Shared Kernel 位于 `app/Modules/Shared/`，实际为 `app/Modules/Infrastructure/`（`Services/BaseService`、`Repositories/Eloquent/BaseRepository`、`Filament/Concerns/HasResourcePermission`、`Support/Traits/ApiResponse`），**无 `app/Modules/Shared/` 目录**。
4. **非域支撑模块**：`Dev/`（18 个文件，开发辅助）、`Exports/`（`QueryExport`，1 文件）、`Jobs/`（`ExportDataJob`，1 文件）未在 ADR-0001 清单内。

同时，Git 历史显示项目**正在向模块化收敛**（`refactor/converge-module-architecture` 系列：折叠共享模型、地址栈、旧鉴权与用户服务进入各自域）。本 ADR 需在收敛继续前固化：新模块的标准分层、遗留扁平模块的过渡规则、共享基础设施的命名与位置、非域支撑模块的定位，避免文档与实际继续脱节。

## 决策驱动因素

- 与 ADR-0001 §a–h、`docs/rules/coding-standards.md`「模块化单体」保持一致，消除文档与代码的双轨。
- 四层分层使模块边界可被静态检查与 code review 显式判定；扁平布局无法表达领域规则与持久化边界。
- 现有收敛工作（折叠进域）已确立方向：**统一到四层域模块**，遗留扁平模块为过渡态。
- 单仓库模块化单体原则不变（AGENTS.md:9），不引入模块独立打包工具。

## 备选方案

### 方案 A：承认双轨并存（保留现状 + 分别立规）

保留 `Domains/`、`CrossSell/` 扁平布局作为合法结构，另为四层模块立规，两套规范并行。

- **收益**：零迁移成本，改文档即可。
- **代价**：规范永远双轨，边界判定成本高；与 ADR-0001 冲突（§a 清单不含 Domains/CrossSell）；无法兑现「目录即边界」，收敛工作半途而废。

### 方案 B：统一为四层域模块，遗留扁平模块列为「过渡期」（推荐）

以四层 `Domain/ Application/ Infrastructure/ Http/` 为**唯一**标准；把 `Domains/*`、`CrossSell/*` 定义为**遗留扁平域模块**，允许在过渡期内保留扁平布局，但新增/扩展业务逻辑应落入四层域模块，并在后续按域逐步折叠（继续现有收敛方向）。

- **收益**：与 ADR-0001、现有收敛方向一致；规范单一标准；`Domains/` 不再是无主容器。
- **代价**：需要一个明确的收敛清单与负责人；过渡期内两类模块并存需在评审中说明。

**结论**：选 B。与 ADR-0001 及既有收敛工作方向一致，无需推翻已批准决策；把「现状容器」纳入规范并给出收敛路径，成本最低且可演进。

## 拟议决策

在 ADR-0001 基础上，按 B 固化以下规则（冲突处以 rules/ADR-0001 为准）：

a. **四层域模块为唯一新标准**：`app/Modules/<Domain>/` 内按复杂度采用 `Domain/ Application/ Infrastructure/ Http/`；实体与值对象在 `Domain/`，用例与 Policy 在 `Application/`，Eloquent 模型与持久化/队列适配在 `Infrastructure/`，入口在 `Http/`；简单模块可省略 Domain 层，不得机械四层（ADR-0001 §b）。新业务模块、以及现有域模块的扩展，一律遵循本分层。

b. **遗留扁平域模块**：`app/Modules/Domains/<SubDomain>/`、`app/Modules/CrossSell/<SubDomain>/` 定义为**遗留扁平布局**（`Services/ Models/ Enums/ Database/ Http/ Repositories/`），属过渡态，**不新增此类扁平子域**；其内部继续允许扁平布局直到该子域被折叠为四层域模块。折叠以「一次一个子域、可回滚、有测试」为原则，形成收敛清单（见下）。

c. **共享基础设施位置与命名**：`app/Modules/Infrastructure/` 即规范所称 Shared Kernel 的实际位置；修订 `docs/rules/application-flow-and-data-access.md:39` 与 ADR-0001 §f 的 `app/Modules/Shared/` 为 `app/Modules/Infrastructure/`（或后续将 `Infrastructure/` 更名 `Shared/`，二者择一，避免再产生双命名）。`Infrastructure/` 不得依赖任何业务模块，不得成为业务逻辑杂物箱；仅放跨模块稳定基础原语（Money/Clock/ID/通用结果类型/基础 Repository/通用 Trait）。

d. **非域支撑模块**：`app/Modules/Dev/`（仅开发/调试辅助，不得进入生产路径）、`app/Modules/Exports/`（导出行映射/流式输出）、`app/Modules/Jobs/`（跨模块复用的队列 Job 适配）为**支撑模块**；其职责见目录注释，复用方式与业务模块一致：经公开接口调用，不直取对方内部实现。

e. **跨模块边界**（沿用 ADR-0001 §e，覆盖扁平模块）：任何模块（含 Domains/CrossSell 子域、Filament、Provider、Job）不得 `use` 其他模块 `Infrastructure/`（或 `Models/`）下的类；只能调用目标模块公开 `Application/` 用例或只读查询接口。`Domains/*` 子域之间、`CrossSell/*` 子域之间同样遵守，视同独立模块。

f. **收敛清单**：记录在 `docs/adr/0002-convergence.md`（或本 ADR 附注）——列出待折叠的扁平子域、负责人、优先级与完成判据；`Domains/Base`、`Domains/Logging` 与 `Domains/Base/Logging` 的重复日志栈（两套近似 `LogService`/`LogLevel`/`Log`）应合并，避免双轨日志。

## 后果 / 风险

- **正面**：规范单一标准；边界可静态判定；现有收敛方向有明确依据；`Domains/`/`CrossSell/` 不再是文档外的无主结构。
- **风险 / 代价**：过渡期两类模块并存，评审需说明模块类型；折叠需逐个子域投入与测试；`Infrastructure/` 若继续被业务代码直取（当前 13 处，见验证方式），跨模块兜底测试会失败，需同步整改或白名单。
- **回滚方式**：本 ADR 为文档级决策，回滚即恢复原文档，无代码/数据迁移。

## 数据迁移与回滚

不涉及数据库结构变更。扁平子域折叠为四层时，若移动 Eloquent 模型/迁移，按 `docs/rules/delivery-and-operations.md` §3 expand-and-contract 处理，迁移仍在 `database/migrations/` 单目录（ADR-0001 §d）。

## 验证方式

1. 新增/扩展模块落于四层结构，符合 a；
2. `tests/Architecture/` 架构测试（ADR-0001 §e 兜底）断言：非本模块代码不得 `use` 其他模块 `Infrastructure/`（或扁平模块 `Models/`）下的类；
3. 当前已知 13 处直取（`app/Filament/Tenant/Resources/*`、`app/Providers/AppServiceProvider.php` 等）经整改或按明确理由白名单后，架构测试通过；
4. `composer run analyse`、`composer run test` 通过（CI 的 MySQL 引擎）。

## 复核触发条件

- 收敛清单完成或某扁平子域被折叠；
- `Infrastructure/` 与 `Shared/` 命名最终确定；
- 静态检查工具能表达 e 的依赖规则、需要更强隔离时。

## 决策人 / 日期

wxyClark（项目负责人）/ 2026-11-28 批准（按项目持续指令；复核触发条件见上节）。

## 与既有规则的关系

- 与 ADR-0001（Approved）无冲突，是其 §a/§f 的**现状澄清与扩展**；本 ADR 通过后，以 rules/ADR-0001 为准并更新本 ADR。
- 与 `docs/rules/application-flow-and-data-access.md:39`（Shared 路径）、`docs/rules/coding-standards.md`「模块化单体」对齐。
- 与 AGENTS.md 冲突顺序一致（安全/法律 > AGENTS.md > 技术专项规则 > 模块既有约定）。

## 实现附注（评审落地，2026-11-28）

- 现有扁平子域清单：`Domains/{Address, AfterSale, ApiTesting, Auth, Base, Cart, Catalog, Fulfillment, Logging, Notification, Order, Payment, User, Xinfutong}`；`CrossSell/{AfterSale, Fulfillment, Order, Payment, Product, Tenant, Warehouse}`。
- 支撑模块文件数（评审时点）：`Dev/` 18、`Exports/` 1、`Jobs/` 1、`Infrastructure/` 5、`Tenancy/` 10、`Catalog/` 7、`Inventory/` 10。
- 迁移命名偏差（ADR-0001 §d）：`0002_...`~`0007_...` 采用模块序前缀，中后段回退为 Laravel 日期前缀（如 `2026_05_01_create_customers_table.php`）。已部署迁移**不重命名**（改文件名破坏回滚历史），后续新增业务表迁移恢复模块序前缀；历史日期前缀迁移作为已接受偏差留档。
- 跨模块直取 Infrastructure 现状（评审时点 4 文件 / 6 处 use）：`app/Filament/Tenant/Resources/{StockLedgerResource,StockResource,VariantResource}.php`、`app/Providers/AppServiceProvider.php`（直取 Inventory/Catalog 的 Infrastructure 模型）；已在 `tests/Architecture/CrossModuleDependencyTest.php` 白名单记录，随收敛整改移除。
