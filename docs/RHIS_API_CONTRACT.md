# RHIS Android Pad API 契约

> 版本：Phase 1 / v1
> 更新日期：2026-12-11
> 适用端：门店共用 Android Pad（Flutter）
> 维护规则：以后每新增、修改或废弃任何 `/api/v1` 接口，必须在同一次代码变更中同步更新本文档。

---

## 1. 基础约定

### 1.1 Base URL

```text
https://kf.neighbors.org.cn/api/v1
```

当前本地开发配置：

```text
http://rhis.damon.com/api/v1
```

Android 模拟器访问宿主机服务时，通常需要将正式域名换成模拟器可访问的宿主机地址，例如 `10.0.2.2`；具体以部署环境为准。不要把本地开发域名或 Token 写入生产安装包。

### 1.2 请求格式

除文件上传外，请求统一使用：

```http
Content-Type: application/json
Accept: application/json
```

需要登录的接口使用：

```http
Authorization: Bearer <access_token>
```

Token 来自登录响应的 `data.access_token`。Sanctum Token 只在创建时返回明文，服务端仅保存哈希。

### 1.3 时间、日期与数值

| 类型 | 格式/实际表现 | 示例 |
| --- | --- | --- |
| 日期 | `YYYY-MM-DD` | `2026-12-10` |
| ISO 时间 | ISO 8601，应用时区序列化 | `2026-12-10T13:00:00+08:00` |
| 金额、decimal | JSON **字符串**，避免浮点精度丢失 | `"500.00"` |
| 次数、ID、枚举 | JSON number | `12` |
| 布尔 | JSON boolean | `false` |
| 空值 | `null`，不是空字符串 | `"expiry_date": null` |

> 客户端解析金额和围度时应使用 `Decimal` 或先按字符串处理，不要直接假设为 JSON number。

---

## 2. 统一响应格式

### 2.1 成功响应

```json
{
  "code": 0,
  "message": "ok",
  "data": {}
}
```

| 字段 | 类型 | 说明 |
| --- | --- | --- |
| code | int | `0` 表示业务成功 |
| message | string | 成功提示，可能因接口不同而变化；客户端不应依赖固定文案做逻辑判断 |
| data | object/array/null | 业务数据；无返回数据时为 `null` |

HTTP 状态码与业务 `code`：查询、更新和登录成功为 `200`；Phase 1 的创建预约、新建客户、购卡、升级、会员划扣和体验开单为 `201`。客户端应以 HTTP 状态码和 `code=0` 共同判断成功。

### 2.2 错误响应

```json
{
  "code": 422,
  "message": "请求参数校验失败",
  "data": {
    "errors": {
      "account": ["请输入账号或邮箱"],
      "password": ["请输入密码"]
    }
  }
}
```

| HTTP 状态 / code | 场景 | `data` 说明 |
| --- | --- | --- |
| 401 | 未传 Token、Token 无效、Token 已注销 | 通常为 `null` |
| 403 | 已离职、无权限或 Token 缺少所需 ability | 通常为 `null` |
| 404 | 接口不存在或请求的模型资源不存在 | 通常为 `null` |
| 422 | 参数校验失败 | `data.errors` 为字段到错误消息数组的映射 |
| 405 | 请求方法不被允许 | 通常为 `null` |
| 429 | 请求过于频繁/超过登录限流 | 通常为 `null`；客户端按 `Retry-After` 退避 |
| 500 | 服务器内部异常 | 通常为 `null`；生产环境不返回异常堆栈 |

已对 `api/*` 的 401、403、404、405、422、429、500 做 JSON 处理，不返回 HTML 登录跳转；429 仍保留 Laravel 的 `Retry-After` 等限流响应头。模型绑定不存在、套餐不属于客户均按 404 处理；会员套餐跨客户、余额不足等写单业务冲突在当前实现中返回 422，具体见各接口。

### 2.3 分页约定

客户列表、消费流水列表、评估列表和影像记录列表使用：

```json
{
  "list": [],
  "pagination": {
    "current_page": 1,
    "per_page": 15,
    "total": 0,
    "last_page": 1
  }
}
```

`page` 从 1 开始；`last_page` 在无数据时可能为 1。预约看板为不分页数组，不能套用 `list` 包装。

---

## 3. 鉴权与设备

### 3.1 权限 abilities

登录只签发以下 5 项能力：

```text
pad:appointments
pad:patients
pad:consumptions
pad:assessments
pad:imaging
```

明确不包含：

- 删除客户、套餐、评估、影像或预约的权限；
- 套餐购买/升级之外的系统设置权限；
- 提成报表、导出、用户与科室管理权限；
- 任意 `*` 通配权限。

`/auth/me`、`/auth/logout`、`/dictionaries/init` 只要求有效 Pad Token。`/tools/spine-mapping` 同样只要求有效 Pad Token，不限制具体业务 ability。Phase 1 的预约、客户、消费接口分别使用 `ability:pad:appointments`、`ability:pad:patients`、`ability:pad:consumptions`；Phase 2/3 的评估、影像接口分别使用 `ability:pad:assessments`、`ability:pad:imaging`。这里的 `ability` 表示“具备列出的任意一项权限即可访问该路由”，当前每条业务路由只传一项。

Token 当前不设置固定过期时间（`expires_at=null`），属于长期设备 Token。员工被标记离职后禁止登录；其旧 Token 访问受保护接口时会返回 403，并删除当前 Token。`resigned_at` 非空即视为已离职，包括登记为未来离职日期的记录。

---

## 4. 接口清单

| 方法 | 路径 | 鉴权 | 用途 |
| --- | --- | --- | --- |
| POST | `/auth/login` | 无 | 账号/邮箱 + 密码登录 |
| POST | `/auth/logout` | Bearer | 注销当前设备 Token |
| GET | `/auth/me` | Bearer | 当前账号、设备及权限 |
| GET | `/dictionaries/init` | Bearer | Pad 启动基础字典 |
| GET | `/appointments` | `pad:appointments` | 预约看板列表 |
| POST | `/appointments` | `pad:appointments` | 创建预约 |
| PUT | `/appointments/{id}` | `pad:appointments` | 更新预约 |
| PATCH | `/appointments/{id}/status` | `pad:appointments` | 快捷变更预约状态 |
| GET | `/patients` | `pad:patients` | 客户分页搜索及套餐聚合 |
| POST | `/patients` | `pad:patients` | 新建客户档案 |
| GET | `/patients/{id}` | `pad:patients` | 客户详情、全部套餐及最近流水 |
| POST | `/patients/{id}/packages/purchase` | `pad:patients` | 购买套餐 |
| POST | `/patients/{id}/packages/{packageId}/upgrade` | `pad:patients` | 升级/续充套餐 |
| GET | `/consumptions` | `pad:consumptions` | 消费/体验流水分页 |
| POST | `/consumptions/deduct` | `pad:consumptions` | 会员快速划扣 |
| POST | `/consumptions/anonymous` | `pad:consumptions` | 无档案体验开单 |
| GET | `/assessments` | `pad:assessments` | 全局近期评估分页列表 |
| GET | `/patients/{patientId}/assessments` | `pad:assessments` | 指定客户的评估记录列表 |
| GET | `/assessments/{id}` | `pad:assessments` | 单条评估完整详情 |
| POST | `/patients/{patientId}/assessments` | `pad:assessments` | 为客户新建评估记录（草稿/已完成） |
| PUT | `/assessments/{id}` | `pad:assessments` | 更新评估记录 |
| POST | `/assessments/{id}` | `pad:assessments` | 更新评估记录（multipart + `_method=PUT`） |
| POST | `/patients/{patientId}/assessments/compare` | `pad:assessments` | 同一客户 2–5 条评估的成效对比聚合 |
| GET | `/imaging` | `pad:imaging` | 全局近期影像记录分页列表 |
| GET | `/patients/{patientId}/imaging` | `pad:imaging` | 客户影像记录列表及前/后/中计数 |
| GET | `/patients/{patientId}/imaging/compare` | `pad:imaging` | 任意两条影像记录 6 视角对比；不足 2 条返回 200 结构化提示 |
| GET | `/imaging/{id}` | `pad:imaging` | 单条影像记录完整详情 |
| POST | `/patients/{patientId}/imaging` | `pad:imaging` | 新建影像记录（分视角照片 + 视频） |
| PUT | `/imaging/{id}` | `pad:imaging` | 更新影像记录 |
| POST | `/imaging/{id}` | `pad:imaging` | 更新影像记录（multipart 兼容） |
| GET | `/tools/spine-mapping` | Bearer（任意 Pad Token） | 脊柱-内脏神经映射完整数据 |
| GET | `/app/version/check` | **公开，无需 Token** | Pad OTA 版本检测 |
| GET | `/app/version/{id}/download` | **公开，无需 Token** | APK 流式下载 |

以下路径均相对于 `/api/v1`。除登录、OTA 版本检测/下载、注销、`me` 和初始化字典外，表中业务接口还要求 Token 具备对应 ability；缺少权限返回 403。

---

### 4.1 登录

`POST /auth/login`

无需 Bearer。同一 IP 每分钟最多 10 次登录请求。

#### 请求体

| 字段 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| account | string | 是 | `username` 或 `email`，精确匹配，最长 255 |
| password | string | 是 | 明文密码，仅用于本次登录请求，最长 255 |
| device_name | string | 否 | 设备名称，最长 255；不传为 `门店 Pad`，建议传“门店1号Pad” |

```json
{
  "account": "pad_doctor",
  "password": "secret123",
  "device_name": "门店1号Pad"
}
```

#### 成功响应 `200`

```json
{
  "code": 0,
  "message": "登录成功",
  "data": {
    "token_type": "Bearer",
    "access_token": "12|examplePlainTextToken",
    "expires_at": null,
    "device_name": "门店1号Pad",
    "abilities": [
      "pad:appointments",
      "pad:patients",
      "pad:consumptions",
      "pad:assessments",
      "pad:imaging"
    ],
    "user": {
      "id": 7,
      "name": "冯峻峰",
      "username": "fengjf",
      "email": "doctor@example.com",
      "position": "康复师",
      "resigned_at": null
    }
  }
}
```

说明：

