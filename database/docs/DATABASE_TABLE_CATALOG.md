# V2 数据库表目录

MySQL 和 PostgreSQL 文件各定义相同的 54 张业务表及字段。主键和关联字段统一使用 BIGINT。消费者表使用 `user` 命名，商品表使用 `goods` 命名。所有时间字段以 `_time` 结尾并存储 UTC Unix 秒整数。历史订单数据在订单相关表中保留快照。

| 表名 | 业务域 | 用途及主要关联 |
|---|---|---|
| region | 共享基础 | 行政地区树形字典。 |
| user | 消费者 | 消费者账户和资料；支持推荐人自关联。 |
| user_identity | 消费者 | 消费者关联的第三方登录身份及唯一提供方标识。 |
| user_address | 消费者 | 消费者收货地址簿。 |
| user_session | 消费者认证 | 消费者登录会话，保存 Token 哈希、设备信息、有效期、撤销及轮换关系。 |
| brand | 商品目录 | 商品品牌。 |
| goods_category | 商品目录 | 树形商品分类。 |
| goods | 商品目录 | 商品内容和上下架状态；可关联品牌、产地地区。 |
| goods_category_link | 商品目录 | 商品与分类多对多关系。 |
| goods_media | 商品目录 | 商品图片/媒体及封面排序。 |
| goods_attribute | 商品目录 | 商品描述型属性。 |
| goods_sku | 商品目录 | SKU 编码、规格和价格。 |
| inventory | 库存 | 权威 SKU 实物库存和预占数量。 |
| inventory_movement | 库存 | 不可变库存变更流水及业务引用。 |
| cart | 购物车 | 每个消费者的购物车。 |
| cart_item | 购物车 | 购物车中的 SKU、数量和选中状态。 |
| coupon | 促销 | 优惠券规则、金额、有效期及发放数量。 |
| coupon_scope | 促销 | 优惠券适用商品/分类范围。 |
| user_coupon | 促销 | 已领取优惠券的归属、有效期和使用情况。 |
| order | 订单 | 订单状态及金额汇总。 |
| order_address | 订单 | 下单时收件人和地址快照。 |
| order_item | 订单 | 商品/SKU/价格等不可变订单明细快照。 |
| payment | 支付 | 订单和充值共用的支付单。 |
| payment_attempt | 支付 | 支付渠道尝试和渠道交易号。 |
| payment_webhook | 支付 | 支付回调幂等记录及处理状态。 |
| payment_refund | 支付 | 渠道退款记录。 |
| after_sale | 售后 | 消费者售后申请及处理结果。 |
| after_sale_item | 售后 | 售后申请涉及的订单商品及数量。 |
| shipment | 配送 | 订单物流公司和运单信息。 |
| shipment_event | 配送 | 物流轨迹事件记录。 |
| review | 评价 | 关联已购订单商品的评价。 |
| review_media | 评价 | 评价图片和媒体引用。 |
| user_favorite | 消费者 | 消费者商品收藏关系。 |
| user_browsing_history | 消费者 | 消费者商品浏览记录。 |
| user_search_history | 消费者 | 消费者搜索关键词记录。 |
| user_message | 消费者 | 站内消息和已读状态。 |
| wallet_account | 钱包 | 当前钱包余额和冻结余额。 |
| wallet_ledger | 钱包 | 不可变余额变更流水及变动后余额。 |
| wallet_recharge | 钱包 | 关联统一支付单的钱包充值业务单。 |
| wallet_withdrawal | 钱包 | 提现申请及收款信息。 |
| points_account | 积分 | 当前积分及冻结积分。 |
| points_ledger | 积分 | 不可变积分变动流水及变动后余额。 |
| admin_user | 后台管理 | 独立的后台员工账号。 |
| admin_session | 后台认证 | 后台员工登录会话，与消费者会话隔离并支持撤销和轮换。 |
| admin_role | 后台管理 | 后台角色定义。 |
| admin_permission | 后台管理 | 权限/菜单层级。 |
| admin_user_role | 后台管理 | 管理员与角色关联。 |
| admin_role_permission | 后台管理 | 角色与权限关联。 |
| article_category | 店铺内容 | 树形文章分类。 |
| article | 店铺内容 | 店铺文章和发布状态。 |
| banner | 店铺内容 | 平台、位置、跳转目标和展示状态。 |
| navigation | 店铺内容 | 店铺导航项目。 |
| shipping_carrier | 配送 | 快递公司目录。 |
| system_config | 系统 | 以唯一键保存的 JSON 系统配置。 |


