# Admin 管理员认证与 RBAC

本次任务授权 Admin 局部 API 前缀为 /admin/v1/，使用现有 Backend JSON envelope、Bearer 不透明 Token、V2 SQL 和 Repository + ThinkPHP Model。认证与授权是两个独立服务，合并在同一个 Admin 业务模块，避免拆出没有独立消费者的 Access 模块。该局部实现不改全项目历史决策。

## 模块结构

- Presentation/Http：AdminController、AccessController、AdminInput、TokenHeader；AdminAuthMiddleware、AdminPermissionMiddleware 和 AdminRouteGuard。
- Presentation/Console：InitializeAdmin 首次初始化命令。
- Application：AdminAuthService 认证与会话；AdminAccessService 对外公开授权查询；AdminManagementService 账户、角色、权限和关联管理。
- Domain：AdminPolicy 账户状态、密码、超级管理员、有效权限与菜单树规则；Repository/AdminRepository 持久化边界。
- Infrastructure/Persistence：ThinkPhpAdminRepository，以及对应六张实际表的六个 Model。
- Infrastructure/Security：独立后台登录限流器；使用独立 runtime/admin-auth-attempts 目录。

Application/Domain 不访问 ORM 或 Db facade；Infrastructure Repository 通过本模块 Model 持久化，返回数组。Model 只配置表名、schema、主键、类型和时间戳。关联 Model 使用真实复合主键，不制造 id 列。

## 认证和会话

用户名规范为小写 ASCII 字母、数字、下划线和连字符，长度 4–100；新密码为 12–72 字节，禁止 NUL。没有旧 MD5 密码兼容回退。状态沿用 V1：1 正常、2 禁止登录。登录账号不存在、密码错误、被禁用均返回相同 401 业务码和消息。不存在的账号也执行密码校验，减少明显的验证耗时差异。

会话有效期继承 V1 的一天。random_bytes(32) 生成无填充 Base64URL Token，原始 Token 仅在登录和刷新响应交付。数据库只保存 64 字符 SHA-256 摘要。后台查询始终使用 admin_session，不查询消费者会话。

登录、刷新、退出、密码/状态变更共用管理员账户行锁，按账户行 → 会话行的顺序执行。刷新事务先锁账户与旧会话，再生成新记录，通过条件更新撤销旧会话、填入 replaced_by_session_id；条件更新失败时整个事务回滚。旧会话已撤销或过期不能刷新。刷新保持原设备元数据，不接受客户端改写会话所属管理员。每次请求检查会话及账号状态，last_used_time 最多每分钟更新一次。

当前设备退出、全部设备退出、会话列表和指定会话撤销都限定为当前身份的 admin_id。密码修改/重置、账号编辑、状态变化和角色分配会撤销该账号已有有效会话。角色权限和权限状态变化实时重算，不使用长期授权缓存。

## 授权和管理边界

AdminAccessService 的 snapshot、requirePermission、requireSuper、hasRole 和 menus 是后续模块可调用的公开能力。一个管理员多个角色；仅启用角色产生授权，权限去重合并，禁用权限、禁用祖先或失效关联不产生授权。

V1 的角色 1 超级管理员语义改为启用角色 code = super_admin，避免把数据库自增 ID 当作权限。超级管理员绕过具体权限键，但不绕过会话认证和缺失的路由权限声明。该角色不能通过角色 CRUD 创建、改名、禁用或删除。当前 SQL 没有通用 is_system 字段，因此没有伪造其他“内置角色”属性；只有本模块实际初始化的系统角色和权限键受明确保护。

角色/权限写操作、管理员角色分配必须是超级管理员，即使普通角色获得这些权限键也不能执行。这样普通管理员不能修改自己所属角色的授权，再间接给自己提权。

账户创建、编辑、密码重置、状态修改和删除可按 admin.* 权限委派给普通管理员，权限的含义是管理其他普通管理员；这些操作不能针对自己或超级管理员。自身密码仅通过 auth/password 修改，须验证原密码。账户不能通过编辑 payload 附带角色；角色分配有独立接口且只允许超级管理员。管理员不能删除/禁用自己，另有最后一个启用超级管理员检查。