- `expires_at=null` 表示长期 Token；
- `access_token` 只在登录响应中出现，客户端应安全保存；
- `username`、`position`、`resigned_at` 可能为 `null`；
- 每次登录都会创建一个新 Token，不会顶掉同一账号的其他设备。

#### 失败响应

参数缺失：`422`，`code=422`。

账号不存在或密码错误：

```json
{
  "code": 401,
  "message": "账号或密码错误",
  "data": null
}
```

已离职：

```json
{
  "code": 403,
  "message": "该员工已离职，禁止登录 Pad",
  "data": null
}
```

---

### 4.2 注销当前设备

`POST /auth/logout`

需要 Bearer。只删除当前请求使用的 Token，不删除该员工其他 Pad 的 Token。

#### 请求体

无。不要在 body 中传 Token；Token 只放在 Authorization Header。

#### 成功响应 `200`

```json
{
  "code": 0,
  "message": "已退出登录",
  "data": null
}
```

注销后当前 Token 立即失效，再调用 `/auth/me` 返回 401。

---

### 4.3 获取当前登录信息

`GET /auth/me`

需要 Bearer。

#### 成功响应 `200`

```json
{
  "code": 0,
  "message": "ok",
  "data": {
    "user": {
      "id": 7,
      "name": "冯峻峰",
      "username": "fengjf",
      "email": "doctor@example.com",
      "position": "康复师",
      "resigned_at": null
    },
    "device_name": "门店1号Pad",
    "abilities": [
      "pad:appointments",
      "pad:patients",
      "pad:consumptions",
      "pad:assessments",
      "pad:imaging"
    ],
    "last_used_at": "2026-12-10T13:05:00+08:00",
    "expires_at": null
  }
}
```

`last_used_at` 在 Token 从未使用时可能为 `null`；Sanctum 更新该时间存在分钟级节流，不应把它当作每次请求的精确审计时间。

---

### 4.4 Pad 初始化字典

`GET /dictionaries/init`

需要 Bearer。一次性返回员工、套餐、活动、评估和基础枚举，减少 Pad 首屏请求数。

#### 成功响应 `200`

以下为结构示例。实际列表可能为空；空列表为 `[]`，不是 `null`。

```json
{
  "code": 0,
  "message": "ok",
  "data": {
    "employees": [
      {
        "id": 7,
        "name": "冯峻峰",
        "username": null,
        "position": null,
        "resigned_at": null
      }
    ],
    "rehab_packages": [
      {
        "id": 1,
        "package_code": "A001",
        "name": "骨疗全套单次",
        "description": "套餐说明",
        "price": "500.00",
        "total_sessions": 1,
        "validity_days": 0,
        "valid_start_date": null,
        "valid_end_date": null,
        "package_type": "单次",
        "original_price": "500.00",
        "average_price": "0.00",
        "is_extendable": false,
        "extension_days": 0,
        "is_shareable": false,
        "service_commission": "0.00"
      }
    ],
    "campaigns": [
      {
        "id": 2,
        "name": "十二月活动",
        "start_date": "2026-12-01T00:00:00+08:00",
        "end_date": "2026-12-31T23:59:59+08:00",
        "rules": [
          {
            "rehab_package_id": 1,
            "rehab_package_name": "骨疗全套单次",
            "extra_count": 2
          }
        ]
      }
    ],
    "assessment_dictionary": {
      "assessment_types": [
        { "value": 1, "label": "初评" },
        { "value": 2, "label": "复评" },
        { "value": 3, "label": "末评" }
      ],
      "statuses": [
        { "value": 0, "label": "草稿" },
        { "value": 1, "label": "已完成" }
      ],
      "basic_measurements": [
        { "key": "height", "label": "身高", "unit": "cm" },
        { "key": "weight", "label": "体重", "unit": "kg" },
        { "key": "bmi", "label": "BMI", "unit": null },
        { "key": "body_fat_rate", "label": "体脂率", "unit": "%" }
      ],
      "circumference": {
        "unit": "cm",
        "fields": [
          { "key": "chest", "label": "胸围" },
          { "key": "waist", "label": "腰围" },
          { "key": "hip", "label": "臀围" },
          { "key": "left_arm", "label": "左臂围" },
          { "key": "right_arm", "label": "右臂围" },
          { "key": "left_thigh", "label": "左大腿围" },
          { "key": "right_thigh", "label": "右大腿围" }
        ]
      },
      "flexibility": {
        "options": ["好", "一般", "差"],
        "fields": [
          { "key": "trunk", "label": "躯干", "options": ["好", "一般", "差"] },
          { "key": "hamstrings", "label": "腘绳肌", "options": ["好", "一般", "差"] },
          { "key": "iliopsoas", "label": "髂腰肌群", "options": ["好", "一般", "差"] },
          { "key": "quadriceps", "label": "股四头肌", "options": ["好", "一般", "差"] },
          { "key": "calf", "label": "小腿肌群", "options": ["好", "一般", "差"] },
          { "key": "shoulder_1", "label": "肩部1", "options": ["好", "一般", "差"] },
          { "key": "shoulder_2", "label": "肩部2", "options": ["好", "一般", "差"] }
        ]
      },
      "posture_tags": {
        "multiple": true,
        "views": [
          {
            "view": "side",
            "label": "体态评估-侧面",
            "fields": [
              { "key": "side_head", "label": "头部", "options": ["中立位", "前引", "后仰"] },
              { "key": "side_cervical", "label": "颈椎", "options": ["中心轴", "过于前曲", "强直"] },
              { "key": "side_scapula", "label": "肩胛骨", "options": ["中立位", "内旋"] },
              { "key": "side_thoracic", "label": "胸椎", "options": ["中心轴", "过于后凸", "强直"] },
              { "key": "side_lumbar", "label": "腰椎", "options": ["中心轴", "过于前曲", "强直"] },
              { "key": "side_pelvis", "label": "骨盆", "options": ["中立位", "前倾", "后倾"] },
              { "key": "side_knee", "label": "膝关节", "options": ["中立位", "超伸"] }
            ]
          },
          {
            "view": "back",
            "label": "体态评估-背面",
            "fields": [
              { "key": "back_cervical", "label": "颈椎", "options": ["中立位", "前倾", "旋转"] },
              { "key": "back_shoulder", "label": "肩部", "options": ["中立位", "右高", "左高"] },
              { "key": "back_scapula", "label": "肩胛骨", "options": ["中立位", "前引", "后缩"] },
              { "key": "back_thoracolumbar", "label": "胸腰椎", "options": ["中立位", "S形", "C形"] },
              { "key": "back_pelvis", "label": "骨盆", "options": ["中立位", "右侧倾", "左侧倾"] },
              { "key": "back_knee", "label": "膝关节", "options": ["中立位", "膝外翻", "膝内翻"] },
              { "key": "back_foot", "label": "足弓", "options": ["有足弓", "扁平足", "高足弓"] }
            ]
          }
        ]
      }
    },
    "appointment_statuses": [
      { "value": 0, "label": "已取消" },
      { "value": 1, "label": "已预约" },
      { "value": 2, "label": "已履约" }
    ],
    "consumption_source_types": [
      { "value": 0, "label": "会员" },
      { "value": 1, "label": "体验" }
    ]
  }
}
```

#### 数据口径

- `employees`：仅 `resigned_at IS NULL` 的员工，按 ID 升序；不按科室过滤。
- `rehab_packages`：仅 `status=1`，按 ID 升序；`total_sessions` 是套餐基础次数，不包含活动赠送。
- `campaigns`：仅 `is_active=1` 且当前时间位于 `start_date` 与 `end_date` 之间；`rules` 只包含活动关联套餐及 `extra_count`。
- `valid_end_date` 是康复套餐字典的固定有效截止日期，`null` 不代表客户套餐一定永久有效；客户购买后的到期日需结合 `validity_days`、`extension_days` 和购买日期计算。
- `package_type` 历史数据存在中文枚举值（如“单次”“疗程卡”），不要只按数据库默认英文值做 `switch`。
- 字典接口不返回提成比例、销售提成金额或员工服务提成设置。

---

## 4.5 预约看板 API

所有预约接口要求 `pad:appointments`。

### 4.5.1 预约列表

`GET /appointments`

#### Query 参数

| 参数 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| start_date | date | 否 | 开始日期下限，`YYYY-MM-DD`，包含当天 00:00:00 |
| end_date | date | 否 | 开始日期上限，包含当天 23:59:59；不得早于 start_date |
| therapist_id | int | 否 | 康复师用户 ID，必须存在 |
| status | int | 否 | `0` 已取消、`1` 已预约、`2` 已履约 |

列表**不分页**，按 `start_time`、`id` 升序返回，`data` 为数组。

```http
GET /api/v1/appointments?start_date=2026-12-11&end_date=2026-12-11&therapist_id=7&status=1
Authorization: Bearer <token>
```

```json
{
  "code": 0,
  "message": "ok",
  "data": [
    {
      "id": 31,
      "patient_profile_id": null,
      "client_name": "赵散客 (无档案)",
      "is_guest": true,
      "guest_name": "赵散客",
      "therapist_id": 7,
      "therapist": {
        "id": 7,
        "name": "王康复师",
        "username": "wang",
        "position": "康复师"
      },
      "start_time": "2026-12-11T09:00:00+08:00",
      "end_time": "2026-12-11T10:00:00+08:00",
      "status": 1,
      "status_label": "已预约",
      "remark": "首次到店",
      "created_at": "2026-12-10T15:00:00+08:00",
      "updated_at": "2026-12-10T15:00:00+08:00"
    }
  ]
}
```

会员预约的 `client_name` 为客户姓名，不追加“(无档案)”；`therapist_id` 和 `therapist` 均可为 `null`。

### 4.5.2 创建预约

`POST /appointments`，成功 `201`。

| 字段 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| is_guest | bool | 是 | `true` 为无档案预约，`false` 为会员预约 |
| guest_name | string | 条件必填 | `is_guest=true` 时必填，最长 255 |
| patient_profile_id | int | 条件必填 | `is_guest=false` 时必填，客户必须存在 |
| therapist_id | int/null | 否 | 康复师用户 ID |
| start_time | datetime | 是 | 可被 `strtotime` 解析的日期时间，建议 ISO 8601 或 `Y-m-d H:i:s` |
| end_time | datetime | 是 | 必须晚于 start_time |
| status | int | 否 | 默认 `1`；只能为 0、1、2 |
| remark | string/null | 否 | 最长 5000 |

