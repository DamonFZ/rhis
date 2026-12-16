# RHIS 数据库表结构文档

> 本文档记录当前运行数据库的最终表结构。2026-12-10 已根据 `rhis` 数据库 `information_schema.COLUMNS`、`STATISTICS`、`KEY_COLUMN_USAGE` 与 `REFERENTIAL_CONSTRAINTS` 逐项核对，并同步现有 Model 与 Migration。
>
> 每次新增或修改 Migration 后，必须同步更新此文件。字段类型中的 `unsigned`、长度和默认值以 MySQL 实际结构为准。

---

## 1. users（用户表 / 员工表）

| 字段名 | 类型 | 是否可为空 | 默认值 | 备注 |
| --- | --- | --- | --- | --- |
| id | bigint(20) unsigned | 否 | 自增 | 主键 |
| name | varchar(255) | 否 | - | 姓名 |
| username | varchar(255) | 是 | NULL | 用户名（唯一） |
| email | varchar(255) | 否 | - | 邮箱（唯一） |
| email_verified_at | timestamp | 是 | NULL | 邮箱验证时间 |
| password | varchar(255) | 否 | - | 密码 |
| position | varchar(100) | 是 | NULL | 职位 |
| resigned_at | date | 是 | NULL | 离职日期；非空表示已离职 |
| remember_token | varchar(100) | 是 | NULL | 记住我 Token |
| created_at | timestamp | 是 | NULL | 创建时间 |
| updated_at | timestamp | 是 | NULL | 更新时间 |

**唯一约束：** `username`、`email`

**关联关系：**
- 多对多 `departments`（通过 `department_user` 表）
- 多对多 `consumptionRecords`（通过 `consumption_record_user` 表）
- 多对多 `salesPackages`（通过 `patient_package_sales` 表）

---

## 2. departments（部门表）

| 字段名 | 类型 | 是否可为空 | 默认值 | 备注 |
| --- | --- | --- | --- | --- |
| id | bigint(20) unsigned | 否 | 自增 | 主键 |
| parent_id | bigint(20) unsigned | 否 | 0 | 父科室 ID，顶级科室为 0 |
| name | varchar(100) | 否 | - | 科室名称 |
| code | varchar(50) | 是 | NULL | 科室编码 |
| level | tinyint(3) unsigned | 否 | 1 | 科室层级 |
| sort | int(11) | 否 | 0 | 排序 |
| status | tinyint(3) unsigned | 否 | 1 | 状态：0-禁用，1-启用 |
| description | text | 是 | NULL | 科室描述 |
| created_at | timestamp | 是 | NULL | 创建时间 |
| updated_at | timestamp | 是 | NULL | 更新时间 |

**索引：** `parent_id`、`level`、`status`

**关联关系：**
- 自引用 `parent`（belongsTo）
- 自引用 `children`（hasMany）
- 多对多 `users`（通过 `department_user` 表）

---

## 3. department_user（部门-用户关联表）

| 字段名 | 类型 | 是否可为空 | 默认值 | 备注 |
| --- | --- | --- | --- | --- |
| id | bigint(20) unsigned | 否 | 自增 | 主键 |
| user_id | bigint(20) unsigned | 否 | - | 用户 ID |
| department_id | bigint(20) unsigned | 否 | - | 科室 ID |
| is_primary | tinyint(3) unsigned | 否 | 0 | 是否主科室：0-否，1-是 |
| created_at | timestamp | 否 | CURRENT_TIMESTAMP | 创建时间 |

**唯一约束：** `(user_id, department_id)`

**索引：** `department_id`、`is_primary`

---

## 4. rehab_packages（康复套餐字典表）

