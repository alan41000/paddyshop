# Admin API 契约

本次新增 Backend 局部接口，不修改消费者 /api/v1/。当前工作区 admin 目录没有可识别 Git 仓库或源码，无法验证前端调用方；没有修改 Web/Admin 仓库。以下参数和返回供后续 Admin 对接。

## 通用格式

路径前缀 /admin/v1/。成功 HTTP 200：

~~~json
{"code":"OK","message":"Success","data":{}}
~~~

失败为 code、message、data:null 和 error_id。主要映射：ADMIN_INVALID_CREDENTIALS / ADMIN_SESSION_INVALID → 401；ADMIN_FORBIDDEN → 403；ADMIN_NOT_FOUND → 404；VALIDATION_ERROR / ADMIN_INPUT_INVALID → 422；ADMIN_RATE_LIMITED → 429；冲突、使用中或系统资源保护 → 409。未知数据库/系统故障 → 500，内部异常不对外公开。

除登录外发送 Authorization: Bearer <token>。管理员与消费者 Token 不通用。所有 Admin 成功响应禁止缓存。JSON 对象仅接收下述白名单字段；整数 ID 也可使用十进制字符串，列表必须是顺序数组，最多 1000 项，重复 ID 去重，空数组表示清空关联。

列表返回 data.items 及 data.pagination = {total,page,per_page}。分页默认 page=1、per_page=20，页大小 1–100、页码 1–1000000。排序稳定；常规列表按 id 升序。单项请求 ID 取路径，不能用 query/body 的 id 覆盖。

## 认证与当前账号

| 方法 | 路径 | 请求 | data |
| --- | --- | --- | --- |
| POST | /auth/login | username、password；可选 client_type≤40、device_id≤128、device_name≤160 | token、token_type=Bearer、expires_in=86400、session_id、admin、access |
| POST | /auth/refresh | 原 Token 放 Authorization，无 body | 与登录相同，旧 Token 立即撤销 |
| POST | /auth/logout | 无 | revoked_sessions |
| POST | /auth/logout-all | 无 | revoked_sessions |
| GET | /auth/me | 无 | admin、access |
| PUT | /auth/password | current_password、new_password、password_confirmation | password_changed、sessions_revoked |
| GET | /auth/sessions | 无 | items，有效会话，不含 token_hash |
| DELETE | /auth/sessions/{id} | 无 | revoked=true，仅可撤销自己的有效会话 |
| GET | /auth/menus | 无 | items，当前管理员的导航树 |

admin 白名单：id、username、display_name、email、status、last_login_time、last_login_ip、created_time、updated_time。字段在数据库为 null 时保留 null。时间为 V2 SQL 的 UTC Unix 秒整数，ID 由当前 64 位 PHP 运行环境返回整数。

access 包含 is_super_admin、启用角色 roles、唯一权限键数组 permissions 和 permission_ids。普通管理员没有角色时仍可登录并访问 self 端点，业务权限为空。超级管理员 permissions 是已定义且有效的键集合；is_super_admin 表示服务端还会绕过具体权限检查。前端状态永远不能替代后端判定。

会话字段包括 id、admin_user_id、设备信息、ip_address、user_agent、issued_time、expires_time、revoked_time、revocation_reason、last_used_time、replaced_by_session_id、created_time、updated_time。设备标识仅用于显示，不能作为所有权依据。刷新不接受 body 改写设备与管理员归属。

新密码 12–72 字节且不含 NUL；原密码不 trim，不改变用户实际输入。自身修改密码要求两次新密码一致，撤销全部已有会话，需要重新登录。

## 管理员账户

| 方法 | 路径 | 路由权限 | 请求/返回 |
| --- | --- | --- | --- |
| GET | /admins | admin.view | page/per_page，可筛选 username 精确值、status；分页结果 |
| GET | /admins/{id} | admin.view | data.admin |
| POST | /admins | admin.create | username、password；可选 display_name、email、status；data.admin |
| PUT | /admins/{id} | admin.update | username/display_name/email/status 中至少一项；data.admin |
| DELETE | /admins/{id} | admin.delete | data.deleted=true |
| PUT | /admins/{id}/password | admin.password | password；data.updated=true |
| PUT | /admins/{id}/status | admin.status | status=1 或 2；data.updated=true |
| GET | /admins/{id}/roles | admin.view | data.roles，含停用角色，供分配编辑 |
| PUT | /admins/{id}/roles | admin.roles + 超级管理员 | role_ids 完整新集合；data.updated=true |

