# RHIS Android Pad API 契约

> 版本：Phase 0 / v1  
> 更新日期：2026-12-10  
> 适用端：门店共用 Android Pad（Flutter）  
> 维护规则：以后每新增、修改或废弃任何 `/api/v1` 接口，必须在同一次代码变更中同步更新本文档。

---

## 1. 基础约定

### 1.1 Base URL

```text
https://<正式域名>/api/v1
```

当前本地开发配置：

```text
http://rhis.damon.com/api/v1
```

Android 模拟器访问宿主机服务时，通常需要将 `<正式域名>` 换成模拟器可访问的宿主机地址，例如 `10.0.2.2`；具体以部署环境为准。不要把本地开发域名或 Token 写入生产安装包。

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

HTTP 状态码与业务 `code`：成功通常为 `200`；登录成功也为 `200`，不是 `201`。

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

Phase 0 已对 `api/*` 的 401、403、404、405、422、429、500 做 JSON 处理，不返回 HTML 登录跳转；429 仍保留 Laravel 的 `Retry-After` 等限流响应头。

### 2.3 分页约定

Phase 0 没有分页列表接口。后续分页接口沿用 Laravel 分页结构时，必须在对应接口章节明确 `current_page`、`per_page`、`total`、`last_page` 等字段，不能与普通数组混用。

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

Phase 0 的 `/auth/me`、`/auth/logout`、`/dictionaries/init` 只要求有效 Pad Token。后续业务接口必须分别使用对应 ability 中间件，例如预约接口使用 `ability:pad:appointments`。

Token 当前不设置固定过期时间（`expires_at=null`），属于长期设备 Token。员工被标记离职后禁止登录；其旧 Token 访问受保护接口时会返回 403，并删除当前 Token。`resigned_at` 非空即视为已离职，包括登记为未来离职日期的记录。

---

## 4. 接口清单

| 方法 | 路径 | 鉴权 | 用途 |
| --- | --- | --- | --- |
| POST | `/auth/login` | 无 | 账号/邮箱 + 密码登录 |
| POST | `/auth/logout` | Bearer | 注销当前设备 Token |
| GET | `/auth/me` | Bearer | 当前账号、设备及权限 |
| GET | `/dictionaries/init` | Bearer | Pad 启动基础字典 |

以下路径均相对于 `/api/v1`。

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
6. 提交评估 API 尚未在 Phase 0 实现。未来提交时应保持上述对象结构，不要提交成扁平字段、JSON 字符串或把多选数组改成逗号分隔文本。

---

## 6. Phase 0 未提供的接口

以下能力尚未开放，Flutter 不得根据数据库表名自行假定路径：

- 客户搜索、详情、建档、改档；
- 套餐购买、升级、客户套餐列表；
- 划扣、散客/体验开单、消费记录列表；
- 预约列表、创建、修改、取消、履约；
- 评估列表、详情、创建、更新、对比；
- 影像上传、列表与康复记录；
- 提成报表、导出、系统设置、删除操作。

后续开放时必须补充：请求方法与路径、所需 ability、请求字段及校验、响应示例、错误场景、事务与幂等要求，并更新本文件。

---

## 7. 变更记录

| 日期 | 版本 | 变更 |
| --- | --- | --- |
| 2026-12-10 | Phase 0 / v1 | 新增登录、注销、当前用户、初始化字典；记录评估三个 JSON 字段的真实结构 |