| 字段名 | 类型 | 是否可为空 | 默认值 | 备注 |
| --- | --- | --- | --- | --- |
| id | bigint(20) unsigned | 否 | 自增 | 主键 |
| package_code | varchar(50) | 否 | - | 套餐编码（唯一） |
| name | varchar(200) | 否 | - | 套餐名称 |
| description | text | 是 | NULL | 套餐描述 |
| price | decimal(10,2) | 否 | 0.00 | 套餐价格 |
| total_sessions | int(11) | 否 | 0 | 基础总次数，不包含活动赠送次数 |
| validity_days | int(11) | 否 | 0 | 购买后有效天数；与可延期天数共同参与到期日计算 |
| valid_start_date | date | 是 | NULL | 固定开始日期；当前购买/升级流程未据此做开售拦截，空表示不限制 |
| valid_end_date | date | 是 | NULL | 固定结束日期；优先于按购买日期推算的到期日，空表示无固定结束日期 |
| status | tinyint(3) unsigned | 否 | 1 | 状态：0-禁用，1-启用 |
| package_type | varchar(50) | 否 | single | 数据库默认 `single`；现有 Filament 表单写入中文值：单次、疗程卡、月卡、季卡、特惠次卡、单项服务 |
| original_price | decimal(10,2) | 否 | 0.00 | 原始价格 |
| average_price | decimal(10,2) | 否 | 0.00 | 均价 |
| is_extendable | tinyint(1) | 否 | 0 | 是否可延期 |
| extension_days | int(11) | 否 | 0 | 可延期天数 |
| is_shareable | tinyint(1) | 否 | 0 | 是否可共享 |
| service_commission | decimal(10,2) | 否 | 15.00 | 单次服务提成金额；现有划扣主流程优先读取 `commission_settings.service_commission` |
| created_at | timestamp | 是 | NULL | 创建时间 |
| updated_at | timestamp | 是 | NULL | 更新时间 |

**唯一约束：** `package_code`

**索引：** `status`

---

## 5. campaigns（营销活动表）

| 字段名 | 类型 | 是否可为空 | 默认值 | 备注 |
| --- | --- | --- | --- | --- |
| id | bigint(20) unsigned | 否 | 自增 | 主键 |
| name | varchar(255) | 否 | - | 活动名称 |
| start_date | datetime | 否 | - | 活动开始时间 |
| end_date | datetime | 否 | - | 活动结束时间 |
| is_active | tinyint(1) | 否 | 1 | 强制启停开关；生效活动还要求当前时间位于起止时间内 |
| created_at | timestamp | 是 | NULL | 创建时间 |
| updated_at | timestamp | 是 | NULL | 更新时间 |

**关联关系：** 多对多 `rehabPackages`（通过 `campaign_rehab_package` 表）。

---

## 5.1 campaign_rehab_package（营销活动-套餐关联表）

| 字段名 | 类型 | 是否可为空 | 默认值 | 备注 |
| --- | --- | --- | --- | --- |
| id | bigint(20) unsigned | 否 | 自增 | 主键 |
| campaign_id | bigint(20) unsigned | 否 | - | 活动 ID |
| rehab_package_id | bigint(20) unsigned | 否 | - | 康复套餐 ID |
| extra_count | int(11) | 否 | 0 | 每购买一份该套餐赠送的次数 |
| created_at | timestamp | 是 | NULL | 创建时间 |
| updated_at | timestamp | 是 | NULL | 更新时间 |

**唯一约束：** `(campaign_id, rehab_package_id)`

**外键：**
- `campaign_id` → `campaigns.id`（级联删除）
- `rehab_package_id` → `rehab_packages.id`（级联删除）

---

## 6. patient_profiles（客户档案表）

| 字段名 | 类型 | 是否可为空 | 默认值 | 备注 |
| --- | --- | --- | --- | --- |
| id | bigint(20) unsigned | 否 | 自增 | 主键 |
| wechat_openid | varchar(255) | 是 | NULL | 微信 OpenID（唯一） |
| bind_token | varchar(255) | 是 | NULL | 微信绑定 Token（唯一） |
| patient_id | varchar(255) | 否 | - | 客户编号（唯一） |
| name | varchar(255) | 否 | - | 姓名 |
| phone | varchar(255) | 是 | NULL | 联系电话 |
| join_date | date | 是 | NULL | 建档日期 |
| membership_no | varchar(255) | 是 | NULL | 会员号 |
| initial_symptoms | text | 是 | NULL | 初始症状 |
| created_at | timestamp | 是 | NULL | 创建时间 |
| updated_at | timestamp | 是 | NULL | 更新时间 |

**唯一约束：** `wechat_openid`、`bind_token`、`patient_id`

**关联关系：**
- 一对多 `physicalAssessments`（外键 `patient_profile_id`）
- 一对多 `imagingRecords`（外键 `patient_profile_id`）
- 一对多 `patientPackages`（外键 `patient_profile_id`）
- 一对多 `consumptionRecords`（外键 `patient_profile_id`）
- 一对多 `appointments`（外键 `patient_profile_id`）

---

## 7. patient_packages（客户套餐资产表）