username 小写存储，ASCII 字母、数字、下划线、连字符，4–100 字符；email 小写，最大 254；display_name 最大 100。email 可用 null 或空字符串清空。status 1=启用、2=禁用。创建默认启用、没有角色；需要额外 PUT roles 才授权。显式提交 status 还要求 admin.status，防止通过编辑接口绕过状态权限。

普通管理员持有相应 admin.* 权限时可管理其他普通账号；不能编辑自己的角色/资料/状态或重置自身密码，也不能操作超级管理员。自身密码走 /auth/password。所有角色分配均只允许超级管理员。账号编辑、安全状态变化、密码重置和角色调整撤销该账号所有有效会话。

## 角色

| 方法 | 路径 | 路由权限 | 请求/返回 |
| --- | --- | --- | --- |
| GET | /roles | role.view | page/per_page、code 精确值、enabled；分页结果 |
| GET | /roles/{id} | role.view | data.role |
| POST | /roles | role.create | code、name；可选 description、enabled；data.role |
| PUT | /roles/{id} | role.update | code/name/description/enabled 中至少一项；data.role |
| DELETE | /roles/{id} | role.delete | data.deleted=true |
| PUT | /roles/{id}/status | role.status | enabled 布尔；data.updated=true |
| GET | /roles/{id}/admins | role.view | page/per_page；管理员分页结果 |
| GET | /roles/{id}/permissions | role.view | data.permissions，含停用权限用于编辑 |
| PUT | /roles/{id}/permissions | role.permissions | permission_ids 完整新集合；data.updated=true |

所有角色写接口还须超级管理员，不能只持有权限键。code 唯一，2–100 位小写字母、数字或下划线且首位为字母；name≤150，description≤500，enabled 默认 true。super_admin 为保留角色，不能通过 CRUD 创建或修改。只要有账号引用角色就拒绝删除，包括停用账号。权限关联的空集合清除授权；若任意 ID 不存在，整批保持原状。

## 权限与菜单

| 方法 | 路径 | 路由权限 | 请求/返回 |
| --- | --- | --- | --- |
| GET | /permissions | permission.view | page/per_page、permission_type、enabled；分页结果 |
| GET | /permissions/tree | permission.view | data.items，完整编辑树，含停用项和动作 |
| GET | /permissions/{id} | permission.view | data.permission |
| POST | /permissions | permission.create | name；可选下述字段；data.permission |
| PUT | /permissions/{id} | permission.update | 下述字段中至少一项；data.permission |
| DELETE | /permissions/{id} | permission.delete | data.deleted=true |
| PUT | /permissions/{id}/status | permission.status | enabled 布尔；data.updated=true |

所有权限写接口还须超级管理员。字段：parent_id 为正整数或 null；code≤150（可空的前端路由名称，不作为授权键）；name≤150；permission_key≤180；route_path/component≤255；icon≤100；permission_type 为 0 目录/1 菜单/2 动作；sort_order 为有符号 32 位整数；enabled 布尔。

permission_key 唯一，类似 admin.view，必须由小写字母、数字、下划线组成的至少两段点分标识，段首为字母。目录可无键；菜单和动作必须有键。可空字段可提交 null 清空；parent_id 根使用 null，不使用 0。enabled 只接受 JSON true/false 或 0/1，不接受字符串 true/false。

V2 将菜单与权限放在同一张表，菜单的新增/编辑/删除即上述接口。没有单独 /menus CRUD。菜单树按 sort_order、id 升序；只有 /auth/menus 进行当前管理员授权过滤。父级禁用会抑制后代授权；父级不能是动作，编辑不能形成环，有孩子的节点不能直接删除。叶节点删除级联移除角色关联。

本次初始化的安全权限键不能删除、改键或直接停用；可调整显示名、类型、层级和路由字段。配置后台菜单时，可将相应读取键（如 admin.view）对应记录设为菜单并填写实际前端路径。前端 route_path/component 尚未给定，本次不硬编码页面组件。

## 后续模块声明方式

在 Admin 受保护路由组中注册，并声明服务端权限键：

~~~php
Route::get('example', '\\app\\Modules\\Example\\Presentation\\Http\\Controller\\ExampleController@index')
    ->completeMatch()
    ->option(['admin_access' => 'example.view']);
~~~

该示例仅说明接入方式，没有创建 Example 模块或其权限。另建路由组必须挂载 AdminRouteGuard。public/self 仅用于明确的公开或当前身份用例，不用于绕过普通业务权限。未声明权限时拒绝访问；菜单是否展示不影响接口授权。
