# 异常与日志

HTTP 统一入口为现有 `app/ExceptionHandle.php`，由原 `app/provider.php` 绑定，不修改框架。分层代码按正常调用传播异常，不逐层 try/catch、不吞错误。只在能补充上下文、完成回滚或做边界转换时捕获。

## 分类

- 输入验证：TP8 ValidateException，422，固定安全消息。
- 业务失败：无框架依赖的 BusinessException，稳定大写错误标识与显式可公开消息。默认映射 409；User 模块的 `INVALID_CREDENTIALS` / `SESSION_INVALID` 映射 401、`SESSION_NOT_FOUND` 映射 404、`AUTH_RATE_LIMITED` 映射 429，见 [USER_MODULE](../architecture/USER_MODULE.md)。不得放 SQL、动态敏感输入、路径或原始基础设施消息；不将数据库异常包装成业务异常隐藏故障。模块可按真实规则定义自己的失败契约，不建立复杂异常继承树。
- 未认证、权限、资源：HTTP 边界用 HttpException(401/403/404)，无认证实现。ORM DataNotFoundException/ModelNotFoundException 映射 404。
- 数据库异常和其他未知 Throwable：500，客户端固定 INTERNAL_ERROR。HttpException ≥500 同样记录错误，原始消息不外发。
- HttpResponseException：保留明确构造的响应；仅允许在 HTTP 边界使用。绕过 envelope 是框架保留能力，调用方仍须保证响应不泄密。

## 记录与诊断

系统错误由 Handle report 记录一次 `error`，经 TP8 日志缓冲由 HTTP end 刷盘。每个异常随机生成 error_id，响应与日志共用。日志仅记录 event、error_id、异常类、源码文件和行号；不记录原始异常 message、trace、previous、请求 URL/查询参数/请求体、Header、Cookie 或 SQL，避免其携带凭据。源码路径仅在内部日志，不返回客户端。CLI 渲染仍由框架处理，仅在受控终端使用。

文件日志使用原 TP8 File 通道、runtime/log，error 独立文件，保留框架默认轮转和写入机制。运行信息用 info，异常系统故障用 error，需要关注但已处理的降级用 warning，debug 仅用于受控开发诊断。禁止使用 emerg 等级记录普通业务拒绝。本阶段不实现审计系统、不创建业务操作日志表。

未来必要的关键操作日志由用例在成功/失败边界显式记录：只允许操作标识、结果、耗时及经过批准的脱敏主体/资源标识；以安全序列化消息记录。TP8 当前日志 context 主要做占位替换，不能假设任意数组会作为结构化元数据保存。密码、Token、API 密钥、数据库密码、私密认证信息均不得写入任何日志，即使 debug 也不例外。禁止记录整个对象或异常。

当前安全 allowlist 仅针对本次统一异常报告；它不是全局自由文本脱敏器，未来新增日志调用必须检查字段。框架其他扩展的独立日志路径也须单独评审。SQL 监听已关闭，不因 APP_DEBUG 自动打开；不得未经评估开启 trace、SQL 监听或直接 parent::report 恢复原始异常记录。

错误落盘依赖文件权限、磁盘及 HTTP end；日志设施失败是运维故障，不伪报已落盘。测试校验 HTTP 500 后 error_id 真正写入文件及秘密哨兵不出现。日志保留周期、采集、访问权限、告警和备份策略待部署阶段确定，本次未设置未经确认的保留天数。

## Admin 安全事件与错误

Admin 安全拒绝以 warning 记录 `admin_security_rejection` 和固定白名单错误码，不记录原始异常消息、身份凭据、Token 或请求内容。`ADMIN_INVALID_CREDENTIALS`、`ADMIN_SESSION_INVALID` 为 401；`ADMIN_FORBIDDEN` 为 403；`ADMIN_NOT_FOUND` 为 404；`ADMIN_INPUT_INVALID` 为 422；`ADMIN_RATE_LIMITED` 为 429；其余明确冲突/保护为 409。Admin 失败响应不缓存，401 带 Bearer challenge。
