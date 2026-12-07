# 救活 PR #15：MCA 行政区划导入（移植到收敛后代码）实施计划

> **Goal:** 把 2026-11-22 建的 `feat/address-import-mca-gn`（6 commit，+1080/-37）移植到收敛后的 main。原分支基于折叠前旧结构，需：①Address 三文件移到新四层命名空间；②`AddressService` 合并（importAddresses 加 replace 参数 + 新增 mergeAddresses/replaceImport/mergeImport）；③3 个新迁移 + config；④补行为测试 + 门禁。

## 原分支内容（9 文件）

| 原路径（Domains 旧结构） | 目标路径（收敛后） |
|---|---|
| `app/Console/Commands/ImportAddressesCommand.php`（新增） | 同路径（`app/Console/Commands/`） |
| `app/Modules/Domains/Address/Services/AddressImportService.php` | `app/Modules/Address/Application/AddressImportService.php` |
| `app/Modules/Domains/Address/Services/AddressService.php`（改动） | `app/Modules/Address/Application/AddressService.php`（合并） |
| `app/Modules/Domains/Address/Models/AddressImportLog.php` | `app/Modules/Address/Infrastructure/AddressImportLog.php` |
| `app/Modules/Domains/Address/Models/AddressRawRecord.php` | `app/Modules/Address/Infrastructure/AddressRawRecord.php` |
| `database/migrations/2026_07_24_000001_create_address_import_logs_table.php` | 同路径（新增，允许） |
| `database/migrations/2026_07_24_000002_add_drill_fields_to_address_import_logs_table.php` | 同路径 |
| `database/migrations/2026_07_24_000003_create_address_raw_records_table.php` | 同路径 |
| `config/services.php`（加 ADDRESS_MCA_VERIFY） | 同路径（合并） |

## 命名空间映射（关键）

- `App\Modules\Domains\Address\Enums\AddressLevel` → `App\Modules\Address\Domain\AddressLevel`
- `App\Modules\Domains\Address\Models\AddressImportLog` → `App\Modules\Address\Infrastructure\AddressImportLog`
- `App\Modules\Domains\Address\Models\AddressRawRecord` → `App\Modules\Address\Infrastructure\AddressRawRecord`
- `App\Modules\Domains\Address\Services\AddressImportService` → `App\Modules\Address\Application\AddressImportService`
- `App\Modules\Domains\Address\Services\AddressService` → `App\Modules\Address\Application\AddressService`

`AddressService` 的 `use App\Modules\Domains\Address\Support\CanonicalCode` 在 main 已是 `App\Modules\Address\Domain\CanonicalCode`（#37），无需再改。

## 门禁

- `composer run ci`（audit+style+analyse+test）绿；行为测试原样绿（62→65 基线不降）。
- 空库 `migrate:fresh --seed` 成功（3 个新迁移含内）。
- 守卫：Address 属四层模块，新增 `Address\Application\AddressImportService` 引用自身 `Address\Infrastructure\{AddressImportLog,AddressRawRecord}` 为**本模块内部**引用，不违规。

## 测试补强

- 新增 `tests/Feature/Modules/Address/AddressImportMergeTest.php`：锁 `mergeAddresses` 的**增量语义**（新增/更新/跳过三类 + 父级先于子级解析 parent_id）。这是原 PR 未覆盖、且是新逻辑中最易错的部分。
- 现有 Address 行为测试（若有）须原样绿。

## 步骤

1. 移 3 个 Address 文件 + 修命名空间
2. `AddressService` 合并（4 方法）
3. `ImportAddressesCommand` 移植
4. 3 个迁移 + config 合并
5. 行为测试 + 门禁 + 空库安装
6. 推送 + 新 PR（原 #15 关闭）

---

## 执行结果（新 PR 已提）

| 步骤 | 结果 |
|---|---|
| 1 移文件+命名空间 | ✅ 3 文件移到 `Address/{Application,Infrastructure}`；命名空间零残留 |
| 2 AddressService 合并 | ✅ `importAddresses` 加 `replace` 参数（默认 true=旧语义）、新增 `mergeAddresses`、重构 `replaceImport`、新增 `mergeImport` |
| 3 命令移植 | ✅ `ImportAddressesCommand` 落 `app/Console/Commands/`，use 已重指 |
| 4 迁移+config | ✅ 3 个新迁移（`2026_07_24_00000{1,2,3}`，main 无时间戳冲突）；`config/services.php` 加 `mca_*` 键 |
| 5 行为测试+门禁 | ✅ `AddressMergeTest` 锁增量语义（新增/更新/跳过 + 父先于子）；**67 passed / 252 assertions**；空库 `migrate:fresh --seed` 含 3 新迁移成功 |
| 6 新 PR | ✅ 原 #15 已关闭，新分支 `feat/address-import-mca-gn` 基于当前 main 重提 |

**命名空间映射**：`Domains\Address\{Enums,Models,Services}` → `Address\{Domain,Infrastructure,Application}`；`CanonicalCode` 用 main 的 `Address\Domain\CanonicalCode`（#37），无需改。
