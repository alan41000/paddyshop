# User 地址与会员能力

## V1 研究依据

研究只读于 `v1_backend`，V2 改动仅在 Backend。实际检查的 V1 文件：

- `app/api/controller/user/UserAddress.php`：列表、增加、编辑、删除、详情、默认地址读取和设置。
- `app/common/model/UserAddress.php` 与 `app/common/model/PaddyShop.php`：地址关联、默认切换、通用列表/编辑/删除行为。
- `app/api/validate/UserAddress.php`：字段验证。
- `app/api/controller/common/Region.php`、`app/common/model/Region.php`、`app/admin/controller/setting/Region.php`：地区选择器及后台地区维护。
- `app/common/model/Order.php`、`app/common/model/OrderAddress.php`、`app/api/controller/order/Order.php`：下单地址数据及订单地址保存。
- `app/common/model/User.php`、`app/admin/controller/user/User.php`、`app/api/validate/User.php`、`app/admin/validate/User.php`：消费者账户、积分字段及后台用户编辑。
- `app/admin/controller/goods/Goods.php`、`app/common/model/Goods.php`：商品 `give_integral` 配置。
- `public/install/data/paddyshop.sql`：V1 完整表定义与地区数据。

V1 地址规则：没有找到地址数量限制。V1 保存 `tag/name/tel/province/city/county/address/is_default`；经纬度虽在表结构中存在，但新增/编辑控制器固定写 0。省、市必填，区县可选；验证器使用中国大陆手机号规则。列表按 `id desc`，用户默认地址查询取 `is_default=1`。新增地址不会自动成为默认，只有显式 `is_default=1` 才切换默认。专用“设置默认”在事务中先清除该用户默认标记再设置目标；但普通编辑直接更新当前记录的 `is_default`，没有清除其他默认地址，可能产生多个默认。删除默认地址没有自动选取其他地址的逻辑。V1 列表与默认查询按当前登录用户过滤；详情、编辑、删除存在只按地址 ID 查询/更新/删除的越权风险，V2 全部按认证用户和地址 ID 双条件操作，并让所有会设默认的写入使用同一 owner 行锁事务。

V1 行政地区表 `region` 使用 `id,parent_id,name,level,is_enable,sort` 树结构，地址保存省/市/县 ID 并通过关联读取名称。地址编辑/删除不更新已创建的订单地址；下单时 `Order::add()` 把收件人、地址文本和地区名称复制到 `order_address`。V2 保留这个快照边界。

V1 没有找到消费者会员等级表、成长值字段/流水、会员权益表或升降级/有效期/定时计算逻辑。`PaddyshopApi::$user` 只是 Token 解析后的当前消费者对象，并非等级会员对象。V1 `user.integral` 和 `locking_integral` 是积分及锁定积分，不是成长值；商品有 `give_integral` 配置，但没有找到本次可迁移到 V2 的会员成长触发规则。V1 用户管理接口中积分赋值被注释。不能据此推导会员等级或折扣规则。

## V1 到 V2 数据映射

| V1 业务能力 | V1 表/字段 | V2 表/字段 | 实现情况 |
|---|---|---|---|
| 用户地址 | `user_address`: `user_id,tag,name,tel,province,city,county,address,is_default` | `user_address`: `user_id,label,recipient_name,phone,region_*_id,*_name,address_line,is_default` | 已实现；经纬度无 V2 字段，不迁移。 |
| 地区选择 | `region`: `parent_id,name,level,is_enable,sort` | `region`: `parent_id,name,level,enabled,sort_order` | 已实现启用子地区查询；V2 SQL 没有预置地区行，需由受控数据准备流程提供数据。 |
| 默认地址 | `user_address.is_default` | `user_address.is_default` | 已实现事务切换和当前用户隔离；无数据库唯一约束。 |
| 订单收件地址 | `order_address` 文本快照 | `order_address` 文本快照 | 保持独立；本次没有改订单模块。 |
| 会员等级/成长值 | V1 无对应结构或规则 | V2 无对应表/字段 | 未实现，存在 V2 数据结构缺口。 |
| 积分 | V1 `user.integral/locking_integral`，另有商品赠积分配置 | V2 `points_account`、`points_ledger` | 与会员体系分开；本任务没有改造积分业务。 |
| 会员权益 | V1 未找到等级权益实现 | V2 无权益表 | 未实现；没有可据以构建的 V1 规则或 V2 结构。 |