| 字段名 | 类型 | 是否可为空 | 默认值 | 备注 |
| --- | --- | --- | --- | --- |
| id | bigint(20) unsigned | 否 | 自增 | 主键 |
| patient_profile_id | bigint(20) unsigned | 否 | - | 关联客户 ID |
| package_code | varchar(50) | 是 | NULL | 套餐编码 |
| package_type | varchar(50) | 是 | NULL | 套餐类型 |
| package_name | varchar(200) | 否 | - | 套餐名称；命中活动时可附带活动与赠送次数文案 |
| total_sessions | int(11) | 否 | 0 | 总次数；购买时包含活动赠送，升级时按现有升级规则累计 |
| remaining_sessions | int(11) | 否 | 0 | 剩余次数 |
| price | decimal(10,2) | 否 | 0.00 | 套餐价格 |
| original_price | decimal(10,2) | 否 | 0.00 | 原价 |
| average_price | decimal(10,2) | 否 | 0.00 | 均价 |
| status | varchar(20) | 否 | active | `active`-有效，`completed`-已用完/已完成，`upgraded`-已升级（旧套餐资产状态） |
| description | text | 是 | NULL | 套餐描述 |
| is_extendable | tinyint(1) | 否 | 0 | 是否可延期 |
| extension_days | int(11) | 否 | 0 | 可延期天数 |
| is_shareable | tinyint(1) | 否 | 0 | 是否可共享 |
| purchase_date | date | 是 | NULL | 购买日期；模型创建时未填则取当天 |
| expiry_date | date | 是 | NULL | 到期日期；NULL 表示无到期日（永久有效） |
| salesperson_id | bigint(20) unsigned | 是 | NULL | 销售归属员工 ID；多选销售时保存首位员工，完整分成以 `patient_package_sales` 为准 |
| sales_type | tinyint(4) | 是 | NULL | 销售提成类型：1-自主开发，2-康复续卡，3-协助开单 |
| sales_commission | decimal(10,2) | 否 | 0.00 | 本单销售提成总额；每位销售的实际分成以 `patient_package_sales.commission_amount` 为准 |
| created_at | timestamp | 是 | NULL | 创建时间 |
| updated_at | timestamp | 是 | NULL | 更新时间 |

**外键：**
- `patient_profile_id` → `patient_profiles.id`（级联删除）
- `salesperson_id` → `users.id`（删除时设为 NULL）

**索引：** `status`、`patient_profile_id`、`salesperson_id`

**关联关系：**
- 属于 `patient` / `patientProfile`（belongsTo，指向客户档案）
- 属于 `salesperson`（belongsTo，首位销售）
- 多对多 `salespersons`（通过 `patient_package_sales`，含每人分成）
- 一对多 `consumptionRecords`

---

## 8. patient_package_sales（套餐销售分成表）

| 字段名 | 类型 | 是否可为空 | 默认值 | 备注 |
| --- | --- | --- | --- | --- |
| id | bigint(20) unsigned | 否 | 自增 | 主键 |
| patient_package_id | bigint(20) unsigned | 否 | - | 客户套餐 ID |
| user_id | bigint(20) unsigned | 否 | - | 销售员工 ID |
| commission_amount | decimal(10,2) | 否 | 0.00 | 该员工分得的销售提成；多选销售时按业务规则平分 |
| created_at | timestamp | 是 | NULL | 创建时间 |
| updated_at | timestamp | 是 | NULL | 更新时间 |

**唯一约束：** `(patient_package_id, user_id)`

**索引：** `user_id`

**外键：**
- `patient_package_id` → `patient_packages.id`（级联删除）
- `user_id` → `users.id`（级联删除）

> 销售提成报表与导出必须从此表读取每位员工的分成，不能只依赖 `patient_packages.salesperson_id`。

---

## 9. consumption_records（消费/划扣记录表）

