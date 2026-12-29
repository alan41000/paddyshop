# User 消费者与认证模块

## 范围和依据

User 模块负责消费者本地账号、密码认证、用户本人资料和消费者 `user_session`。后台账号仍由独立的 `admin_user` / `admin_session` 负责。V2 MySQL 和 PostgreSQL SQL 是持久化结构依据；本模块不含 Migration、不创建表、不修改 SQL。

V1 的 `app/common/model/User::usernameLogin()` 证明用户名/密码登录，并为密码登录签发 24 小时 Token。V1 的消费者验证器只要求用户名和密码，没有可找到的消费者自助注册或改密流程；V1 微信小程序/H5 授权依赖 EasyWeChat 和 V1 专属身份字段。V2 `user_identity` 只存 provider 标识，当前仓库没有 V2 OAuth 凭据配置或交换能力，因此本模块不伪造微信登录，也不迁移 V1 明文 Token/旧密码。

本实现将 `user.status = 1` 视为正常账户（与 V2 SQL 默认值一致），其他状态拒绝登录和认证。该值在 SQL 中没有状态字典注释，需在首次真实业务验收时和产品状态码对照确认。自助注册没有 V1 规则，当前采用用户名加密码；密码至少 8 字节、最多 72 字节。密码由 PHP `password_hash(PASSWORD_DEFAULT)` 保存。用户名去除首尾空白并按 PHP Unicode 小写规则规范化后保存/查找，避免常见的 MySQL 与 PostgreSQL 大小写比较差异；已有 V1 用户需另行迁移评估，当前映射要求重新登录。

## 目录

```text
app/Modules/User/
  Application/
    Contract/                 # 账号、会话、事务、登录频率限制端口
    UserAuthService.php       # 用例编排
  Domain/
    Repository/               # 账号与会话持久化契约
    SessionPolicy.php         # Token 随机字节、24 小时期限和 last-used 节流
    UserStatus.php            # 当前有效状态代码
  Infrastructure/
    Persistence/
      Model/UserModel.php     # user 表映射和字段 schema
      Model/UserSessionModel.php # user_session 表映射和字段 schema
      ThinkPhpUserAccountRepository.php
      ThinkPhpUserSessionRepository.php
      ThinkPhpUnitOfWork.php  # ThinkPHP ORM 事务适配
    Security/FileLoginRateLimiter.php
  Presentation/Http/
    Controller/               # 瘦 HTTP 控制器
    Middleware/               # 消费者 Bearer Token 认证
    TokenHeader.php
    UserAuthValidator.php
```

Presentation 验证白名单输入并把认证身份从请求 middleware context 交给应用用例。Application 协调账号与 session、密码校验、状态规则和事务。Domain 不依赖 HTTP 或 ORM，并定义账号/会话 Repository 接口。Infrastructure Repository 通过同模块 `UserModel`、`UserSessionModel` 使用 ThinkPHP ORM，返回既有数组契约，不暴露 Model 对象；`ThinkPhpUnitOfWork` 仍使用 TP8 `Db::transaction()` 管理事务。两个 Model 显式映射 `created_time` / `updated_time` 并启用整数自动时间戳；Model `create()` 负责插入时自动写入这两列。集合式条件更新仍由 Repository 的 ORM 查询构造器执行，为保留刷新/撤销的原子条件，Repository 在这些更新中显式设置 `updated_time`。模型不固定某个连接，使用 TP8 当前默认 DB_DRIVER 连接。

## API

所有新路由位于 `/api/v1/`。认证请求使用 `Authorization: Bearer <token>`。成功响应沿用 Backend 当前内部候选 envelope；错误通过全局异常处理。该接口版本是本任务明确指定的局部 API 路径，不表示已批准全项目跨仓库版本策略；Web/Admin 消费者尚未检查。