```json
{
  "is_guest": true,
  "guest_name": "赵散客",
  "therapist_id": 7,
  "start_time": "2026-12-11 09:00:00",
  "end_time": "2026-12-11 10:00:00",
  "remark": "首次到店"
}
```

服务端会将散客的 `patient_profile_id` 置为 `null`，将会员的 `guest_name` 置为 `null`。未传 `status` 时显式保存为 `1`。响应 `data` 为单个预约对象，结构同列表项。

### 4.5.3 更新预约

`PUT /appointments/{id}`，成功 `200`。

支持只提交需要修改的字段；未提交字段沿用原预约。若切换会员/散客类型，必须同时提供新类型所需的 `patient_profile_id` 或 `guest_name`。例如：

```json
{
  "is_guest": false,
  "patient_profile_id": 12,
  "guest_name": null
}
```

时间字段若提交，仍须满足结束时间晚于开始时间（与原值合并后校验）。资源不存在返回 404；参数错误返回 422。

### 4.5.4 快捷状态流转

`PATCH /appointments/{id}/status`，成功 `200`。

```json
{ "status": 2 }
```

| status | 含义 |
| --- | --- |
| 0 | 已取消 |
| 1 | 已预约 |
| 2 | 已履约 |

响应为更新后的预约对象。Phase 1 不限制状态流转方向，例如已取消可直接改回已预约；客户端应按业务需要二次确认。

#### 校验错误示例

```json
{
  "code": 422,
  "message": "请求参数校验失败",
  "data": {
    "errors": {
      "guest_name": ["无档案预约必须填写散客姓名"],
      "end_time": ["结束时间必须晚于开始时间"]
    }
  }
}
```

更新接口按“提交字段 + 原记录”合并后校验客户/散客条件和起止时间，因此只延后 `start_time` 导致不满足结束时间时同样返回 422。`is_guest` 支持 JSON 布尔；multipart 表单可传 `true`/`false`、`1`/`0`。

---

## 4.6 客户档案、套餐与购卡升级 API

所有接口要求 `pad:patients`。不提供删除客户或删除客户套餐接口。

### 4.6.1 客户列表与聚合

`GET /patients`

| Query 参数 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| keyword | string | 否 | 模糊匹配姓名、电话、客户编号；最多 100 字符，`%`/`_` 按普通字符处理 |
| has_imaging | int | 否 | `1` 仅返回至少有 1 条影像记录的客户，并按 `imaging_records_count` 倒序；`0` 或不传不限制。供「发起对比 → 选择客户」弹窗使用 |
| page | int | 否 | 默认 1 |
| per_page | int | 否 | 默认 15，范围 1–100 |

```http
GET /api/v1/patients?keyword=13800138000&page=1&per_page=15
```

```json
{
  "code": 0,
  "message": "ok",
  "data": {
    "list": [
      {
        "id": 12,
        "patient_id": "LS202612110042",
        "name": "张客户",
        "phone": "13800138000",
        "join_date": "2026-12-11",
        "membership_no": null,
        "initial_symptoms": "腰部不适",
        "active_packages": [
          {
            "id": 55,
            "package_code": "A001",
            "package_name": "十次康复卡",
            "package_type": "疗程卡",
            "total_sessions": 12,
            "remaining_sessions": 8,
            "used_sessions": 4,
            "price": "1000.00",
            "original_price": "1200.00",
            "average_price": "83.33",
            "status": "active",
            "is_active": true,
            "purchase_date": "2026-12-01",
            "expiry_date": null,
            "is_permanent": true,
            "salesperson_id": 7,
            "sales_type": 1,
            "sales_commission": "30.00",
            "sales_employees": [],
            "created_at": "2026-12-01T10:00:00+08:00"
          }
        ],
        "active_package_count": 1,
        "imaging_records_count": 6,
        "total_remaining_sessions": 8,
        "last_treatment_date": "2026-12-10"
      }
    ],
    "pagination": {
      "current_page": 1,
      "per_page": 15,
      "total": 1,
      "last_page": 1
    }
  }
}
```

有效套餐与 Web 模型口径一致：`status=active`、`remaining_sessions>0`，且 `expiry_date` 为 `null` 或不早于今天。`last_treatment_date` 取该客户消费记录的最大康复日期，没有记录时为 `null`。`imaging_records_count` 为该客户全部影像记录数（含康复前/中/后），由 `withCount('imagingRecords')` 聚合返回，无影像时为 `0`；默认排序仍为客户 ID 倒序，仅当 `has_imaging=1` 时追加影像数倒序。

### 4.6.2 新建客户

`POST /patients`，成功 `201`。

| 字段 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| name | string | 是 | 姓名，最长 255 |
| patient_id | string | 否 | 客户编号；不传时由后端生成，传则必须唯一 |
| phone | string | 否 | 电话，最长 255；建议按字符串提交，避免丢失前导 0 或被科学计数法转换 |
| join_date | date | 否 | `YYYY-MM-DD`，默认今天 |
| membership_no | string | 否 | 会员号 |
| initial_symptoms | string | 否 | 初始症状，最长 10000 |

```json
{
  "name": "新客户",
  "phone": "13700137000",
  "initial_symptoms": "腰部不适"
}
```

未传 `patient_id` 时生成 `LS + YYYYMMDD + 4位随机数字`，唯一性冲突会重试；极端情况下追加时间戳与随机串。它不改变历史客户编号，也不声称与旧 `LSJK`/`LSKF` 编号规则相同。

响应 `data` 为客户摘要对象（含空 `active_packages`、0 统计字段），不是 `{patient: ...}` 包装。客户编号重复返回 422，`data.errors.patient_id` 给出错误。

### 4.6.3 客户详情

`GET /patients/{id}`，成功 `200`。

```json
{
  "code": 0,
  "message": "ok",
  "data": {
    "patient": {
      "id": 12,
      "patient_id": "LS202612110042",
      "name": "张客户",
      "phone": "13800138000",
      "join_date": "2026-12-11",
      "membership_no": null,
      "initial_symptoms": "腰部不适",
      "active_package_count": 1,
      "total_remaining_sessions": 8,
      "last_treatment_date": "2026-12-10"
    },
    "packages": [],
    "recent_consumptions": []
  }
}
```

- `packages`：该客户全部套餐，按 ID 倒序，含已用完、已过期、已升级记录；每项结构同 4.6.1 的套餐对象，`is_active` 标明当前是否有效，并返回 `sales_employees` 分成明细。
- `recent_consumptions`：按 `treatment_date`、`id` 倒序的最近 20 条消费记录，结构同 4.7 的流水对象。
- 客户不存在返回 404。

### 4.6.4 购买套餐

`POST /patients/{id}/packages/purchase`，成功 `201`。

| 字段 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| rehab_package_id | int | 是 | 启用中的康复套餐字典 ID |
| sales_employee_ids | int[] | 是 | 至少 1 名销售员工，不可重复；完整写入分成中间表 |
| sales_type | int | 是 | `1` 自主开发、`2` 康复续卡、`3` 协助开单 |
| purchase_date | date | 否 | `YYYY-MM-DD`，默认今天；会作为资产购买日期 |

```json
{
  "rehab_package_id": 1,
  "sales_employee_ids": [7, 8],
  "sales_type": 1
}
```

处理口径：

- 总次数 = 套餐基础次数 + 当前生效活动的 `extra_count`；同一套餐命中多个活动时沿用 `Campaign::getActiveExtraCountForPackage()` 的现有选择逻辑。
- 销售提成基数 = 康复套餐字典价格；比例取当前 `commission_settings`，多人平均平分，每人分成保留两位小数。
- 固定 `valid_end_date` 优先；否则按 `validity_days + extension_days` 计算。**Pad 购卡时两者合计为 0 天且没有固定结束日期，`expiry_date=null`（永久有效）**。此规则只对显式传 `zero_validity_as_permanent=true` 的 Pad 调用启用，Web 原快捷购买行为不变。
- 响应 `data` 为新客户套餐对象，结构同 4.6.1，并含 `sales_employees`。

### 4.6.5 升级/续充套餐

`POST /patients/{id}/packages/{packageId}/upgrade`，成功 `201`。

| 字段 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| rehab_package_id | int | 是 | 新套餐字典 ID，必须启用 |
| sales_employee_ids | int[] | 是 | 至少 1 名升单销售，平分提成 |
| sales_type | int | 是 | 1/2/3 |
| used_sessions | int | 否 | 原套餐已结转次数，≥0；默认 `原 total_sessions - 原 remaining_sessions` |
| diff | decimal | 否 | 提成基数/补差价，≥0；默认 `max(0, 新套餐 price - 原套餐 price)` |

```json
{
  "rehab_package_id": 3,
  "sales_employee_ids": [7, 8],
  "sales_type": 2,
  "used_sessions": 6,
  "diff": 1000
}
```

处理结果：

- 原套餐置为 `upgraded`、剩余次数置 0；新资产总次数 = 原总次数 + 新套餐基础次数 + 活动赠送；剩余 = 原剩余 + 新套餐次数（含赠送）- `used_sessions`，最小为 0。
- 原到期日未过期时，在原到期日上顺延新套餐有效天数；已过期则从今天起算。Pad 在新套餐总有效天数为 0 且没有可顺延的未来到期日时写 `null`（永久）。
- `used_sessions>0` 时生成一条 `deducted_sessions=0` 的系统结转流水，不重复扣减新资产。
- `{packageId}` 不属于路径中的 `{id}` 客户时返回 404；参数错误 422。
- 响应 `data` 为新套餐对象。

---

## 4.7 快速划扣、体验开单与签名 API

所有接口要求 `pad:consumptions`。

### 4.7.1 签名传输约定

两种写单接口的 `signature` 均可选：

1. **multipart/form-data 文件上传**：字段名 `signature`，文件必须是真实 PNG 或 WebP，最大 5 MB。其他普通字段以表单文本提交；`therapist_ids[]` 可重复传多个。
2. **JSON Base64 字符串**：支持 `data:image/png;base64,...`、`data:image/webp;base64,...`，也支持不带 Data URL 前缀的纯 Base64。编码后字符串最大约 7 MB，解码后图片最大 5 MB。

