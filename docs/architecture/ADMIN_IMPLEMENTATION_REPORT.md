# Admin 认证与 RBAC 开发报告

日期：2026-12-31。范围：Backend 实际业务代码、隔离测试脚本和 Admin 接口文档。状态：实现已写入工作区，运行验收未执行。用户明确回复“不需要运行这些验证，我自行完成这些工作”，因此没有运行 PHP、Composer、HTTP、MySQL 或 PostgreSQL 测试，不将脚本存在称为通过。

## 1. 仓库和资料依据

工作区根 E:/Codex/PaddyShop V2 不是 Git 仓库。通过 git rev-parse、README、composer.json/lock 和实际 app/route/database/tests 文件确认 backend 是独立 Backend Git 仓库，初始 git status --short 无输出。Git 所有权检查仅使用当前命令 -c safe.directory，不改全局配置。admin 目录为空且无可识别 Git 根或前端代码，未验证其调用方；没有改动 Web、Admin、V1、vendor、正式 SQL、环境凭据、Composer 依赖或部署配置，未提交/部署。

已阅读项目 AGENTS、PROJECT_FOUNDATION、全部批准决策 001–006、AI 开发规则，以及 Backend AGENTS、README、架构、基础实施报告、代码/API/异常/双库/测试规范。使用项目 implementation、database-change、cross-repository-api-change、testing-and-acceptance 工作流。已检查 V2 数据库设计、表目录、V1→V2 映射与两份完整 SQL；以当前 SQL 字段为实现依据，不修改历史上层约定。

## 2. V1 完整业务链路和继承

| V1 依据 | 发现 | V2 实现 |
| --- | --- | --- |
| admin/controller/PaddyshopAdmin.php | token Header → Cache/permission_admin → 到期判断 → role_id → menu_ids → controller:action；角色 1 绕过；按动作名白名单 | 独立后台 Bearer 会话；每次查数据库状态；明确路由权限声明；认证和授权中间件分离 |
| admin/controller/auth/Admin.php + common/model/Admin.php | username/password 登录、账号增改删、列表筛选、修改自身密码、permissionMenu；登录期一天 | 账户 CRUD、密码修改/重置、状态、角色关系；一天可轮换多设备会话；当前资料和导航 |
| admin/controller/auth/Role.php + common/model/Role.php | 角色 CRUD、角色启用字段、getPermission、authz；权限数组写 JSON | 角色 CRUD/状态/成员/权限查询、关系表全量事务授权 |
| admin/controller/auth/Menu.php + common/model/Menu.php | 菜单列表、CRUD、tree、父级/排序/开关/路由/组件/图标；按角色过滤 | admin_permission 同时保存菜单和动作；编辑树及按身份导航树；校验环和父级类型 |
| admin/validate/Admin.php、Role.php、Menu.php | 状态 1/2、用户名规则；部分新增场景漏校验、弱密码、部分字段缺少校验 | TP8 Validate + 显式输入规范化；正整数/批次/分页/字段长度/类型校验；12–72 字节安全密码 |
| common.php、common/model/PaddyShop.php | MD5 密码、弱 Token、通用 CRUD、treeHandle；原始代理 IP Header | password_hash/verify、安全随机 Token、Repository/Model、REMOTE_ADDR/框架既有可信代理策略，不直接信任任意 X-Forwarded-For |
| admin/controller/setting/Config.php 相关引用 | 旧模块还用 role_id=1 限制敏感配置 | 保留服务端超级管理员语义，提供公开 requireSuper 能力；未创建配置业务模块 |
| V1 app/route/config 全局搜索 | 未找到完整独立后台 logout/session 管理、事务刷新或多角色体系 | 本次补充明确的撤销、多设备、刷新、会话所有权边界 |

V1 的 status 检查、角色/权限开关和缓存失效存在不足；V2 每次认证验证账号状态，每次授权计算有效角色及权限，无授权缓存。V1 不合理的 MD5、明文 Token、账号存在性提示、通过旧参数直接编辑角色和缺少系统角色保护等没有照搬。没有复制旧架构或旧默认账号/密码/Token。

## 3. V1→V2 表与字段映射

| V1 | V2 | 行为/差异 |
| --- | --- | --- |
| permission_admin | admin_user | nickname→display_name；password/salt→password_hash；last_login/last_ip→last_login_time/last_login_ip；status 保留 1/2 |
| permission_admin.token/token_expire | admin_session | 独立每设备记录；token_hash、签发/到期/撤销/替代关系；旧 Token 不兼容 |
| permission_admin.role_id | admin_user_role | 单角色改多角色，不恢复 role_id |
| permission_role | admin_role | 唯一 code、name、description、enabled、UTC Unix 秒时间 |
| permission_role.menu_ids | admin_role_permission | JSON 改规范化多对多，不恢复 JSON 关系 |
| permission_menu | admin_permission | title→name，旧 name→code，permission→permission_key，path→route_path，sort→sort_order，is_enable→enabled |
| permission_menu.parent_id=0 | admin_permission.parent_id=null | 根节点遵守 V2 外键；不写不存在的父记录 |
| permission_menu.platform_id/create_time/update_time | 无对应字段 | 不恢复字段；平台划分和菜单审计时间不在当前表能力内 |
| permission_admin.gender | 无对应字段 | 不恢复字段 |

