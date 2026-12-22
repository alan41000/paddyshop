# Backend 工程基础实施报告

- 日期：2026-12-17
- 范围：现有 TP8 Backend 工程基础，不含商城业务。
- 结论：代码、测试入口和规范已落地；运行验收未完成。用户明确回复不需要再次验证既有 Linux 环境，因此本次未连接服务器、未执行 PHP/Composer/数据库运行命令。不能据此宣称新代码通过功能验收。

## 1. 工程审查

项目根目录不是 Git 仓库；`git -C backend rev-parse --show-toplevel` 确认 Backend 独立根为 `E:/Codex/PaddyShop V2/backend`，职责由 TP8 清单、源码和项目三仓库约束交叉确认。初始 `git status --short` 无输出，没有发现需保留的已跟踪用户改动。backend 原先没有 AGENTS、测试目录或工程规范。项目级文档、全部五份已批准决策、Rules 与实施/数据库/API/验收 Skills 已阅读；旧架构提案待评审，未当作整体批准决策。工作区未发现旧 BACKEND_IMPLEMENTATION_REPORT.md。

| 项目 | 实际证据 |
| --- | --- |
| TP8 | composer.lock 与 vendor/composer/installed.json 均为 topthink/framework v8.1.4；源码 App::VERSION 仍为 8.0.0，不以该常量判定安装版本；CLI version 命令使用 Composer InstalledVersions |
| PHP | composer.json >=8.0.0；生产锁定 think-filesystem v3.0.0 要求 ^8.2；开发锁定 symfony/var-dumper v8.2.1 要求 >=8.4.1，项目支持矩阵未批准 |
| 依赖 | TP ^8.0、ORM ^3.0\|^4.0、filesystem ^2.0\|^3.0；锁定 ORM v4.0.51、Validate v3.0.7；dev dumper ^1.0、trace ^2.0。没有新增或升级第三方包 |
| 自动加载 | app PSR-4 覆盖 Modules/Shared；extend PSR-0 原样保留 |
| 结构 | 单应用骨架 app/config/route/public/think/vendor/runtime/view/extend |
| 路由 | route/app.php facade 路由，默认还允许控制器约定路由；保留原欢迎页、think 和 hello |
| 中间件 | app/middleware.php 全局列表、BaseController 控制器中间件，原机制保留，无新增空中间件 |
| 异常 | 原 provider 已绑定 app/ExceptionHandle，原 Handle 只委托框架；现复用该入口实现映射 |
| 数据库 | 原配置只有 mysql，旧模板 DB_TYPE 与 default DB_DRIVER 不一致；现兼容回退并加入 pgsql |
| 日志 | 原 File 通道，异常可能记录原始消息；现安全 allowlist 报告并分离 error 文件，SQL 监听关闭 |
| 测试 | 无测试依赖和实际用例；上游 Travis 文件是旧发布流程，不能视为本项目测试能力 |
| Git | 原 composer.lock 被忽略，现移出 ignore，保留现有锁文件待纳入版本管理；未 git add/commit |

必须处理项：双库配置、错误响应泄漏风险、错误日志敏感信息、锁文件可复现管理、测试入口与规范缺失，均已在本次授权内处理。PHP 声明与锁定依赖不一致已记录，需版本决策后解决，未擅自降级/提高下限。

建议项：正式 PHPUnit、PSR-12 检查器、静态分析、CI、迁移工具，需后续按支持矩阵与需求批准。暂不处理项：正常工作的 TP8 核心/容器/路由基础、旧示例成功输出、未使用的业务分层和部署环境。旧 Travis 暂保留并明确禁止作为本项目发布入口。

## 2. 实际架构与模块依赖

实际目录和依赖详见 [BACKEND_ARCHITECTURE](BACKEND_ARCHITECTURE.md)。新增 Modules/README 而非商城模块；Shared 仅含 HTTP 响应工厂和无框架依赖的业务失败载体。复用已有 app PSR-4，不增加重复映射或模块加载器。