服务端按真实图片内容识别类型并保存扩展名，目录为：

```text
storage/app/public/signatures/Y-m-d/<uuid>.png|webp
```

其中日期是**服务器接收/保存日期**，不是 `treatment_date`。数据库只保存相对路径 `signatures/Y-m-d/<uuid>.png`，响应同时给出：

```json
{
  "customer_signature_path": "signatures/2026-12-11/9f4b0c8e.png",
  "customer_signature_url": "https://<域名>/storage/signatures/2026-12-11/9f4b0c8e.png"
}
```

当前签名图片通过 public storage 直接访问，不附加 Sanctum Header；部署时需执行 `php artisan storage:link` 并确保 Web 服务器可访问 `public/storage`。无效图片返回 422，`data.errors.signature` 为字段错误；扣次失败时不会保留孤儿签名文件。`signature` 不能传对象或数组。

### 4.7.2 会员快速划扣

`POST /consumptions/deduct`，成功 `201`。支持 JSON 或 multipart。

| 字段 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| patient_profile_id | int | 是 | 客户 ID |
| patient_package_id | int | 是 | 该客户名下的套餐资产 ID |
| deducted_sessions | int | 否 | 默认 1，必须 ≥1，最大 10000 |
| therapist_ids | int[] | 是 | 至少 1 名康复师，不可重复 |
| treatment_date | date | 否 | 默认今天，`YYYY-MM-DD` |
| treatment_content | string | 否 | 康复内容/备注，最长 10000 |
| signature | file/string | 否 | 客户签名，见 4.7.1 |

```json
{
  "patient_profile_id": 12,
  "patient_package_id": 55,
  "deducted_sessions": 2,
  "therapist_ids": [7, 8],
  "treatment_date": "2026-12-11",
  "treatment_content": "腰部康复",
  "signature": "data:image/png;base64,iVBORw0KGgo..."
}
```

事务内锁定套餐并严格校验余额，不允许超额扣减。扣至 0 时套餐自动变为 `completed`。服务提成总额 = 当前全局单次服务提成 × 实际扣减次数，再由所选康复师平均平分；例如单次 15 元、扣 2 次、2 名康复师，则每人 15 元。该口径与客户列表“快速划扣”Web 入口一致，但与详情关联管理器按人数分摊“单次提成”的历史入口不同，Pad 不混用两种口径。

成功响应：

```json
{
  "code": 0,
  "message": "划扣成功",
  "data": {
    "record": {
      "id": 901,
      "patient_profile_id": 12,
      "patient_name": "张客户",
      "is_anonymous": false,
      "source_type": 0,
      "amount": null,
      "patient_package_id": 55,
      "package_name": "十次康复卡",
      "deducted_sessions": 2,
      "remaining_sessions": 6,
      "treatment_date": "2026-12-11",
      "treatment_content": "腰部康复",
      "customer_signature_path": "signatures/2026-12-11/9f4b0c8e.png",
      "customer_signature_url": "https://<域名>/storage/signatures/2026-12-11/9f4b0c8e.png",
      "therapists": [
        { "id": 7, "name": "王康复师", "commission_amount": "15.00" },
        { "id": 8, "name": "李康复师", "commission_amount": "15.00" }
      ],
      "created_at": "2026-12-11T14:00:00+08:00"
    },
    "patient_package": {
      "id": 55,
      "remaining_sessions": 6,
      "status": "active"
    }
  }
}
```

常见业务错误：

| HTTP/code | 字段 | 场景 |
| --- | --- | --- |
| 422 | `deducted_sessions` | 次数不足、次数不是正整数 |
| 422 | `patient_package_id` | 套餐不属于该客户 |
| 422 | `patient_profile_id` / `patient_package_id` | ID 不存在 |
| 422 | `therapist_ids` | 未选、重复或员工不存在 |
| 422 | `signature` | 图片格式、内容、大小或类型不合法 |

### 4.7.3 无档案体验开单

`POST /consumptions/anonymous`，成功 `201`。

| 字段 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| amount | decimal | 否 | 默认 `0`，允许 0 元，不能为负，最大 `99999999.99` |
| therapist_ids | int[] | 是 | 至少 1 名康复师，平分服务提成 |
| treatment_date | date | 否 | 默认今天 |
| treatment_content | string | 否 | 体验内容/备注 |
| signature | file/string | 否 | 客户签名 |

```json
{
  "amount": 0,
  "therapist_ids": [7, 8],
  "treatment_date": "2026-12-11",
  "treatment_content": "首次体验",
  "signature": null
}
```

服务端强制：

- `is_anonymous=true`；
- `source_type=1`（体验）；
- `patient_profile_id=null`、`patient_package_id=null`；
- `package_name=单次体验`、`deducted_sessions=1`、`remaining_sessions=0`。

响应 `data` 直接是流水对象（不像会员划扣那样包含 `record` 和 `patient_package` 包装），结构同 4.7.2 的 `data.record`。

### 4.7.4 消费/体验流水列表

`GET /consumptions`

| 参数 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| treatment_date | date | 否 | 指定康复日期；与区间参数同时传时同时生效 |
| start_date | date | 否 | 康复日期下限 |
| end_date | date | 否 | 康复日期上限，不得早于 start_date |
| source_type | int | 否 | `0` 会员、`1` 体验 |
| patient_profile_id | int | 否 | 按客户筛选 |
| page | int | 否 | 默认 1 |
| per_page | int | 否 | 默认 20，最大 100 |

按 `treatment_date`、`id` 倒序分页。

```json
{
  "code": 0,
  "message": "ok",
  "data": {
    "list": [
      {
        "id": 902,
        "patient_profile_id": null,
        "patient_name": null,
        "is_anonymous": true,
        "source_type": 1,
        "amount": "0.00",
        "patient_package_id": null,
        "package_name": "单次体验",
        "deducted_sessions": 1,
        "remaining_sessions": 0,
        "treatment_date": "2026-12-11",
        "treatment_content": "首次体验",
        "customer_signature_path": null,
        "customer_signature_url": null,
        "therapists": [
          { "id": 7, "name": "王康复师", "commission_amount": "7.50" },
          { "id": 8, "name": "李康复师", "commission_amount": "7.50" }
        ],
        "created_at": "2026-12-11T15:00:00+08:00"
      }
    ],
    "pagination": {
      "current_page": 1,
      "per_page": 20,
      "total": 1,
      "last_page": 1
    }
  }
}
```

---

## 4.8 体态评估与成效对比 API

所有接口要求 `pad:assessments`。缺权限返回 403；公用设备不开放已完成评估的硬删除接口。

### 4.8.0 评估记录对象（AssessmentResource）与实景图谱传输约定

列表与详情均返回如下评估记录对象（列表分页包装见 2.3，`data.list` 为对象数组）：

```json
{
  "id": 12,
  "patient_profile_id": 5,
  "assessment_no": "PA20260420153012456",
  "assessment_date": "2026-04-20",
  "assessment_type": 1,
  "assessment_type_label": "初评",
  "status": 1,
  "status_label": "已完成",
  "height": "170.00",
  "weight": "65.00",
  "bmi": "22.49",
  "body_fat_rate": "20.00",
  "circumference": { "chest": "95.00", "waist": "80.00", "hip": "96.00", "left_arm": "28.00", "right_arm": "28.00", "left_thigh": "52.00", "right_thigh": "52.00" },
  "flexibility": { "trunk": "好", "hamstrings": "一般", "iliopsoas": "差", "quadriceps": "好", "calf": "一般", "shoulder_1": "差", "shoulder_2": "好" },
  "posture_tags": { "side_head": ["前引"], "side_cervical": ["过于前曲"], "side_scapula": [], "side_thoracic": ["过于后凸"], "side_lumbar": ["过于前曲"], "side_pelvis": ["前倾"], "side_knee": ["超伸"], "back_cervical": ["旋转"], "back_shoulder": ["右高"], "back_scapula": ["前引"], "back_thoracolumbar": ["C形"], "back_pelvis": ["右侧倾"], "back_knee": ["膝外翻"], "back_foot": ["扁平足"] },
  "body_canvas_path": "assessments/canvas_a1b2c3d4e5_1713600000.webp",
  "body_canvas_url": "https://<域名>/storage/assessments/canvas_a1b2c3d4e5_1713600000.webp",
  "remark": "初评备注",
  "patient": { "id": 5, "name": "王客户", "patient_id": "LS20260001" },
  "created_at": "2026-04-20T15:30:12+08:00",
  "updated_at": "2026-04-20T15:30:12+08:00"
}
```

说明：

- `height`/`weight`/`bmi`/`body_fat_rate` 为 decimal 列，响应中以**字符串**返回（如 `"170.00"`），客户端按十进制解析；未填为 `null`。
- `circumference`/`flexibility`/`posture_tags` 的精确结构见第 5 章；写入前服务端会清洗，仅保留合法键与合法值。
- `body_canvas_path` 是相对 `public` disk 的路径；`body_canvas_url` 已解析为可直接访问的完整 URL，无图时为 `null`。
- 列表项与详情项结构一致；`patient` 为客户简要信息（`id`、`name`、`patient_id`），列表与详情均附带。

**实景图谱（`body_canvas`）传输约定**，新建/更新时二选一：

1. **multipart/form-data 文件上传**：字段名 `body_canvas_image`，必须是真实图片，最大 10 MB；其余普通字段以表单文本提交。
2. **JSON Base64 字符串**：字段名 `body_canvas_base64`，必须以 `data:image/...;base64,` 开头（支持 PNG/JPG/WebP 等，服务端统一识别）。

服务端使用 Intervention Image 压缩管线：最大宽度 800 px、转 WebP、质量 80，保存到 `storage/app/public/assessments/canvas_<随机串>_<时间戳>.webp`，DB 仅存相对路径 `assessments/canvas_xxx.webp`。部署需执行 `php artisan storage:link` 并确保 Web 服务器可访问 `public/storage`。

**更新时的画板行为**（重要）：