静态比对两份完整 SQL，各 54 张表；本模块六表字段数分别为 admin_user 10、admin_role 7、admin_permission 11、admin_session 16、两个关联表各 2，六个 Model 的字段与两库 SQL 对应一致。该结果不是实际数据库兼容性证明。

## 4. 实现目录和文件清单

新增模块 app/Modules/Admin/：

~~~text
Application/
  AdminAuthService.php
  AdminAccessService.php
  AdminManagementService.php
  Contract/LoginRateLimiter.php
Domain/
  AdminPolicy.php
  Repository/AdminRepository.php
Infrastructure/
  Persistence/ThinkPhpAdminRepository.php
  Persistence/Model/AdminUserModel.php
  Persistence/Model/AdminSessionModel.php
  Persistence/Model/AdminRoleModel.php
  Persistence/Model/AdminPermissionModel.php
  Persistence/Model/AdminUserRoleModel.php
  Persistence/Model/AdminRolePermissionModel.php
  Security/FileLoginRateLimiter.php
Presentation/
  Console/InitializeAdmin.php
  Http/AdminInput.php
  Http/TokenHeader.php
  Http/Controller/AdminController.php
  Http/Controller/AccessController.php
  Http/Middleware/AdminAuthMiddleware.php
  Http/Middleware/AdminPermissionMiddleware.php
  Http/Middleware/AdminRouteGuard.php
~~~

其他新增：route/admin.php；tests/Unit/admin.php；tests/Integration/admin_http.php；tests/Database/admin.php；tests/Fixtures/MemoryAdminRepository.php；tests/Fixtures/admin_scenarios.php；docs/api/ADMIN_API.md；docs/architecture/ADMIN_MODULE.md；本报告。

