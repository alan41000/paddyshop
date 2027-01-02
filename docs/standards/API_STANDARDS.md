# HTTP 与 API 技术约定

状态：响应 envelope、错误码、分页形状仅为本阶段 Backend 内部候选实现，尚未批准为 Web/Admin 的跨仓库正式合同。全项目 API 风格、路径前缀、版本策略、认证授权方案、文档发布方式均未定。User 模块按本次明确授权使用 `/api/v1/` 和 Bearer Token；这是该模块的局部接口，不代表其他模块的版本策略已决定。公开业务接口仍需确认合同与消费者；不得据此认定 Web/Admin 已适配。

## 当前行为

`ApiResponse::success($data)` 返回 HTTP 200：

```json
{"code":"OK","message":"Success","data":{"status":"ok"}}
```

`GET /health` 使用此结构，仅验证进程可处理请求，不连接数据库、不代表 readiness，不返回版本/配置。既有 `/`、`/think`、`/hello/:name` 成功输出保留骨架行为，不自动包装所有返回值。所有交由应用 Handle 处理的失败（包括 HTML 请求和调试模式）统一为 JSON；这是相比原骨架的可见错误行为变更。`HttpResponseException` 保留显式响应。

```json
{"code":"INTERNAL_ERROR","message":"Internal server error","data":null,"error_id":"<24位随机十六进制>"}
```

| 类别 | HTTP | 候选 code |
| --- | --- | --- |
| 明确业务失败 | 409 | 调用方提供稳定业务标识 |
| 参数验证失败 | 422 | VALIDATION_ERROR |
| 未认证/无权限 | 401/403 | UNAUTHENTICATED / FORBIDDEN |
| 资源缺失 | 404 | NOT_FOUND |
| 请求错误/方法/限流 | 400/405/429 | BAD_REQUEST / METHOD_NOT_ALLOWED / TOO_MANY_REQUESTS |
| 数据库及未知系统错误 | 500 | INTERNAL_ERROR |

其他 HttpException 保留 HTTP 状态与头，消息使用通用 HTTP_ERROR 或 INTERNAL_ERROR，不转发异常原文。身份和权限检查由 User/Admin 模块独立实现；Admin 401 带 Bearer challenge。错误状态映射本身不能替代认证授权。

`ApiResponse::page($items, $total, $page, $perPage)` 的 data 为 `items` 与 `pagination: {total, page, per_page}`，页码从 1 开始；total 非负，page/per_page 正数。分页查询的页大小上限和显式稳定排序由每个请求/用例验证，工厂不查询数据库、不接受 ORM 自动序列化。

业务层只返回用例结果或表达业务失败，不引用 Response/Controller。成功资源创建等未来所需状态码、字段级验证错误、业务码目录和错误本地化需随实际需求确定，当前不预建机制。

消费者影响：本次仅修改 Backend，未检查或验证 Web/Admin 调用点，不承诺跨仓库兼容。保留旧成功端点并不表示错误响应变更对所有消费者兼容。

## Admin 本次局部契约

本次任务明确授权 `/admin/v1/`、独立 Bearer 不透明会话和服务端 RBAC。字段、权限声明、错误码及菜单契约见 [ADMIN_API](../api/ADMIN_API.md)，不改变消费者 `/api/v1/`。当前工作区没有可验证的 Admin 前端源码，本次没有宣称前端已适配。Admin 401 带 Bearer challenge。