- 未传 `body_canvas_image` 且未传 `body_canvas_base64`：保留原有 `body_canvas_path`，**不会被覆盖清空**。
- 传 `clear_body_canvas=true`（JSON 布尔或表单 `"true"`/`"1"`）：清空为 `null`，优先级高于新图。
- 传新图（文件或 Base64）：覆盖原路径。

### 4.8.1 全局评估列表

`GET /assessments`

Query 参数（均可选）：

| 参数 | 类型 | 说明 |
| --- | --- | --- |
| `patient_profile_id` | int | 仅返回该客户的评估 |
| `assessment_type` | int | `1` 初评 / `2` 复评 / `3` 末评 |
| `status` | int | `0` 草稿 / `1` 已完成 |
| `keyword` | string | 同时模糊匹配客户姓名、客户编号、评估编号 |
| `per_page` | int | 默认 15，最大 100 |
| `page` | int | 从 1 开始 |

默认按 `assessment_date` 倒序、再按 `id` 倒序。

成功响应 `200`：`data` 为 `{ "list": [...], "pagination": {...} }`（结构同 2.3），`list` 元素为 4.8.0 的评估记录对象。

### 4.8.2 客户评估列表

`GET /patients/{patientId}/assessments`

Query 参数（均可选）：`assessment_type`、`status`、`per_page`、`page`，含义同上。按 `assessment_date` 倒序。客户不存在返回 404。

### 4.8.3 评估详情

`GET /assessments/{id}`

成功响应 `200`：`data` 为 4.8.0 的评估记录对象（含完整 `circumference`/`flexibility`/`posture_tags` 与解析后的 `body_canvas_url`，便于移动端回显与二次标注）。记录不存在返回 404。

### 4.8.4 新建评估

`POST /patients/{patientId}/assessments`。客户不存在返回 404。

请求体（JSON 或 multipart；图片字段见 4.8.0）：

| 字段 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| `assessment_type` | int | 否 | 默认 `1`；取值 `1`/`2`/`3` |
| `assessment_date` | date | 否 | `YYYY-MM-DD`，默认当天 |
| `status` | int | 否 | 默认 `0` 草稿；`1` 已完成 |
| `height` | number | 否 | cm |
| `weight` | number | 否 | kg |
| `bmi` | number | 否 | **不传时由服务端按身高/体重自动计算**；显式传 `null` 则不计算 |
| `body_fat_rate` | number | 否 | % |
| `circumference` | object | 否 | 7 键对象，值为数值或 `null`，见 5.2 |
| `flexibility` | object | 否 | 7 键对象，值须在字典选项内，见 5.3 |
| `posture_tags` | object | 否 | 14 键对象，每键为字符串数组，见 5.4 |
| `remark` | string | 否 | 最长 1000 |
| `body_canvas_image` | file | 否 | multipart 图片，见 4.8.0 |
| `body_canvas_base64` | string | 否 | `data:image` 开头的 Base64，见 4.8.0 |

`assessment_no` 由服务端自动生成（`PA` + `YmdHis` + 3 位随机数），客户端无需传。校验失败返回 422，错误位于 `data.errors`，键名为点路径（如 `flexibility.trunk`、`posture_tags.side_head.0`）。

成功响应 `201`：`data` 为新建后的评估记录对象（4.8.0）。

请求示例（JSON，含 Base64 画板）：

```json
{
  "assessment_type": 1,
  "assessment_date": "2026-04-20",
  "status": 0,
  "height": 170,
  "weight": 65,
  "circumference": { "chest": 95, "waist": 80 },
  "posture_tags": { "side_head": ["前引"] },
  "body_canvas_base64": "data:image/png;base64,iVBORw0KGgoAAAANS..."
}
```

### 4.8.5 更新评估

`PUT /assessments/{id}`（JSON），或 `POST /assessments/{id}`（multipart，可携带 `_method=PUT`）走同一逻辑。

所有字段均可选（部分更新）；画板处理规则见 4.8.0。记录不存在返回 404。

清空画板示例：

```json
{ "clear_body_canvas": true }
```

成功响应 `200`：`data` 为更新后的评估记录对象。

### 4.8.6 成效对比聚合

`POST /patients/{patientId}/assessments/compare`

请求体：

```json
{ "assessment_ids": [12, 15] }
```

校验规则：`assessment_ids` 为数组，**2–5 条**；每条必须存在且**全部属于该客户**；不允许重复。违反返回 422：数量错误见 `data.errors.assessment_ids`；含其他客户记录返回 `message` 为「所选评估记录不全部属于该客户」。

成功响应 `200`，`data` 结构：

```json
{
  "patient": { "id": 5, "name": "王客户", "patient_id": "LS20260001" },
  "columns": [
    { "id": 12, "assessment_no": "PA20260101000000001", "assessment_date": "2026-01-01", "assessment_type": 1, "assessment_type_label": "初评", "body_canvas_url": "https://<域名>/storage/assessments/canvas_a.webp" },
    { "id": 15, "assessment_no": "PA20260201000000002", "assessment_date": "2026-02-01", "assessment_type": 2, "assessment_type_label": "复评", "body_canvas_url": "https://<域名>/storage/assessments/canvas_b.webp" }
  ],
  "groups": [
    {
      "key": "basic",
      "label": "基础体测",
      "rows": [
        { "key": "height", "label": "身高", "unit": "cm", "values": [170, 170], "delta": 0, "delta_text": "无变化", "trend": "unchanged", "changed": false },
        { "key": "weight", "label": "体重", "unit": "kg", "values": [80, 75], "delta": -5, "delta_text": "-5.00 kg", "trend": "improved", "changed": true },
        { "key": "bmi", "label": "BMI", "unit": null, "values": [27.68, 25.95], "delta": -1.73, "delta_text": "-1.73", "trend": "improved", "changed": true },
        { "key": "body_fat_rate", "label": "体脂率", "unit": "%", "values": [25, 22], "delta": -3, "delta_text": "-3.00 %", "trend": "improved", "changed": true }
      ]
    },
    {
      "key": "circumference",
      "label": "详细围度",
      "rows": [
        { "key": "chest", "label": "胸围", "unit": "cm", "values": [100, 98], "delta": -2, "delta_text": "-2.00 cm", "trend": "improved", "changed": true },
        { "key": "waist", "label": "腰围", "unit": "cm", "values": [90, 85], "delta": -5, "delta_text": "-5.00 cm", "trend": "improved", "changed": true }
      ]
    },
    {
      "key": "flexibility",
      "label": "柔软度评估",
      "rows": [
        { "key": "trunk", "label": "躯干", "unit": null, "values": ["差", "好"], "delta": null, "delta_text": "有变化", "trend": "changed", "changed": true }
      ]
    },
    {
      "key": "posture_side",
      "label": "体态评估-侧面",
      "rows": [
        { "key": "side_head", "label": "头部", "unit": null, "values": [["前引"], ["中立位"]], "delta": null, "delta_text": "有变化", "trend": "changed", "changed": true }
      ]
    },
    {
      "key": "posture_back",
      "label": "体态评估-背面",
      "rows": [
        { "key": "back_shoulder", "label": "肩部", "unit": null, "values": [["右高"], ["右高"]], "delta": null, "delta_text": "无变化", "trend": "unchanged", "changed": false }
      ]
    }
  ]
}
```

口径说明：

- `columns` 按 `assessment_date` **升序**排列；每行的 `values` 与列头一一对应（2–5 个元素）。
- 数值行（基础体测、详细围度）：`delta` = 末次 − 首次；对「越小越好」的指标（体重、BMI、体脂率、全部围度）`trend` 取 `improved`/`worsened`，身高取 `changed`/`unchanged`。
- 定性行（柔软度评估、体态评估）：`delta` 为 `null`；`delta_text` 为 `有变化`/`无变化`；`trend` 为 `changed`/`unchanged`。
- 每行 `changed` 标记首尾是否有差异，便于前端高亮；`delta_text` 可直接渲染为差值列。

---

## 4.9 影像记录与前后分屏对比 API

所有影像接口要求 `pad:imaging`。公用设备**不开放**影像硬删除接口；Web 端删除能力不受影响。

### 4.9.0 `photo_urls` 视角键、存储路径与上传限制

数据库 `imaging_records.photo_urls` 是 **JSON 对象（关联数组）**，不是顺序数组。Web 与 API 统一使用以下 6 个 exact key，不得改名：

| key（请求/存储/响应） | Web 中文名 | SOP 顺序 | 康复前 | 康复后 |
| --- | --- | --- | --- | --- |
| `left_side` | 站姿侧面 | 1 侧立 | 侧立 | 侧立 |
| `right_side` | 侧面弯腰 | 2 侧弯 | 侧弯 | 侧弯 |
| `front` | 站姿正面 | 3 正立 | 正立 | 正立 |
| `forward_bending` | 站姿弯腰正面 | 4 正弯 | 正弯 | 正弯 |
| `back` | 站姿背面 | 5 背立 | 背立 | 背立 |
| `back_sitting` | 坐姿背面 | 6 坐姿 | **侧坐** | **背坐** |

- 第 6 视角在数据库中始终使用 `back_sitting`；`side_sitting` 仅作为历史数据的**读取别名**，不会写入新数据。
- 照片只存相对 `public` disk 的路径，例如 `imaging/2026/12/14/front_<random32>.webp`。服务端强制压缩为 **WebP、最大宽度 1080px、质量 50**，按**服务器接收日期**（不是 `treatment_date`）归档到 `imaging/Y/m/d/`。
- 视频只支持 **mp4 / mov**，最大 **50 MB**；新上传保存为 `imaging/videos/Y-m-d/<random32>.mp4|mov`。历史 `imaging_videos/<file>` 路径继续可访问。
- 部署上传限制提醒（不修改宿主机配置）：建议 `upload_max_filesize >= 64M`、`post_max_size >= 64M`、Nginx `client_max_body_size >= 64m`，并确保 PHP `memory_limit` 足以处理图片压缩（建议 ≥128M）。修改后需重载 PHP-FPM 与 Nginx；否则视频可能在进入 Laravel 前被 Web 服务器/PHP 拒绝（常见为 413 或空 422）。
- 部署需执行 `php artisan storage:link`，使 `/storage/...` 可直接访问。

### 4.9.1 影像记录对象（ImagingRecordResource）

列表与详情返回同一对象：