| 字段名 | 类型 | 是否可为空 | 默认值 | 备注 |
| --- | --- | --- | --- | --- |
| id | bigint(20) unsigned | 否 | 自增 | 主键 |
| patient_profile_id | bigint(20) unsigned | 是 | NULL | 关联客户 ID；散客/无档案开单时为空 |
| is_anonymous | tinyint(1) | 否 | 0 | 是否为无档案散客 |
| source_type | tinyint(4) | 否 | 0 | 开单类型：0-会员，1-体验 |
| amount | decimal(10,2) | 是 | NULL | 服务金额；散客/体验/单次收银时使用 |
| patient_package_id | bigint(20) unsigned | 是 | NULL | 关联客户套餐资产 ID；无套餐散客记录为空 |
| package_name | varchar(200) | 是 | NULL | 套餐名称；无档案体验通常为“单次体验” |
| deducted_sessions | int(11) | 否 | 1 | 本次扣减次数；升级结转流水可为 0 |
| remaining_sessions | int(11) | 否 | 0 | 扣减后的套餐剩余次数；无套餐记录为 0 |
| treatment_date | date | 否 | - | 康复/消费日期 |
| treatment_content | text | 是 | NULL | 康复内容或备注 |
| customer_signature_path | varchar(255) | 是 | NULL | 客户电子签名图片路径；API 上传后通常为 `signatures/Y-m-d/文件名.png`，完整 URL 通过 `ConsumptionRecord::customer_signature_url` 获取 |
| created_at | timestamp | 是 | NULL | 创建时间 |
| updated_at | timestamp | 是 | NULL | 更新时间 |

**外键：**
- `patient_profile_id` → `patient_profiles.id`（删除时设为 NULL）
- `patient_package_id` → `patient_packages.id`（删除时设为 NULL）

**索引：** `patient_profile_id`、`patient_package_id`

**关联关系：**
- 属于 `patient` / `patientProfile`
- 属于 `patientPackage`
- 多对多 `employees` / `users`（通过 `consumption_record_user`，含每人服务提成）

---

## 10. consumption_record_user（划扣记录-服务员工关联表）

| 字段名 | 类型 | 是否可为空 | 默认值 | 备注 |
| --- | --- | --- | --- | --- |
| id | bigint(20) unsigned | 否 | 自增 | 主键 |
| consumption_record_id | bigint(20) unsigned | 否 | - | 划扣记录 ID |
| user_id | bigint(20) unsigned | 否 | - | 服务员工/康复师 ID |
| commission_amount | decimal(10,2) | 否 | 0.00 | 分配给该员工的服务提成金额 |
| created_at | timestamp | 是 | NULL | 创建时间 |
| updated_at | timestamp | 是 | NULL | 更新时间 |

**索引：** `consumption_record_id`、`user_id`

**外键：**
- `consumption_record_id` → `consumption_records.id`（级联删除）
- `user_id` → `users.id`（级联删除）

---

## 11. physical_assessments（康复体态评估表）

| 字段名 | 类型 | 是否可为空 | 默认值 | 备注 |
| --- | --- | --- | --- | --- |
| id | bigint(20) unsigned | 否 | 自增 | 主键 |
| patient_profile_id | bigint(20) unsigned | 否 | - | 关联客户 ID |
| assessment_no | varchar(50) | 否 | - | 评估编号（唯一） |
| assessment_date | date | 否 | - | 评估日期 |
| assessment_type | tinyint(4) | 否 | 1 | 类型：1-初评，2-复评，3-末评 |
| height | decimal(5,2) | 是 | NULL | 身高（cm） |
| weight | decimal(5,2) | 是 | NULL | 体重（kg） |
| bmi | decimal(5,2) | 是 | NULL | BMI |
| body_fat_rate | decimal(5,2) | 是 | NULL | 体脂率（%） |
| circumference | json | 是 | NULL | 围度键值对象，7 个标准键；精确结构见 `docs/RHIS_API_CONTRACT.md` |
| flexibility | json | 是 | NULL | 柔软度键值对象，7 个标准键；值为好/一般/差 |
| posture_tags | json | 是 | NULL | 体态标签对象，14 个标准键；每键为多选字符串数组 |
| body_canvas_path | varchar(255) | 是 | NULL | 体态图谱文件路径 |
| remark | text | 是 | NULL | 备注 |
| status | tinyint(4) | 否 | 0 | 状态：0-草稿，1-已完成 |
| created_at | timestamp | 是 | NULL | 创建时间 |
| updated_at | timestamp | 是 | NULL | 更新时间 |

**唯一约束：** `assessment_no`

**外键：** `patient_profile_id` → `patient_profiles.id`（级联删除）

---

## 12. imaging_records（影像/康复记录表）