账户/角色/权限安全变更事务先按 ID 顺序锁角色记录，再锁目标账号。这样相互竞争的角色分配、角色禁用、删除和最后超级管理员检查按相同顺序串行处理。该锁范围适合当前小规模管理主体；若未来有大量后台并发写入，应先测量再优化，不擅自增加锁表或结构。

角色/权限关联全量替换先校验全部 ID，再事务写入；空数组明确清空。被任意账号使用的角色不能删除。权限有子节点时不能删除，防止误删子树；删除叶权限使用既有 SQL 级联清理角色关联。管理员采用物理删除，使用现有外键清理会话和角色关联，未创造软删除字段。

## 路由默认拒绝

route/admin.php 中的 Admin 路由组统一应用 AdminRouteGuard，admin_access 必须由服务端路由声明。public 仅用于登录，self 用于认证后的个人会话、资料、密码和菜单端点，其他值为权限键。缺失声明经认证后拒绝，超级管理员也不例外。

未来模块在该受保护组中声明 admin_access；另建路由组时必须挂载 AdminRouteGuard。公开接口需要明确审查并标记。路由采用完整匹配、正整数 ID 模式、组内 miss，不能用路径后缀命中较短管理路由。身份来自中间件，请求体和查询参数中的 admin_id、permission 等不会替代身份；资源 ID 来自 route('id')。

## 菜单

V2 没有独立 admin_menu 表，admin_permission 已有父级、名称、路由、组件、图标、类型、排序和开关字段。权限编辑接口同时完成菜单管理，无重复 /menus CRUD。GET /permissions/tree 返回包含停用记录和动作节点的管理树；GET /auth/menus 返回当前管理员可见导航树。

permission_type：0 目录、1 菜单、2 动作。根节点 parent_id = null，禁止使用 0 代替外键。菜单和动作须有唯一 permission_key；目录可以没有。父节点不能是动作，编辑不能形成环；排序按 sort_order、id 升序。该类型定义是本任务的局部业务约定，V1 原 type=1 同时用于目录和页面，历史数据要据路由和业务语义区分，不能机械套用。

菜单行的 permission_key 应与页面读取 API 声明的权限键一致。既有初始化权限可编辑为菜单行并填写 Admin 实际使用的 route_path/component；没有预设未经确认的前端组件路径。初始安装仅包含当前安全模块的 18 个权限键，不虚构商品/订单权限，也不自动创建空壳页面。只授予目录不隐式授予子权限。

导航排除动作节点与无权页面。必要的祖先仅作为结构节点返回，未获授权祖先的 route_path、component、permission_key 置空。禁用祖先会连带屏蔽后代导航和普通角色授权。菜单可见性与 API 授权由各自服务端判断完成，前端隐藏按钮没有授权效果。

## 初始化与运行边界

首次空安装在 Linux 交互终端执行 php think admin:initialize <username>。密码隐藏输入两次，隐藏失败时终止，不退回明文输入。没有默认密码、HTTP 初始化端点或公开注册。已有管理员或超级角色时命令拒绝再次初始化；多个初始化进程的唯一约束失败会回滚，不覆盖已有账户。首次初始化应作为单个离线安装步骤执行。

后台登录限流沿用经检查的文件锁技术实现并独立命名空间，按 IP 和账号+IP 在 15 分钟内限制 10 次失败。成功登录只清除账号+IP 失败计数，不能清除同 IP 的全局失败计数。它是单机限流，不声称提供多节点全局限流或严格限制所有并发在途尝试。没有引入 Redis 等依赖。运行目录清理与日志保留遵循部署运维策略，本次没有后台清理任务。

安全拒绝只记录稳定事件和码，不记录密码、Token、请求体或 SQL。响应设置 no-store；401 带 Bearer challenge。无新增审计表、缓存系统、MFA、验证码或账号恢复流程；这些不属于本次已要求的功能。

接口参数、响应和 34 条路由见 [ADMIN_API](../api/ADMIN_API.md)。V1 差异、文件清单及验证记录见 [ADMIN_IMPLEMENTATION_REPORT](ADMIN_IMPLEMENTATION_REPORT.md)。按用户要求，本次不执行 PHP/Composer/HTTP/数据库运行验证，交付的测试脚本由用户运行。