```json
{
  "id": 21,
  "patient_profile_id": 5,
  "record_no": "IR20261214153012456",
  "record_type": 1,
  "record_type_label": "康复前",
  "treatment_date": "2026-12-01",
  "remark": "首次记录",
  "photo_paths": {
    "front": "imaging/2026/12/14/front_abc.webp",
    "back_sitting": "imaging/2026/12/14/back_sitting_def.webp"
  },
  "photo_urls": {
    "left_side": null,
    "right_side": null,
    "front": "https://<域名>/storage/imaging/2026/12/14/front_abc.webp",
    "forward_bending": null,
    "back": null,
    "back_sitting": "https://<域名>/storage/imaging/2026/12/14/back_sitting_def.webp"
  },
  "photos": [
    { "key": "left_side", "label": "侧立", "path": null, "url": null },
    { "key": "right_side", "label": "侧弯", "path": null, "url": null },
    { "key": "front", "label": "正立", "path": "imaging/2026/12/14/front_abc.webp", "url": "https://<域名>/storage/imaging/2026/12/14/front_abc.webp" },
    { "key": "forward_bending", "label": "正弯", "path": null, "url": null },
    { "key": "back", "label": "背立", "path": null, "url": null },
    { "key": "back_sitting", "label": "侧坐", "path": "imaging/2026/12/14/back_sitting_def.webp", "url": "https://<域名>/storage/imaging/2026/12/14/back_sitting_def.webp" }
  ],
  "photo_count": 2,
  "video_path": "imaging/videos/2026-12-14/xyz.mp4",
  "video_url": "https://<域名>/storage/imaging/videos/2026-12-14/xyz.mp4",
  "has_video": true,
  "patient": { "id": 5, "name": "王客户", "patient_id": "LS20260001" },
  "created_at": "2026-12-14T15:30:12+08:00",
  "updated_at": "2026-12-14T15:30:12+08:00"
}
```

语义说明（避免路径契约混淆）：

- `photo_paths`：数据库原样的相对路径映射，仅包含已上传的视角，可能为 `{}`。
- `photo_urls`：固定 6 键的**完整 URL** 映射，未上传为 `null`。
- `photos`：与 `photo_urls` 同数据，但按 SOP 顺序排列并带展示标签；`record_type=1` 第 6 项 label 为「侧坐」，`2` 为「背坐」，`3` 为「坐姿背面」。
- `video_path` 为原始相对路径；`video_url` 为完整播放 URL。无视频时二者为 `null`、`has_video=false`。

### 4.9.2 全局影像列表

`GET /imaging`

Query 参数（均可选）：

| 参数 | 类型 | 说明 |
| --- | --- | --- |
| `patient_profile_id` | int | 仅返回该客户 |
| `record_type` | int | `1` 康复前 / `2` 康复后 / `3` 康复中 |
| `keyword` | string | 模糊匹配客户姓名、客户编号、记录编号 |
| `per_page` / `page` | int | 默认 15 / 从 1 开始，`per_page` 最大 100 |

按 `treatment_date` 倒序、`id` 倒序。`data` 为 `{ list, pagination }`，列表元素为 4.9.1 对象。

### 4.9.3 客户影像列表与分组计数

`GET /patients/{patientId}/imaging`

Query：`record_type`、`per_page`、`page`。客户不存在返回 404。成功响应在分页之外附带 `counts`：

```json
{
  "list": [],
  "pagination": { "current_page": 1, "per_page": 15, "total": 6, "last_page": 1 },
  "counts": { "before": 2, "after": 3, "during": 1, "total": 6 }
}
```

`counts` 统计该客户**全部**记录，不受 `record_type` 筛选影响，便于前端直接显示「康复前 2 / 康复后 3」并发起对比。

### 4.9.4 影像详情

`GET /imaging/{id}`：`data` 为 4.9.1 完整对象。记录不存在返回 404。

### 4.9.5 新建影像记录

`POST /patients/{patientId}/imaging`，使用 **`multipart/form-data`**（因需上传文件）。客户不存在返回 404。

普通字段：

| 字段 | 类型 | 必填 | 说明 |
| --- | --- | --- | --- |
| `record_type` | int | 否 | `1` 默认 / `2` / `3` |
| `treatment_date` | string | 否 | `YYYY-MM-DD`，默认当天 |
| `remark` | string | 否 | 最长 2000 |
| `photos[left_side]` | file | 否 | 侧立照片，真实图片，≤10MB |
| `photos[right_side]` | file | 否 | 侧弯照片 |
| `photos[front]` | file | 否 | 正立照片 |
| `photos[forward_bending]` | file | 否 | 正弯照片 |
| `photos[back]` | file | 否 | 背立照片 |
| `photos[back_sitting]` | file | 否 | 侧坐/背坐照片 |
| `video` | file | 否 | mp4/mov，≤50MB |

**不要求一次传齐 6 张照片或视频**：可先建空记录，之后通过更新接口按视角补传；前端负责 SOP 引导提示即可。服务端不会因缺图返回 422。

成功 `201`，`data` 为 4.9.1 对象。校验失败 `422`，错误位于 `data.errors`，例如 `photos.front`、`video`。

### 4.9.6 更新影像记录

`PUT /imaging/{id}` 或 `POST /imaging/{id}`（multipart；可带 `_method=PUT`，直接 POST 也走更新）。

- `record_type`、`treatment_date`、`remark` 可选，部分更新。
- `photos[<angle>]`：仅替换本次上传的视角；**未传的视角保留原路径**。
- `video`：补传或替换视频；未传时**原视频保留**。
- `clear_photos[]=front`（可重复传多个）：显式清空指定视角。
- `clear_video=true`：清空视频。支持 JSON 布尔及表单 `"true"`/`"1"`/`"on"`；`"false"`/`"0"` 不会清空。

成功 `200`，`data` 为更新后的 4.9.1 对象。

### 4.9.7 任意两条影像记录 6 视角对比（康复前/中/后）

`GET /patients/{patientId}/imaging/compare`

`record_type` 完整枚举：`1` 康复前、`2` 康复后、`3` 康复中。对比不再强制要求同时具备康复前与康复后，支持任意两条不同记录（如前 vs 中、中 vs 后、同类型不同日期）。

Query（均可选）：

| 参数 | 说明 |
| --- | --- |
| `left_id` | 左侧记录 ID，必须属于该客户、且与右侧不同；新客户端推荐 |
| `right_id` | 右侧记录 ID，必须属于该客户、且与左侧不同；新客户端推荐 |
| `before_id` | `left_id` 的兼容别名；同时传时以 `left_id` 为准 |
| `after_id` | `right_id` 的兼容别名；同时传时以 `right_id` 为准 |

默认配对规则（客户记录 ≥2 且未显式指定两侧时）：

1. **最早一条康复前** vs **最新一条康复后**；
2. 若无可用康复后，则 **最早一条康复前** vs **最新一条康复中**；
3. 若仍未命中（例如只有康复中/康复后或同类型记录），则按 `treatment_date`、`id` 升序取 **最早一条** vs **最新一条**。

只指定一侧时，另一侧按上述默认规则选择；若与指定记录相同，则改取另一条不同记录。指定 ID 不属于该客户返回 `422`，`message` 为「所选影像记录不全部属于该客户」；两侧为同一记录返回 `422`，`message` 为「请选择两条不同的影像记录进行对比」。

**记录不足 2 条不视为错误**：HTTP `200`、`can_compare=false`，`reason` 给出可直接展示的提示，`available_records` 仍返回已有 0/1 条记录，`angles=[]`，各记录字段与视频为 `null`。示例：

```json
{
  "code": 0,
  "message": "ok",
  "data": {
    "can_compare": false,
    "reason": "该客户当前仅有 1 条影像记录，至少需要 2 条记录才能进行对比",
    "patient": { "id": 5, "name": "王客户", "patient_id": "LS20260001" },
    "left_record": null,
    "right_record": null,
    "before_record": null,
    "after_record": null,
    "before": null,
    "after": null,
    "angles": [],
    "videos": { "left": null, "right": null, "before": null, "after": null },
    "available_records": [
      {
        "id": 21,
        "record_no": "IR-B-001",
        "record_type": 1,
        "record_type_label": "康复前",
        "treatment_date": "2026-12-01",
        "photo_count": 6,
        "has_video": false
      }
    ]
  }
}
```

可对比时返回 `can_compare=true`、`reason=null`，并携带按 `treatment_date`、`id` **升序**排列的完整 `available_records`（字段同上，供前端重新选择左右记录）。`left_record`/`right_record` 为新字段，`before_record`/`after_record` 及旧版 `before`/`after` 为兼容别名，分别指向同一条左侧/右侧记录。

成功 `200`：