| 字段名 | 类型 | 是否可为空 | 默认值 | 备注 |
| --- | --- | --- | --- | --- |
| id | bigint(20) unsigned | 否 | 自增 | 主键 |
| patient_profile_id | bigint(20) unsigned | 否 | - | 关联客户 ID |
| record_no | varchar(50) | 否 | - | 记录编号（唯一） |
| record_type | tinyint(4) | 否 | 1 | 表单：1-康复前，2-康复后，3-康复中 |
| treatment_date | date | 否 | - | 康复日期 |
| photo_urls | json | 是 | NULL | 图片路径数组 |
| video_url | varchar(255) | 是 | NULL | 视频路径 |
| remark | text | 是 | NULL | 备注 |
| created_at | timestamp | 是 | NULL | 创建时间 |
| updated_at | timestamp | 是 | NULL | 更新时间 |

**唯一约束：** `record_no`

**外键：** `patient_profile_id` → `patient_profiles.id`（级联删除）

---

## 13. appointments（预约表）

| 字段名 | 类型 | 是否可为空 | 默认值 | 备注 |
| --- | --- | --- | --- | --- |
| id | bigint(20) unsigned | 否 | 自增 | 主键 |
| patient_profile_id | bigint(20) unsigned | 是 | NULL | 关联客户 ID；无档案预约时为空 |
| is_guest | tinyint(1) | 否 | 0 | 是否为无档案/散客预约 |
| guest_name | varchar(255) | 是 | NULL | 散客姓名；`is_guest=1` 时必填（由表单/API 校验） |
| therapist_id | bigint(20) unsigned | 是 | NULL | 康复师 ID；允许暂不指定 |
| start_time | datetime | 否 | - | 预约开始时间 |
| end_time | datetime | 否 | - | 预约结束时间 |
| remark | text | 是 | NULL | 预约备注 |
| status | tinyint(4) | 否 | 1 | 0-已取消，1-已预约，2-已履约 |
| created_at | timestamp | 是 | NULL | 创建时间 |
| updated_at | timestamp | 是 | NULL | 更新时间 |

**外键：**
- `patient_profile_id` → `patient_profiles.id`（删除时设为 NULL）
- `therapist_id` → `users.id`（级联删除）

**索引：** `(start_time, end_time)`、`(patient_profile_id, therapist_id)`、`therapist_id`

**关联关系：**
- 属于 `patientProfile`
- 属于 `therapist`（指向 users）

---

## 14. commission_settings（全局提成设置表）

| 字段名 | 类型 | 是否可为空 | 默认值 | 备注 |
| --- | --- | --- | --- | --- |
| id | bigint(20) unsigned | 否 | 自增 | 主键 |
| service_commission | decimal(10,2) | 否 | 15.00 | 单次服务提成（元） |
| sales_type_1_rate | decimal(5,2) | 否 | 3.00 | 自主开发销售提成比例（%） |
| sales_type_2_rate | decimal(5,2) | 否 | 1.00 | 康复续卡销售提成比例（%） |
| sales_type_3_rate | decimal(5,2) | 否 | 2.00 | 协助开单销售提成比例（%） |
| created_at | timestamp | 是 | NULL | 创建时间 |
| updated_at | timestamp | 是 | NULL | 更新时间 |

通常只有一条 ID=1 的记录，通过 Filament「设置 → 提成设置」维护。代码在设置记录缺失时使用上述默认比例/金额。

---

## 15. app_versions（Pad 应用版本表）

| 字段名 | 类型 | 是否可为空 | 默认值 | 备注 |
| --- | --- | --- | --- | --- |
| id | bigint(20) unsigned | 否 | 自增 | 主键 |
| platform | varchar(20) | 否 | android | 平台；当前仅 Android |
| version_name | varchar(50) | 否 | - | 版本名，如 `1.0.2`（对应 Flutter `+` 前） |
| version_code | int(10) unsigned | 否 | - | 版本号（对应 Flutter `+` 后），同一平台内唯一、递增，作为更新比对基准 |
| apk_path | varchar(255) | 否 | - | APK 在 `public` 磁盘的相对路径，如 `releases/rhis-pad-v1.0.2-3.apk` |
| apk_size | bigint(20) unsigned | 否 | 0 | APK 字节数；`apk_path` 变化且文件存在时由模型自动计算 |
| apk_sha256 | varchar(64) | 是 | NULL | APK SHA-256；由模型自动读取计算，用于下载完整性校验 |
| release_notes | text | 是 | NULL | 更新日志，支持多行 |
| is_force | tinyint(1) | 否 | 0 | 是否强制更新；开启后旧版本必须升级 |
| is_active | tinyint(1) | 否 | 1 | 是否发布生效；仅生效版本参与检测 |
| created_at | timestamp | 是 | NULL | 创建时间 |
| updated_at | timestamp | 是 | NULL | 更新时间 |

