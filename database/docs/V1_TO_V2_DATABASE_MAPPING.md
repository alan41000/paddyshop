# V1 → V2 数据库映射

已盘点 V1 安装 SQL 中全部 35 条 `CREATE TABLE` 定义，并结合 API/Admin 控制器与模型中的账户、商品、购物车、优惠券、订单、支付、钱包、内容、评价、权限和消息使用情况判断业务用途。“重构”表示能力保留并调整结构，不代表可以不经核对直接逐行导入历史数据。

| V1 原表 | V2 对应表 | 处理方式与原因 | 历史数据注意事项 |
|---|---|---|---|
| article | article | 重构内容表，规范时间字段和分类关系。 | Unix 秒时间转 UTC；保留文章 HTML 内容。 |
| article_category | article_category | 保留并重构分类树。 | 如需保留旧 ID，先验证父子引用。 |
| banner | banner | 重构，明确平台、位置和跳转目标。 | 映射平台和事件编码。 |
| cart | cart、cart_item | 拆分购物车主表和商品行，明确 SKU 关系。 | 解析旧 SKU JSON；处理已不存在的 SKU。 |
| config | system_config | 重命名并改用 JSON 配置值。 | 谨慎转换值的序列化格式；密钥应轮换。 |
| delivery | shipping_carrier | 重构为快递公司目录。 | 映射名称/代码；确认旧配送方式语义。 |
| goods | goods | 重构商品表；不再保存可能与 SKU 冲突的总库存及价格字符串。 | 将价格区间规范到 SKU；核对品牌 ID。 |
| goods_category | goods_category | 重构分类树。 | 保留分类层级，并确认导航标记是否仍使用。 |
| goods_category_join | goods_category_link | 重构为商品分类多对多关联。 | 导入前去重。 |
| goods_comments | review | 重构评价并关联订单商品。 | 无法匹配订单商品的历史评价需单独处理。 |
| goods_photo | goods_media | 重构商品媒体列表。 | 规范图片 URL 和排序。 |
| goods_sku_attribute | goods_sku | 合并到 SKU 的 `spec_values` JSON 字段。 | 转换规格 JSON 形状并逐条检查 SKU。 |
| goods_sku_value | goods_sku、inventory | SKU 价格/编码归入 SKU，库存归入库存表。 | 核对 SKU 身份和库存差异。 |
| navigation | navigation | 重构店铺导航。 | 映射事件类型和值编码。 |
| order | order | 重构订单主表，明确金额汇总、状态和生命周期时间。 | 时间转换、状态映射、核对金额合计。 |
| order_address | order_address | 保留并重构不可变地址快照。 | 复制姓名和地址文本，不能只留当前地址 ID。 |
| order_detail | order_item | 重构订单明细并保存商品快照。 | 原样保留旧标题、SKU、价格和数量。 |
| pay_log | payment、payment_attempt、payment_webhook | 拆分支付业务单、渠道尝试和回调幂等记录。 | 核对业务类型及渠道交易号。 |
| permission_admin | admin_user、admin_user_role、admin_session | 拆分后台员工账号、角色关系和独立会话。 | 旧密码需重置或采用批准的重新哈希方案；旧 Token 全部失效，要求重新登录，不把明文 Token 迁入会话表。 |
| permission_menu | admin_permission | 重构权限/菜单层级及权限键。 | 映射平台/类型编码并检查权限键重复。 |
| permission_role | admin_role、admin_role_permission | 拆分角色定义及角色权限关联。 | 将 `menu_ids` JSON 解析为关联记录。 |
| region | region | 重构地区字典。 | V1 SQL 含地区数据；本次仅交付结构，不复制地区行。 |
| user | user、user_identity、user_session | 拆分消费者资料、第三方登录身份和独立会话。 | 不直接复制旧密码；旧 Token 全部失效并要求重新登录，不把明文 Token 迁入会话表；规范第三方身份编号。 |
| user_address | user_address | 重构消费者地址簿。 | 校验地区 ID 并保留文字地址。 |
| user_favorites | user_favorite | 重构为消费者/商品复合关系。 | 消费者与商品对去重。 |
| user_message | user_message | 重构站内消息。 | 映射业务类型和已读状态。 |
| user_search | user_search_history | 重构搜索记录。 | 为历史搜索制定保留期限。 |
| wallet | wallet_account | 重构余额账户。 | 迁移前用钱包日志核对余额。 |
| wallet_log | wallet_ledger | 重构为不可变资金流水。 | 核对增减方向及每笔变动后的余额序列。 |
| wallet_recharge | wallet_recharge、payment | 充值业务单关联统一支付结构。 | 核对已支付金额和渠道引用。 |
| wallet_withdraw | wallet_withdrawal | 重命名并规范提现申请。 | 保护收款信息；核对状态及未完成申请。 |
| wallet_withdraw_channel | wallet_withdrawal | 收款渠道信息合并进提现记录。 | 映射渠道/账户数据；限制访问并在应用层加密。 |
| goods_history | user_browsing_history | 重命名并规范浏览历史。 | 制定保留策略并保留浏览顺序。 |
| coupon | coupon、coupon_scope | 将 JSON 适用范围拆为规范关联行。 | 解析目标 ID 并核对已发放数量。 |
| coupon_user | user_coupon | 重构优惠券领取、归属和使用记录。 | 映射状态、时间和订单引用。 |

V2 新增且 V1 无直接同名表：`inventory_movement`、`payment_webhook`、`after_sale`、`after_sale_item`、`shipment`、`shipment_event`、`review_media`、`points_account`、`points_ledger`、`user_session`、`admin_session`。新增能力分别为库存审计/预占、支付回调幂等、售后处理、物流跟踪、评价媒体、账本化积分，以及消费者/后台分离的可撤销会话。V1 仅有部分订单退款字段和消费者积分余额，未形成完整流程；V1 账户表中的旧 Token 不迁移，要求用户重新登录。V1 没有品牌表，品牌由 V2 的 `goods.brand_id` 表达。V1 的 `goods_sku_attribute` 与 `goods_sku_value` 合并到 `goods_sku`；角色菜单 JSON 规范化为关联表。没有 V1 表被静默遗漏。