```json
{
  "code": 0,
  "message": "ok",
  "data": {
    "can_compare": true,
    "reason": null,
    "patient": { "id": 5, "name": "王客户", "patient_id": "LS20260001" },
    "left_record": {
      "id": 21,
      "record_no": "IR-B-001",
      "record_type": 1,
      "record_type_label": "康复前",
      "treatment_date": "2026-12-01",
      "remark": "康复前备注",
      "video_path": "imaging_videos/before.mp4",
      "video_url": "https://<域名>/storage/imaging_videos/before.mp4"
    },
    "right_record": {
      "id": 28,
      "record_no": "IR-A-001",
      "record_type": 2,
      "record_type_label": "康复后",
      "treatment_date": "2026-12-10",
      "remark": "康复后备注",
      "video_path": "imaging/videos/2026-12-10/after.mp4",
      "video_url": "https://<域名>/storage/imaging/videos/2026-12-10/after.mp4"
    },
    "before_record": { "id": 21, "record_no": "IR-B-001", "record_type": 1, "record_type_label": "康复前", "treatment_date": "2026-12-01", "remark": "康复前备注", "video_path": "imaging_videos/before.mp4", "video_url": "https://<域名>/storage/imaging_videos/before.mp4" },
    "after_record": { "id": 28, "record_no": "IR-A-001", "record_type": 2, "record_type_label": "康复后", "treatment_date": "2026-12-10", "remark": "康复后备注", "video_path": "imaging/videos/2026-12-10/after.mp4", "video_url": "https://<域名>/storage/imaging/videos/2026-12-10/after.mp4" },
    "before": { "id": 21, "record_no": "IR-B-001", "record_type": 1, "record_type_label": "康复前", "treatment_date": "2026-12-01", "remark": "康复前备注", "video_path": "imaging_videos/before.mp4", "video_url": "https://<域名>/storage/imaging_videos/before.mp4" },
    "after": { "id": 28, "record_no": "IR-A-001", "record_type": 2, "record_type_label": "康复后", "treatment_date": "2026-12-10", "remark": "康复后备注", "video_path": "imaging/videos/2026-12-10/after.mp4", "video_url": "https://<域名>/storage/imaging/videos/2026-12-10/after.mp4" },
    "angles": [
      {
        "key": "left_side",
        "label": "侧立",
        "before_label": "侧立",
        "after_label": "侧立",
        "before_path": "imaging/2026/12/01/left_b.webp",
        "before_url": "https://<域名>/storage/imaging/2026/12/01/left_b.webp",
        "after_path": "imaging/2026/12/10/left_a.webp",
        "after_url": "https://<域名>/storage/imaging/2026/12/10/left_a.webp",
        "left_label": "侧立",
        "right_label": "侧立",
        "left_path": "imaging/2026/12/01/left_b.webp",
        "left_url": "https://<域名>/storage/imaging/2026/12/01/left_b.webp",
        "right_path": "imaging/2026/12/10/left_a.webp",
        "right_url": "https://<域名>/storage/imaging/2026/12/10/left_a.webp"
      },
      {
        "key": "right_side",
        "label": "侧弯",
        "before_label": "侧弯",
        "after_label": "侧弯",
        "before_path": "imaging/2026/12/01/right_b.webp",
        "before_url": "https://<域名>/storage/imaging/2026/12/01/right_b.webp",
        "after_path": "imaging/2026/12/10/right_a.webp",
        "after_url": "https://<域名>/storage/imaging/2026/12/10/right_a.webp"
      },
      {
        "key": "front",
        "label": "正立",
        "before_label": "正立",
        "after_label": "正立",
        "before_path": "imaging/2026/12/01/front_b.webp",
        "before_url": "https://<域名>/storage/imaging/2026/12/01/front_b.webp",
        "after_path": "imaging/2026/12/10/front_a.webp",
        "after_url": "https://<域名>/storage/imaging/2026/12/10/front_a.webp"
      },
      {
        "key": "forward_bending",
        "label": "正弯",
        "before_label": "正弯",
        "after_label": "正弯",
        "before_path": "imaging/2026/12/01/bend_b.webp",
        "before_url": "https://<域名>/storage/imaging/2026/12/01/bend_b.webp",
        "after_path": "imaging/2026/12/10/bend_a.webp",
        "after_url": "https://<域名>/storage/imaging/2026/12/10/bend_a.webp"
      },
      {
        "key": "back",
        "label": "背立",
        "before_label": "背立",
        "after_label": "背立",
        "before_path": "imaging/2026/12/01/back_b.webp",
        "before_url": "https://<域名>/storage/imaging/2026/12/01/back_b.webp",
        "after_path": "imaging/2026/12/10/back_a.webp",
        "after_url": "https://<域名>/storage/imaging/2026/12/10/back_a.webp"
      },
      {
        "key": "back_sitting",
        "label": "坐姿",
        "before_label": "侧坐",
        "after_label": "背坐",
        "before_path": "imaging/2026/12/01/sit_b.webp",
        "before_url": "https://<域名>/storage/imaging/2026/12/01/sit_b.webp",
        "after_path": "imaging/2026/12/10/sit_a.webp",
        "after_url": "https://<域名>/storage/imaging/2026/12/10/sit_a.webp"
      }
    ],
    "videos": {
      "left": "https://<域名>/storage/imaging_videos/before.mp4",
      "right": "https://<域名>/storage/imaging/videos/2026-12-10/after.mp4",
      "before": "https://<域名>/storage/imaging_videos/before.mp4",
      "after": "https://<域名>/storage/imaging/videos/2026-12-10/after.mp4"
    },
    "available_records": [
      { "id": 21, "record_no": "IR-B-001", "record_type": 1, "record_type_label": "康复前", "treatment_date": "2026-12-01", "photo_count": 6, "has_video": true },
      { "id": 28, "record_no": "IR-A-001", "record_type": 2, "record_type_label": "康复后", "treatment_date": "2026-12-10", "photo_count": 6, "has_video": true }
    ]
  }
}
```

`angles` 固定 6 项，顺序同 4.9.0 SOP 表；每项均含 `left_label/right_label`、`left_path/left_url`、`right_path/right_url`，并保留含义相同的 `before_*/after_*` 兼容字段。某一侧未上传时对应路径/URL 为 `null`，前端显示占位即可，不影响其他视角对比。`left_record`/`right_record`（及兼容的 `before`/`after`）内已包含日期与备注，可直接渲染双列头部。

---

## 4.10 脊柱-内脏神经映射数据接口

`GET /tools/spine-mapping`

仅要求有效 Bearer Token（`auth:sanctum`），不要求 `pad:imaging` 等具体 ability。返回完整 JSON，与 `docs/SPINE_MAPPING_DATA.json` 及 Web 独立沙盘 `/spine-mapping-standalone` 同源。移动端可在线同步最新版本，并内置一份 JSON 作为离线兜底。

成功 `200`（仅展示首部与一个节段，实际返回全部 4 段）：

```json
{
  "code": 0,
  "message": "ok",
  "data": {
    "schema_version": 1,
    "source_view": "spine-mapping-standalone",
    "title": "脊柱-内脏神经映射系统",
    "description": "基于现代解剖学与自主神经系统的可视化图谱……",
    "disclaimer": "免责声明：本图谱仅供解剖学与生物力学理论探讨……",
    "segments": [
      {
        "id": "cervical",
        "title": "颈椎段 (C1-C7)",
        "subtitle": "副交感神经的「总闸门」",
        "nerveType": "副交感神经 (主要为迷走神经)",
        "sysType": "parasympathetic",
        "icon": "fa-brain",
        "organs": [
          { "name": "大脑/脑干", "icon": "fa-brain" },
          { "name": "膈肌 (C3-C5)", "icon": "fa-lungs" }
        ],
        "symptoms": ["血管性/紧张性头痛", "呼吸表浅 (膈神经受限)"],
        "logic": "上颈段（枕骨-C2）直接关系到迷走神经的出口……"
      }
    ]
  }
}
```

完整数据固定包含 4 个节段：`cervical`、`upperThoracic`、`midLowerThoracic`、`lumbarSacral`；`sysType` 为 `parasympathetic` / `sympathetic`，`icon` 为 Font Awesome 类名。接口只读、无分页、无缓存版本号；客户端可自行持久化并按 `schema_version` 做兼容。

---

## 4.11 Pad 应用版本检测与 APK 下载（OTA）

两个接口均为**公开只读**，不要求 `Authorization`，确保设备在登录页或旧 Token 失效时仍能检查并下载更新。版本由 Filament「设置 → Pad版本管理」发布；仅 `is_active=true` 的记录参与检测。`version_code` 是唯一更新比对基准（对应 Flutter `pubspec.yaml` 中 `+` 后的数字），`version_name` 对应 `+` 前的展示版本名。

### 4.11.1 版本检测

`GET /app/version/check`

Query 参数：

| 参数 | 类型 | 必填 | 默认值 | 说明 |
| --- | --- | --- | --- | --- |
| `platform` | string | 否 | `android` | 平台，最长 20；当前发布 Android |
| `current_version_code` | int | 否 | `0` | 设备当前 versionCode，≥0；用于计算 `has_update` |

查询该平台 `is_active=true` 且 `version_code` 最大的一条。`has_update = latest.version_code > current_version_code`；当前版本已是最新或更高时为 `false`，但 `latest` 仍返回最新发布记录。

有发布版本时成功 `200`：

```json
{
  "code": 0,
  "message": "ok",
  "data": {
    "has_update": true,
    "latest": {
      "id": 3,
      "platform": "android",
      "version_name": "1.0.2",
      "version_code": 3,
      "apk_size": 25821184,
      "formatted_size": "24.6 MB",
      "apk_sha256": "9f2c7a4d8e1b6c3f0a5d7e9b2c4f6a8d1e3b5c7f9a0d2e4b6c8f1a3d5e7b9c0",
      "release_notes": "1. 新增影像任意两条对比\n2. 优化评估画板上传\n3. 修复部分机型视频播放问题",
      "is_force": true,
      "download_url": "https://<域名>/api/v1/app/version/3/download",
      "published_at": "2026-12-16T15:30:00+08:00"
    }
  }
}
```

无任何已发布版本（或指定平台无发布版本）时：

```json
{
  "code": 0,
  "message": "ok",
  "data": {
    "has_update": false,
    "latest": null
  }
}
```

字段说明：

- `apk_size`：字节数；`formatted_size`：后台展示用可读大小。
- `apk_sha256`：APK 文件 SHA-256；若历史记录未计算可能为 `null`，新上传由后端自动写入。客户端下载完成后建议校验。
- `is_force=true`：强制更新，门店设备应完成升级后才能继续使用；`has_update=false` 时不应拦截。
- `download_url`：指向流式下载接口，客户端应直接使用，不要自行拼接 `/storage/releases/...`。
- `published_at`：记录创建时间（ISO 8601），不是 APK 文件修改时间。
- 参数校验失败（如 `current_version_code=-1`）返回 `422`，错误位于 `data.errors`。

### 4.11.2 APK 下载

`GET /app/version/{id}/download`

无需 Token。成功时返回二进制文件流（不是统一 JSON 包装），响应头：

```http
Content-Type: application/vnd.android.package-archive
Content-Length: 25821184
Content-Disposition: attachment; filename="rhis-pad-v1.0.2.apk"
Cache-Control: no-cache, no-store, must-revalidate
```