MySQL 与 PostgreSQL SQL 均含 `region`、`user_address`、`order_address`、`points_account`、`points_ledger`，不含会员等级、成长值或权益表。`user_address` 的地区 ID 没有外键约束，应用验证地区存在、启用、层级及父子关系。V2 `order_address` 只有文本快照列，不引用地址簿。

## V2 地址实现

新增能力属于现有 User 模块，使用 `UserAddressRepository` → `ThinkPhpUserAddressRepository` → `UserAddressModel` / `RegionModel`。默认变更事务中锁定所属 `user` 行，再清除旧默认并设置目标；同一用户的默认切换由该行锁串行化，规则依赖 MySQL/PostgreSQL 都支持的事务行锁语义，仍需两种真实数据库实测。地址删除不自动选举新默认，符合 V1 行为。地址列表稳定按默认优先、ID 倒序。

| 方法 | 路径 | 认证 | 行为 |
|---|---|---|---|
| GET | `/api/v1/regions?parent_id=` | 否 | 读取启用地区；不传 parent_id 查询根地区。 |
| GET | `/api/v1/user/addresses?page=&per_page=` | 是 | 当前用户分页地址列表。 |
| GET | `/api/v1/user/addresses/{id}` | 是 | 当前用户地址详情。 |
| POST | `/api/v1/user/addresses` | 是 | 新增地址；仅显式 `is_default=true` 时设默认。 |
| PUT | `/api/v1/user/addresses/{id}` | 是 | 修改输入白名单内字段。 |
| DELETE | `/api/v1/user/addresses/{id}` | 是 | 删除当前用户地址。 |
| PUT | `/api/v1/user/addresses/{id}/default` | 是 | 设置当前用户默认地址。 |
| GET | `/api/v1/user/addresses/default` | 是 | 返回当前默认地址或 null。 |

必填地址字段为收货人、V1 风格大陆手机号、省、市和详细地址；区县、标签、邮编可选。地址响应只含明确选择的地址字段，不含用户账户内部字段。所有资源操作以 User middleware 注入的当前 `user_id` 为准。

## 会员能力与缺口

本次没有创建伪造的 `/membership` 响应：V1 没有等级/成长值业务规则，V2 也没有承载等级身份、成长值账户/流水或权益的结构。需后续补充会员等级、成长值规则及其持久化结构后，才能实现等级计算、记录、幂等触发、权益查询和管理配置。此缺口影响用户会员信息接口、升级触发以及商品/订单侧权益接入。

V1 积分和 V2 积分账本是独立资产，不代表会员成长值。本次未实现积分增减接口或订单积分触发；V2 `points_ledger` 可承载积分幂等流水，但其与 V1 商品赠积分和订单完成行为的触发映射需另行追踪并作为独立积分业务实施。

## 验证

`tests/Unit/user_addresses.php` 覆盖新增、修改、删除、默认切换、首地址非默认、删除默认后不自动选择、跨用户读写隔离、地区层级/启用状态校验及默认切换持有 owner lock 的关键调用。Fake Repository 测试不证明真实 ORM、并发锁或双数据库行为。

当前工作机没有 `php` 命令，因此 `php -v`、`php tests/lint.php` 和 `php tests/Unit/user_addresses.php` 均未能运行；没有 PHP/Composer 测试通过证据。MySQL 和 PostgreSQL 均未连接，数据库事务、ORM 查询和并发锁尚未实测。未实际连接并运行的数据库不能标记为兼容已验证。

未实现：会员等级/成长值/权益、积分业务迁移、管理员会员配置、地区数据导入，以及订单模块调用地址簿的下单流程。订单地址快照仍由既有订单用例负责。