未来模块按需分层：Presentation → Application → Domain；Infrastructure 实现真实必要的契约并在组合入口接线；Domain 不依赖框架/HTTP/数据库，禁止跨模块内部引用和循环依赖。不预建 Repository、Entity、Value Object、空接口或四层占位目录。测试 fixture 使用临时 Composer 前缀指向 tests，覆盖命名空间与全限定类路由的准备，不创建生产模块。

## 3. Controller 与验证

原 BaseController 保留，Controller 仅白名单收参、验证、调用用例、响应映射。规则放 Presentation 验证器或简单规则数组，复用 TP8 scene；必填、类型、长度、格式与范围显式定义，验证后显式类型转换，业务层继续维护不变量。ValidateException 统一 422，不回显任意输入/验证原文。测试通过 BaseController 子类执行验证成功及数组输入失败；尚未运行。

## 4. API 与异常

API_STANDARDS 记录本阶段 Backend 内部候选结构：成功 code/message/data，失败增加 error_id；分页为 items/pagination。它不是 Web/Admin 已采用的合同，最终 API 风格、版本和认证均未确定。

GET /health 为存活检查，不依赖数据库。原成功路由保留；所有由应用 Handle 渲染的异常现在统一 JSON（含原 HTML 失败和 debug），这是可见错误行为变更。业务失败 409、验证 422、未认证 401、权限 403、资源 404、数据库/未知错误 500；保留 HTTP 状态与头及 HttpResponseException 明确响应。无认证授权实现。Web/Admin 未检查和修改，不承诺消费者兼容。

## 5. 日志与配置

错误报告只保存 error_id、事件、异常类、源码位置，不记录异常原文/SQL/堆栈/请求数据；客户端永不返回路径与技术细节。错误日志沿 TP8 File 通道并由 HTTP end 刷盘。详细约束见 EXCEPTION_AND_LOGGING；本次没有实现审计或全局自由文本脱敏器。

.env.example 为主模板，.example.env 同步保留；APP_DEBUG=false。配置仅经 TP8 env → config，业务代码不读环境文件。DB_DRIVER 支持 mysql/pgsql，旧 DB_TYPE 兼容回退；切换时同步端口/编码/凭据。系统环境遵循当前 TP8 PHP_ 前缀机制。原时区和时间戳默认值保留，不作为全局批准策略。

## 6. MySQL 与 PostgreSQL

| 验证项 | MySQL | PostgreSQL |
| --- | --- | --- |
| 服务/版本 | 用户提供已安装 MySQL 8.4.4；本次未连接确认 | 部署未确认 |
| 配置与 ORM 驱动 | 静态检查配置存在 | 静态检查 pgsql 配置及现有 ORM Pgsql 驱动存在 |
| 真实连接/CRUD | 未执行新脚本，不记通过 | 待验证 |
| 查询/分页/唯一约束/事务 | 入口已准备，未实跑 | 同一入口待真实服务验证 |
| 临时 schema up/down | 入口已准备，未实跑 | 待验证 |
| 正式 Migration | 无业务迁移，运行器未选型，未验证 | 同左 |

探针显式使用 DB_TEST_*，不回退应用库；创建随机连接级临时技术表，使用同一 ORM CRUD 流程。MySQL 技术 fixture 显式 InnoDB；不决定金额、ID、JSON、时区规范，不触及业务表。只连接成功或一库通过都不能声明双库兼容。

## 7. 测试与质量体系

无新增依赖的 smoke runner：Unit/基础检查、Integration/HTTP 管线、Database 真实实例验证。composer test/lint/test:database 已添加，详细见 TESTING_STANDARDS。HTTP 使用真正 Http::run 及 Handle/provider，而非只直接调用 render；日志断言落盘并匹配 error_id。数据库异常哨兵不作为真实数据库证据。暂未接入 PHPUnit/静态分析/格式工具；不宣称语法或 PSR-12 工具检查通过。

## 8. 修改文件清单

修改：

- `.gitignore`、`.example.env`、`README.md`、`composer.json`
- `app/ExceptionHandle.php`
- `config/database.php`、`config/log.php`
- `route/app.php`

新增或转为可纳入版本管理：