- 文件名固定为 `rhis-pad-v{version_name}.apk`；`Content-Length` 为精确字节数，Dio/OkHttp 可据此计算下载百分比与总进度。
- 客户端应以二进制方式接收，不要按 API JSON 解包；下载中断可在支持 Range 的部署环境下实现断点续传（当前接口不承诺 Range）。
- 版本不存在：`404` JSON，`message="版本不存在"`。
- 记录存在但 APK 文件缺失：`404` JSON，`message="APK 文件不存在或已被移除"`。
- 若使用 Nginx 反向代理，请确保不会缓冲/截断大文件，并核对上传与下载超时、`client_max_body_size`；APK 上传建议 PHP `upload_max_filesize`、`post_max_size` 与 Nginx `client_max_body_size` 均 **≥ 100M**（推荐留余量设为 128M），同时合理调大 PHP `max_execution_time` / `max_input_time`。Livewire 临时上传上限已设为 102400 KB。

---

## 5. 体态评估 JSON 精确结构

来源：

- 现有写入表单：`app/Filament/Resources/PatientProfileResource/RelationManagers/AssessmentsRelationManager.php`
- 模型转换：`app/Models/PhysicalAssessment.php`
- 键名说明：`RHIS_BODY_MAP.md`
- 2026-12-10 对 `physical_assessments` 实际记录的抽样结果

三个字段均为 `physical_assessments` 表中的 nullable JSON 列。模型将它们转换为 `array`。

### 5.1 顶层关系

```json
{
  "circumference": {},
  "flexibility": {},
  "posture_tags": {}
}
```

| 字段 | JSON 类型 | 未填写时的可能形态 | 值类型 |
| --- | --- | --- | --- |
| circumference | object 或 `null` | 整列 `null`，或对象内 7 个键均为 `null` | 每个键：十进制**字符串**或 `null` |
| flexibility | object 或 `null` | 整列 `null`，或对象内 7 个键均为 `null` | 每个键：`"好"` / `"一般"` / `"差"` / `null` |
| posture_tags | object 或 `null` | 整列 `null`，或对象内 14 个键对应 `[]` | 每个键：字符串数组；未选择为 `[]`，历史数据也可能缺键 |

### 5.2 circumference（围度）

固定 7 个键：

| key | label |
| --- | --- |
| `chest` | 胸围 |
| `waist` | 腰围 |
| `hip` | 臀围 |
| `left_arm` | 左臂围 |
| `right_arm` | 右臂围 |
| `left_thigh` | 左大腿围 |
| `right_thigh` | 右大腿围 |

真实存储示例（来自评估 ID 7，数值为字符串）：

```json
{
  "chest": "101.7",
  "waist": "82.9",
  "hip": null,
  "left_arm": null,
  "right_arm": null,
  "left_thigh": null,
  "right_thigh": null
}
```

真实历史样本也存在：

```json
{
  "chest": null,
  "waist": null,
  "hip": null,
  "left_arm": null,
  "right_arm": null,
  "left_thigh": "42",
  "right_thigh": "42"
}
```

Flutter 契约建议：

```dart
Map<String, String?> circumference; // 输入框可直接保存文本
```

读取后如需计算，使用 `double.tryParse(value ?? '')` 或十进制解析；`null`、空字符串、非法文本应分别处理，不能默认成 `0`。当前 Filament `numeric()` 输入可能保存数字字符串，因此不能只接受 JSON number。

### 5.3 flexibility（柔软度）

固定 7 个键，每个键是**单个字符串**，不是数组：

| key | label | 可选值 |
| --- | --- | --- |
| `trunk` | 躯干 | `好`、`一般`、`差`、`null` |
| `hamstrings` | 腘绳肌 | 同上 |
| `iliopsoas` | 髂腰肌群 | 同上 |
| `quadriceps` | 股四头肌 | 同上 |
| `calf` | 小腿肌群 | 同上 |
| `shoulder_1` | 肩部1 | 同上 |
| `shoulder_2` | 肩部2 | 同上 |

真实存储示例：

```json
{
  "trunk": "一般",
  "hamstrings": "一般",
  "iliopsoas": "一般",
  "quadriceps": "一般",
  "calf": "一般",
  "shoulder_1": "一般",
  "shoulder_2": "一般"
}
```

未选择时，当前表单可保存为：

```json
{
  "trunk": null,
  "hamstrings": null,
  "iliopsoas": null,
  "quadriceps": null,
  "calf": null,
  "shoulder_1": null,
  "shoulder_2": null
}
```

### 5.4 posture_tags（体态标签）

固定 14 个键，每个键的值是**多选字符串数组**，即使只选一项也必须是数组。

#### 侧面 7 键

| key | label | 数组元素允许值 |
| --- | --- | --- |
| `side_head` | 头部 | `中立位`、`前引`、`后仰` |
| `side_cervical` | 颈椎 | `中心轴`、`过于前曲`、`强直` |
| `side_scapula` | 肩胛骨 | `中立位`、`内旋` |
| `side_thoracic` | 胸椎 | `中心轴`、`过于后凸`、`强直` |
| `side_lumbar` | 腰椎 | `中心轴`、`过于前曲`、`强直` |
| `side_pelvis` | 骨盆 | `中立位`、`前倾`、`后倾` |
| `side_knee` | 膝关节 | `中立位`、`超伸` |

#### 背面 7 键

| key | label | 数组元素允许值 |
| --- | --- | --- |
| `back_cervical` | 颈椎 | `中立位`、`前倾`、`旋转` |
| `back_shoulder` | 肩部 | `中立位`、`右高`、`左高` |
| `back_scapula` | 肩胛骨 | `中立位`、`前引`、`后缩` |
| `back_thoracolumbar` | 胸腰椎 | `中立位`、`S形`、`C形` |
| `back_pelvis` | 骨盆 | `中立位`、`右侧倾`、`左侧倾` |
| `back_knee` | 膝关节 | `中立位`、`膝外翻`、`膝内翻` |
| `back_foot` | 足弓 | `有足弓`、`扁平足`、`高足弓` |

真实存储示例（来自评估 ID 3）：

```json
{
  "side_head": ["前引"],
  "side_cervical": ["过于前曲"],
  "side_scapula": [],
  "side_thoracic": ["过于后凸"],
  "side_lumbar": ["过于前曲"],
  "side_pelvis": ["前倾"],
  "side_knee": ["超伸"],
  "back_cervical": ["前倾"],
  "back_shoulder": ["右高"],
  "back_scapula": ["前引"],
  "back_thoracolumbar": ["C形"],
  "back_pelvis": ["右侧倾"],
  "back_knee": ["中立位"],
  "back_foot": ["扁平足"]
}
```

### 5.5 Flutter 解析兼容要求

1. 以 `/dictionaries/init` 返回的 key/options 渲染表单，不在 Dart 中另写一套不同的中文选项。
2. 三个 JSON 字段整列可能为 `null`；应初始化为空对象，而不是直接崩溃。
3. 对象可能缺少某个历史键；读取时按标准键补 `null`（围度/柔软度）或 `[]`（体态标签）。
4. 围度必须兼容字符串；如未来后端开放数值写入，客户端读取时也应兼容 JSON number，但当前真实存储以字符串为准。
5. `posture_tags` 不得按字符串解析；`flexibility` 不得按数组解析。
6. 评估提交与更新接口已开放（见 4.8.4、4.8.5）。提交时必须保持上述对象结构，不要提交成扁平字段、JSON 字符串或把多选数组改成逗号分隔文本；服务端会按字典清洗非法键值。

---

## 6. 尚未提供的接口

以下能力尚未开放，Flutter 不得根据数据库表名自行假定路径：

- 客户改档、删除客户；
- 删除或单独修改客户套餐；
- 修改/删除消费流水、删除签名；
- 评估的硬删除接口（评估的列表/详情/创建/更新/对比已开放，见 4.8）；
- 影像记录的硬删除接口（影像列表/详情/创建/更新/前后对比已开放，见 4.9）；
- 康复记录之外的影像归档管理；
- APK 的增量更新/差分包、灰度发布、按门店分配版本与下载断点续传 Range（当前为整包下载）；
- 提成报表、导出、系统设置；
- 预约及其他业务资源的删除接口（取消预约请使用状态 `0`）。

后续开放时必须补充：请求方法与路径、所需 ability、请求字段及校验、响应示例、错误场景、事务与幂等要求，并更新本文件。

---

## 7. 变更记录

| 日期 | 版本 | 变更 |
| --- | --- | --- |
| 2026-12-10 | Phase 0 / v1 | 新增登录、注销、当前用户、初始化字典；记录评估三个 JSON 字段的真实结构 |
| 2026-12-11 | Phase 1 / v1 | 新增预约、客户多套餐聚合、建档、购卡/升级、划扣、体验开单、流水及 PNG/WebP 签名上传契约；补充 201、分页、0 天永久有效、客户编号和多人提成口径 |
| 2026-12-12 | Phase 2 / v1 | 新增体态评估列表、客户评估列表、详情、新建、更新（multipart/Base64 画板上传与保留/清空规则）与同客户 2–5 条成效对比聚合接口契约；补全 `dictionaries/init` 评估字典的 `basic_measurements` 说明；明确对比分组行（`groups`/`rows`/`delta`/`delta_text`/`trend`/`changed`）结构 |
| 2026-12-14 | Phase 3 / v1 | 新增影像列表、客户列表与计数、详情、新建、更新及康复前后 6 视角对比契约；明确 `photo_urls` 的 6 个 exact key、`photos[...]`/`video` multipart 字段、WebP 1080/50 与视频 50MB 规范、未传保留/显式清空规则及第 6 视角侧坐/背坐与 `side_sitting` 历史别名；新增 `GET /tools/spine-mapping` 与 `docs/SPINE_MAPPING_DATA.json` 数据源说明；注明上传服务器限制建议 ≥64M |
| 2026-12-14 | Phase 3 修复 / v1 | 影像对比放宽为康复前/中/后任意两条不同记录，支持 `left_id/right_id`（兼容 `before_id/after_id`）与三级默认配对；新增 `can_compare`、`reason`、`available_records`、`left_record/right_record`，记录不足 2 条由 422 改为 200 结构化提示；客户列表新增 `imaging_records_count` 与 `has_imaging=1` 筛选 |
| 2026-12-16 | Phase 4 / v1 | 新增公开免 Token 的 `GET /app/version/check` 与 `GET /app/version/{id}/download`；约定 `version_code` 比对、强制更新、APK SHA-256/体积/更新日志、精确 Content-Length 与规范下载文件名；补充 Filament Pad 版本发布及 ≥100M 上传配置建议 |