**唯一约束：** `(platform, version_code)`，名称 `app_versions_platform_version_unique`

**索引：** `platform`、`version_code`、`(platform, is_active, version_code)`

**说明：** APK 实体存放于 `storage/app/public/releases/`，不纳入 Git；下载统一经 `/api/v1/app/version/{id}/download` 流式返回，不直接暴露静态文件。

---

## 16. Laravel 系统表

### 16.1 password_reset_tokens（密码重置 Token 表）

| 字段名 | 类型 | 是否可为空 | 备注 |
| --- | --- | --- | --- |
| email | varchar(255) | 否 | 主键 |
| token | varchar(255) | 否 | Token |
| created_at | timestamp | 是 | 创建时间 |

### 16.2 failed_jobs（失败任务表）

| 字段名 | 类型 | 是否可为空 | 默认值 | 备注 |
| --- | --- | --- | --- | --- |
| id | bigint(20) unsigned | 否 | 自增 | 主键 |
| uuid | varchar(255) | 否 | - | 唯一标识 |
| connection | text | 否 | - | 连接名称 |
| queue | text | 否 | - | 队列名称 |
| payload | longtext | 否 | - | 任务数据 |
| exception | longtext | 否 | - | 异常信息 |
| failed_at | timestamp | 否 | CURRENT_TIMESTAMP | 失败时间 |

**唯一约束：** `uuid`

### 16.3 personal_access_tokens（API Token 表）

| 字段名 | 类型 | 是否可为空 | 默认值 | 备注 |
| --- | --- | --- | --- | --- |
| id | bigint(20) unsigned | 否 | 自增 | 主键 |
| tokenable_type | varchar(255) | 否 | - | 可认证模型类型 |
| tokenable_id | bigint(20) unsigned | 否 | - | 可认证模型 ID |
| name | varchar(255) | 否 | - | Token 名称；Pad 登录时通常为 device_name |
| token | varchar(64) | 否 | - | Token 哈希（唯一） |
| abilities | text | 是 | NULL | Sanctum 权限数组 JSON |
| last_used_at | timestamp | 是 | NULL | 最后使用时间 |
| expires_at | timestamp | 是 | NULL | 过期时间；当前 Pad 长期 Token 可为空 |
| created_at | timestamp | 是 | NULL | 创建时间 |
| updated_at | timestamp | 是 | NULL | 更新时间 |

**唯一约束：** `token`

**索引：** `(tokenable_type, tokenable_id)`

### 16.4 migrations（迁移记录表）

| 字段名 | 类型 | 是否可为空 | 默认值 | 备注 |
| --- | --- | --- | --- | --- |
| id | int(10) unsigned | 否 | 自增 | 主键 |
| migration | varchar(255) | 否 | - | 迁移文件名 |
| batch | int(11) | 否 | - | 执行批次 |

---

## 已删除的表

- `charge_items`（收费项目表）：2026-04-17 移除，相关功能整合至康复套餐表。
- `icd_codes`：当前运行数据库与现有 Migration 均不存在；旧版本文档中的该章节已删除。

---

## 表关联关系总览

```text
users ────────< department_user >─────── departments
  │
  ├────────────< consumption_record_user >─────── consumption_records
  │                                                   │
  └────────────< patient_package_sales >──────────────┤
                                                      │
rehab_packages ──< campaign_rehab_package >── campaigns
                                                      │
patient_profiles ────< patient_packages ──────────────┘
       │                    │
       │                    └────< consumption_records
       │
       ├───────< physical_assessments
       ├───────< imaging_records
       └───────< appointments >──── users（therapist_id）
```

**设计说明：**
- **资产与流水分离：** `patient_packages` 是客户套餐资产，`consumption_records` 是消费/划扣流水。
- **销售分成与服务提成分离：** 销售分成在 `patient_package_sales`，康复师服务提成在 `consumption_record_user`。
- **会员与散客兼容：** 散客消费允许 `patient_profile_id` 为空并设置 `is_anonymous=1`；无档案预约允许 `patient_profile_id` 为空并设置 `is_guest=1`、保存 `guest_name`。
- **永久有效表达：** `patient_packages.expiry_date=NULL` 表示没有到期日；`rehab_packages.valid_end_date` 是字典套餐的固定销售/有效截止日期，二者不可混用。

---

*最后核对：2026-12-16*