- `.env.example`、`AGENTS.md`、现有 `composer.lock`（仅移出忽略，内容未更改）
- `app/controller/Health.php`、`app/Modules/README.md`
- `app/Shared/Http/ApiResponse.php`、`app/Shared/Exception/BusinessException.php`
- `tests/bootstrap.php`、`tests/run.php`、`tests/lint.php`
- `tests/Unit/foundation.php`、`tests/Integration/http.php`、`tests/Database/run.php`、`tests/Fixtures/Module/Probe.php`
- `docs/architecture/BACKEND_ARCHITECTURE.md`、本报告
- `docs/standards/CODE_STANDARDS.md`、`API_STANDARDS.md`、`EXCEPTION_AND_LOGGING.md`、`DATABASE_COMPATIBILITY.md`
- `docs/testing/TESTING_STANDARDS.md`

未修改项目级约束和决策、Web/Admin、vendor、SSH/PhpStorm 配置及业务数据；未提交。

## 9. 实际验证命令与结果

| 实际操作 | 结果与边界 |
| --- | --- |
| `git rev-parse --show-toplevel`（根） | 非仓库，符合实际工作区组织 |
| `git -C backend rev-parse --show-toplevel`、初始 `status --short` | 独立 Backend；初始干净 |
| 读取 composer.lock、vendor/composer/installed.json、框架/ORM/Validate 源码 | 确认安装元数据、响应创建/路由/provider/日志/驱动机制；属于静态审查 |
| `Get-Content backend/composer.json -Raw \| ConvertFrom-Json` | 首次因已有 PSR-0 空字符串键导致 PowerShell 对象模式拒绝；改用 `-AsHashtable` 后通过，非 JSON 内容错误 |
| composer.json/lock `ConvertFrom-Json -AsHashtable`、显式检查 PSR-4 与 scripts | 通过 |
| `Get-FileHash` 比较两份 env 模板 | 一致 |
| 对 app/config/route/tests 全部 PHP 文件逐字节检查 UTF-8 BOM | 无 BOM；不等于 PHP lint |
| `git -c safe.directory='E:/Codex/PaddyShop V2/backend' -C backend diff --check` | 通过，仅 Git LF/CRLF 提示；最终检查覆盖已跟踪差异，新文件另检查尾随空白 |
| 同前 Git 前缀 `check-ignore .env .env.local .idea/workspace.xml vendor/autoload.php runtime/tests/probe.log` | 全部被忽略 |
| 同前 Git 前缀 `ls-files --error-unmatch .env` | 退出 1，符合预期：真实 .env 未跟踪 |
| 对源码/config/route/tests/docs、清单/锁文件和 env 模板进行私钥/API Token/带凭据 DSN 模式扫描 | 0 匹配，仅特定模式扫描，不是完整秘密检测保证 |
| 最终 `status --short`、`diff --numstat` | 仅预期 Backend 文件；未提交 |

后续沙箱 Git 曾报 dubious ownership；仅为当前命令设置 `-c safe.directory=...` 重试，未修改全局 Git 配置。

未执行：php think version、composer validate/check-platform-reqs/dump-autoload、composer lint/test/test:database、真实 HTTP 网络请求、日志运行验证及双库验证。原因：遵循 Windows 源码/Linux 运行边界，用户说明既有环境已自行验证且无需本次远程验证，没有提供/使用运行入口。本次不重新检查 Windows、Linux、SSH 或 PhpStorm。

## 10. 待批准与尚未完成

- PHP 下限与支持矩阵，以及是否调整声明/锁定依赖，需明确决定。
- 跨仓库正式响应、业务码目录、API 风格/版本、认证授权与契约发布机制待批准；目前仅有本地候选。
- 正式 Migration 工具/版本、数据库支持版本矩阵、字段映射、ID、金额、时间/时区和 JSON 策略待决策。
- 测试框架、静态分析、格式化、CI 与日志运维策略待按实际需要批准，不引入一揽子工具。
- 新增测试入口尚需在 Linux 实跑并修复实际发现的问题；健康检查、自动加载与模块路由、异常、验证、响应、落盘日志、测试入口均未获得本次运行通过证据。
- MySQL 新探针、PostgreSQL 全部运行验证、未来真实 Migration 与具体数据语义验证仍未完成；不能将本报告作为最终功能验收通过证明。

本阶段到此停止，不创建商城业务模块。