| 方法 | 路径 | 认证 | 行为 |
|---|---|---|---|
| POST | `/api/v1/auth/register` | 否 | 创建用户名和密码账号；注册成功返回安全用户字段，不自动登录。 |
| POST | `/api/v1/auth/login` | 否 | 校验用户名/密码，建立独立会话并返回一次性明文 Token。 |
| POST | `/api/v1/auth/refresh` | 是 | 事务内创建新会话、条件撤销当前会话并写替代 ID，返回新 Token。 |
| POST | `/api/v1/auth/logout` | 是 | 撤销当前设备会话。 |
| POST | `/api/v1/auth/logout-all` | 是 | 撤销当前消费者全部未过期会话。 |
| GET | `/api/v1/user/profile` | 是 | 返回当前用户的允许公开字段。 |
| PUT | `/api/v1/user/profile` | 是 | 只允许修改 nickname、avatar_url、gender、birthday_time。 |
| PUT | `/api/v1/user/password` | 是 | 校验当前密码并更换哈希，撤销全部会话。 |
| GET | `/api/v1/user/sessions` | 是 | 仅列出当前用户有效会话，不返回 Token 摘要。 |
| DELETE | `/api/v1/user/sessions/{id}` | 是 | 只撤销归属当前用户的指定会话。 |

注册不会自动建立 session；客户端随后显式登录。登录失败对账号不存在、密码错误和禁用账号使用相同 401 响应。字段验证失败沿用全局 422。业务错误状态映射增加了凭据/会话 401、会话不存在 404 和频率限制 429；其他既有 BusinessException 仍为 409。

## Session 和并发轮换

Token 使用 `random_bytes(32)` 生成并编码为无填充 Base64URL（43 字符）。客户端只在登录/刷新成功响应收到明文值；`user_session.token_hash` 存其 SHA-256 十六进制摘要，查找后再用 `hash_equals()` 比较。所有登录会话独立，数据库约束保证摘要唯一。当前期限为 V1 密码登录行为的 86,400 秒。

登录和刷新响应设置 `Cache-Control: no-store` 与 `Pragma: no-cache`，减少中间缓存保存凭据的风险。

认证中间件只接受完整 Bearer Token，查询摘要并检查 `revoked_time IS NULL`、`expires_time > now` 和账户状态。身份（user_id/session_id）写入本次 Request 的 middleware context；Controller 不自行查询 Token。有效访问每 300 秒至多更新一次 last_used_time。

刷新在同一数据库事务中先插入具有新随机摘要的 session，再以旧 session id、旧摘要、未撤销和未过期作为条件更新旧行，同时记录 `revoked_time`、`revocation_reason=rotated` 及 `replaced_by_session_id`。只有恰好更新一行才成功；并发刷新中第二次条件更新返回 0，抛错后由事务回滚新行。因此旧 Token 不可重放。该算法依赖 MySQL/PostgreSQL 的条件 UPDATE 和事务语义，需在两个真实数据库分别集成验证后才算确认。

## 登录频率限制

当前无 Redis，认证应用使用 Backend runtime 内的本机 JSON 文件、`flock(LOCK_EX)` 和文件权限 0600；对来源 IP 及用户名/IP 组合分别限制 15 分钟最多 10 次失败，成功登录清零。文件名只含 SHA-256 key，不保存密码或 Token。它可在同一主机共享文件系统的多 PHP worker 间协调，但不适用于多主机、非共享/不支持可靠文件锁的存储或高并发集群；部署到这些环境前需改接共享原子计数服务。旧计数文件没有后台清理任务，运维应关注 runtime 目录空间。

## 验证现状

`tests/Unit/user_auth.php` 以内存 fake 验证用例行为和事务回滚边界，并检查两个 Model 的表名、主键、schema 选项和整数自动时间戳配置；`composer test` 纳入该测试。它不能证明 ORM 查询与字段转换、路由实例化、真实并发隔离或 MySQL/PostgreSQL 行为。需要在 Backend Linux 环境执行 `composer lint` 和 `composer test`；需要分别对 MySQL、PostgreSQL 的已导入 V2 schema 运行带隔离测试账号的集成验证。当前开发命令环境没有可用 PHP/Composer，WSL 没有已安装发行版；以上命令和真实双库集成都未执行。

未完成：V2 微信/其他第三方身份登录和绑定、账号状态代码与产品字典确认、跨数据库实际认证/并发集成验证、HTTP 端到端测试，以及 Web 客户端联调。无密码找回/邮箱或手机验证码流程，因为 V1/本次上下文没有可复用的服务端规则和基础设施。