修改：app/provider.php（依赖绑定）；app/ExceptionHandle.php（Admin 错误与安全拒绝日志）；config/console.php（初始化命令）；tests/run.php（测试用例）；app/Modules/README.md；README.md；docs/architecture/BACKEND_ARCHITECTURE.md；docs/standards/API_STANDARDS.md；docs/standards/EXCEPTION_AND_LOGGING.md；docs/testing/TESTING_STANDARDS.md。route/app.php 内容保留，Admin 路由使用框架已有 route/*.php 自动加载。

## 5. 认证与会话

登录先限流，再做统一密码/状态校验；锁账户行再次确认密码哈希和状态，更新登录信息、按需重新哈希密码、创建 admin_session。只在签发响应返回随机原始 Token。客户端不能传入 admin_id 改变身份。

认证对 Bearer Token 求哈希，查询后台独立会话，检查撤销和过期、管理员有效状态，然后仅注入 admin_id/session_id。last_used_time 按一分钟节流更新。消费者 Session 与认证代码没有依赖。

刷新锁账户和旧会话，事务新增替代记录，条件更新旧记录的 revoked_time/reason/replaced_by_session_id，失败回滚；同一旧 Token 最多一个事务成功。logout-all、密码事件、状态变化和角色分配与刷新共用账户锁，避免已撤销的安全状态下产生后续有效会话。已进入处理中的 HTTP 请求不保证被追溯中断，后续请求重新验证。

## 6. RBAC 和超级管理员

有效启用角色的权限按 ID 合并，禁用角色/权限/祖先不生效；关联变更下一请求直接读取，无长期缓存。AdminAccessService 为后续模块提供 snapshot/requirePermission/requireSuper/hasRole/menus。

超级管理员按启用角色 super_admin 识别，承接 V1 角色 1 的服务端绕过语义，不绑定主键。角色不可创建/改名/禁用/删除；本模块 18 个内置权限键不能改键、直接停用或删除，可调整菜单展示信息。

账户写操作按具体权限可委派给普通管理员，但不能操作自己或超级管理员；自身改密独立验证原密码。角色、权限和角色分配只允许超级管理员，堵住通过管理自身角色授权间接提权的路径。账号没有接收 role_ids 的通用编辑入口。不能自删/自禁用/修改自身角色，并检查最后一个启用超级管理员。

安全写事务统一先锁已有角色，再锁目标账号；关联替换先校验全部输入，保证无部分成功。被账号引用的角色拒绝删除；叶权限和管理员物理删除按既有 SQL 级联清理关联。

## 7. 菜单能力

V2 已有 admin_permission 菜单字段，不需要独立菜单表。新增/编辑/删除/开关/排序/层级通过 permissions 接口完成；GET permissions/tree 供编辑，GET auth/menus 按权限返回导航树。目录、菜单和动作分类，禁止循环和动作父节点。无权祖先只作结构展示，路由、组件和权限键清空。API 始终另外执行服务端权限检查。

没有擅自预设 Admin Vue 路由组件、批量虚构商品/订单权限或迁入旧表的重复权限键。实际后台页面路径确定后，超级管理员可通过权限接口配置菜单。

## 8. API 交付

共 34 条路由：9 条认证/个人端点、9 条管理员端点、9 条角色/成员/授权端点、7 条权限/编辑树端点。完整方法、路径、权限、请求/响应和错误码见 [ADMIN_API](../api/ADMIN_API.md)。本次新增 /admin/v1/，消费者 /api/v1/ 不改。没有可检查的 Admin 前端实现，因此没有前端联调结论。

## 9. 安全机制

安全密码哈希；随机不透明 Token；数据库仅保存摘要；账号失败统一；独立单机文件锁限流；会话所有权；到期/撤销/禁用检查；原子轮换；密码/状态/角色事件撤销；及时授权重算；超级角色保护；普通管理员防自我提权；后台路由完整匹配及服务器声明默认拒绝；输入白名单和 ID 防覆盖；关联事务；层级校验；响应字段白名单；no-store；安全拒绝日志只记录事件码；不记录密码/Token/SQL/请求体。

## 10. 已执行静态检查

| 实际检查 | 结果/边界 |
| --- | --- |
| 根目录 git rev-parse --show-toplevel | 非 Git 仓库 |
| git -c safe.directory=… -C backend rev-parse --show-toplevel、status --short | 确认独立 Backend，开始时干净 |
| git -c safe.directory=… -C admin rev-parse --show-toplevel、文件盘点 | admin 不是可识别 Git 仓库，没有前端源码 |
| Git diff --check | 通过；只有工作副本 LF/CRLF 提示，不等于 PHP 语法检查 |
| Git diff --name-only、ls-files --others --exclude-standard | 核对修改范围、模块及测试文档文件 |
| Node 检查 22 个模块 PHP 文件的命名空间路径、分层依赖，检查 Repository 的 17 个方法及新增文件 BOM/尾随空白 | 未发现静态问题；不是 PHP parser 或运行检查 |
| Node 读取两份完整 SQL 并逐项比对六个 Model 字段 | 各 54 表，六表字段一致；仅静态字段检查 |
| 对新增代码进行层依赖、模型映射、路由目标、日志和敏感字段审阅 | 没有 Application/Domain 的 ORM/Db 访问；Token/密码哈希不进入 HTTP 公开字段 |
| Windows Get-Command php/wsl/ssh | PATH 未发现 PHP；存在 wsl/ssh；未取得可用 Linux 运行入口 |

正式 SQL、Composer 和消费者模块的最终差异为空。没有 git add/commit 或部署。

## 11. 测试脚本与未执行项

| 测试入口 | 目标覆盖 | 本次状态 |
| --- | --- | --- |
| php tests/Unit/admin.php | 登录/错密/缺账号/禁用、Token、到期/撤销/轮换/重放、设备退出、批量关联原子性、RBAC 多角色/开关/调整、越权、自提权、超级保护、菜单、输入、限流；模拟 CAS 失败回滚 | 未运行 |
| php tests/Integration/admin_http.php 各 case；已纳入 composer test | 13 个真实 TP8 HTTP 管线场景，内存 Repository 隔离；含 401/403、未声明权限、后缀、JSON PUT、路由 ID、缓存和日志脱敏 | 未运行 |
| php tests/Database/admin.php，DB_TEST_DRIVER=mysql | 随机前缀六表；共享业务场景；FK 清理、事务、唯一键；两个独立 PHP 进程并发刷新 | 未运行 |
| 同上，DB_TEST_DRIVER=pgsql | 同一业务实现与场景，对应 PostgreSQL SQL | 未运行 |
| composer lint/test、现有数据库探针、Linux 平台及网络部署 | 回归和真实运行行为 | 未运行 |

数据库专用入口要求不同于 DB_NAME 的 DB_TEST_NAME、显式 DB_TEST_* 凭据和 DB_TEST_ADMIN_ALLOW_DDL=1。只在专用测试库创建随机前缀副本，不修改正式表；finally 清理。缺配置/缺并发子进程能力退出 2，失败退出 1。Token 只通过子进程 stdin 传递，不进命令行。脚本被强制杀死可能遗留随机测试表，清理仅限专用测试库中本次表名。

## 12. 结构限制与交付边界

V2 没有菜单平台字段、菜单审计时间、通用系统角色标志、管理员性别/软删除字段；相关旧字段没有恢复。菜单使用现有权限表；系统角色明确保护 super_admin，未创造通用 is_system 语义。旧 MD5 密码、旧 Token、重复权限键和 role_id/menu_ids 不能直接迁入本实现，本次没有运行历史数据迁移。

没有独立账号恢复、MFA、验证码、持久审计表或多节点全局限流；这些不是本次已要求的必要接口。没有自动填入未知的 Admin 前端组件。账号/会话数据保留、历史会话清理由后续运维策略处理，本次没有高风险清理任务。

当前代码和测试入口均已交付；PHP 语法、TP8 运行行为、真实 MySQL/PostgreSQL 锁/事务和前端联调尚待用户运行确认。本报告不声明运行测试通过或双库兼容已验证。
