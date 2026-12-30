# RHIS 功能清单

> 本文档记录所有已完成/开发中的功能模块，每次更新或完成新功能后需同步修改此文件。

---

## 模块一：组织架构管理

### 1.1 部门管理

**功能描述：** 支持多级部门（科室）的创建与管理，采用树形层级结构。

| 功能点 | 状态 | 说明 |
| ------ | ---- | ---- |
| 部门列表展示 | ✅ 已完成 | 按排序字段展示所有部门，支持分页 |
| 新建顶级部门 | ✅ 已完成 | 不选父部门即创建为顶级部门 |
| 新建子部门 | ✅ 已完成 | 选择父部门后创建子部门，支持多级嵌套 |
| 编辑部门 | ✅ 已完成 | 修改部门名称、编码、层级、排序、状态、描述 |
| 删除部门 | ✅ 已完成 | 支持单个删除和批量删除 |
| 部门搜索 | ✅ 已完成 | 按部门名称、编码搜索 |
| 父部门筛选 | ✅ 已完成 | 按父部门过滤列表 |
| 状态筛选 | ✅ 已完成 | 筛选启用/禁用状态的部门 |
| 编辑时排除自身 | ✅ 已完成 | 编辑部门时不能选择自己作为父部门 |
| 层级自动设置 | ✅ 已完成 | 创建时层级默认为1 |
| 排序管理 | ✅ 已完成 | 通过 sort 字段控制部门显示顺序 |

**字段：**
- `parent_id` - 父部门ID（默认0为顶级部门）
- `name` - 部门名称（必填，最大100字符）
- `code` - 部门编码
- `level` - 层级（默认1）
- `sort` - 排序（默认0）
- `status` - 状态（启用/禁用）
- `description` - 部门描述

---

### 1.2 员工管理

**功能描述：** 管理系统员工信息，支持员工与部门的多对多关联。

| 功能点 | 状态 | 说明 |
| ------ | ---- | ---- |
| 员工列表展示 | ✅ 已完成 | 展示所有员工信息，支持分页 |
| 新建员工 | ✅ 已完成 | 创建新员工，密码在创建时必填 |
| 编辑员工 | ✅ 已完成 | 修改员工信息，密码选填（不填则不修改） |
| 删除员工 | ✅ 已完成 | 支持单个删除和批量删除 |
| 员工搜索 | ✅ 已完成 | 按姓名、邮箱、职位搜索 |
| 职位管理 | ✅ 已完成 | 记录员工职位名称 |
| 邮箱非必填 | ✅ 已完成 | 邮箱字段改为可选 |

**字段：**
- `name` - 姓名（必填）
- `email` - 邮箱（可选，唯一）
- `password` - 密码（创建时必填，编辑时选填）
- `position` - 职位

---

### 1.3 部门员工关联管理

**功能描述：** 在部门详情页管理该部门的员工，支持关联和创建两种模式。

| 功能点 | 状态 | 说明 |
| ------ | ---- | ---- |
| 部门员工列表 | ✅ 已完成 | 在部门详情页展示该部门所有员工 |
| 关联已有员工 | ✅ 已完成 | 从系统中选择已有员工关联到当前部门 |
| 创建新员工并关联 | ✅ 已完成 | 创建新员工的同时关联到当前部门 |
| 移除员工 | ✅ 已完成 | 将员工从当前部门移除（不删除员工本身） |
| 删除员工 | ✅ 已完成 | 彻底删除员工（同步解除所有部门关联） |
| 批量移除 | ✅ 已完成 | 批量将员工从当前部门移除 |
| 主部门标记 | ✅ 已完成 | 标记员工的主部门 |
| 编辑主部门状态 | ✅ 已完成 | 编辑员工时修改主部门状态 |
| 创建时设置主部门 | ✅ 已完成 | 创建员工时设置是否为主部门 |
| 关联时默认非主部门 | ✅ 已完成 | 关联已有员工时默认非主部门 |
| 排除已关联员工 | ✅ 已完成 | 关联员工时只显示未关联到当前部门的员工 |

**字段：**
- `name` - 姓名
- `email` - 邮箱
- `password` - 密码
- `position` - 职位
- `is_primary` - 是否主部门

---

## 模块二：数据字典管理

### 2.1 ICD 编码管理

**功能描述：** 管理国际疾病分类（ICD）编码字典。

| 功能点 | 状态 | 说明 |
| ------ | ---- | ---- |
| ICD 编码列表展示 | ✅ 已完成 | 展示所有 ICD 编码，支持分页 |
| 新建 ICD 编码 | ✅ 已完成 | 创建新的疾病编码 |
| 编辑 ICD 编码 | ✅ 已完成 | 修改编码信息 |
| 删除 ICD 编码 | ✅ 已完成 | 支持单个删除和批量删除 |
| ICD 编码搜索 | ✅ 已完成 | 按编码、疾病名称搜索 |
| 分类筛选 | ✅ 已完成 | 按分类过滤 |
| 状态筛选 | ✅ 已完成 | 筛选启用/禁用状态 |

**字段：**
- `code` - ICD 编码（必填，唯一）
- `name` - 疾病名称（必填）
- `category` - 分类
- `description` - 描述
- `status` - 状态（启用/禁用）

---

### 2.2 康复套餐管理

**功能描述：** 管理康复服务套餐字典，供客户购买参考。

| 功能点 | 状态 | 说明 |
| ------ | ---- | ---- |
| 套餐列表展示 | ✅ 已完成 | 展示所有套餐，支持分页 |
| 新建套餐 | ✅ 已完成 | 创建新套餐 |
| 编辑套餐 | ✅ 已完成 | 修改套餐信息 |
| 删除套餐 | ✅ 已完成 | 支持单个删除和批量删除 |
| 套餐搜索 | ✅ 已完成 | 按编码、名称搜索 |
| 状态筛选 | ✅ 已完成 | 筛选启用/禁用状态 |
| 套餐类型分类 | ✅ 已完成 | 支持6种套餐类型 |
| 价格管理 | ✅ 已完成 | 记录原价、现价、均价 |
| 次数管理 | ✅ 已完成 | 记录总次数和有效期 |
| 延期配置 | ✅ 已完成 | 配置是否可延期及延期天数 |
| 共享配置 | ✅ 已完成 | 配置套餐是否可共享 |

**字段：**
- `package_code` - 套餐编码（必填，唯一）
- `name` - 套餐名称（必填）
- `description` - 套餐描述
- `price` - 套餐价格
- `total_sessions` - 总次数
- `validity_days` - 有效期（天）
- `status` - 状态（启用/禁用）
- `package_type` - 套餐类型（单次/疗程卡/月卡/季卡/特惠次卡/单项服务）
- `original_price` - 原始价格
- `average_price` - 均价
- `is_extendable` - 是否可延期
- `extension_days` - 可延期天数
- `is_shareable` - 是否可共享

---

## 模块三：客户管理

### 3.1 客户档案管理

**功能描述：** 管理客户基本信息档案。

| 功能点 | 状态 | 说明 |
| ------ | ---- | ---- |
| 客户列表展示 | ✅ 已完成 | 展示所有客户，支持分页 |
| 新建客户档案 | ✅ 已完成 | 创建新客户档案 |
| 编辑客户档案 | ✅ 已完成 | 修改客户信息 |
| 删除客户档案 | ✅ 已完成 | 支持单个删除和批量删除 |
| 客户搜索 | ✅ 已完成 | 按姓名、电话搜索 |
| 客户编号自动生成 | ✅ 已完成 | 系统自动生成唯一编号 |
| 客户详情页 | ✅ 已完成 | 使用 Infolist + Tabs 展示 |
| 快速划扣 | ✅ 已完成 | 列表页快捷操作列，支持一键划扣并自动计算服务提成 |
| 购买套餐 | ✅ 已完成 | 列表页快捷操作列，支持一键开单及自动计算销售提成 |
| 散客收银 | ✅ 已完成 | 列表页快捷操作列，一键合并建单次资产+瞬间划扣归档+算提成，实现散客消费闭环 |
| 多套餐聚合展示 | ✅ 已完成 | 客户列表"当前有效套餐"列以 Badge 展示所有有效套餐，"可用总次数"列聚合所有有效套餐剩余次数之和 |
| 客户康复次数 | ✅ 已完成 | 客户列表在"可用总次数"与"最近康复日期"之间新增"康复次数"列；通过关联子查询按客户汇总康复服务次数，口径与仪表板服务次数一致（`SUM(CASE WHEN deducted_sessions > 0 THEN deducted_sessions ELSE 1 END)`），支持点击排序且无 N+1 |
| 营销活动模块 | ✅ 已完成 | 独立 Campaign 模块，支持限时购买套餐自动叠加赠送次数，购买/升级套餐时自动匹配进行中的活动 |
| 多选开单员工平分提成 | ✅ 已完成 | 购买/升级套餐时开单员工支持多选，销售提成自动在选中员工间平均分配，记录在 patient_package_sales 中间表 |
| 客户档案导出 | ✅ 已完成 | 客户档案列表页支持同步导出为 .xlsx，顶部「导出客户」按当前搜索/筛选结果导出，勾选框批量「导出选中客户」；手机号防科学计数法，套餐/次数/最近康复日期等字段聚合展示 |

**客户详情页 Tabs：**
| Tab 名称 | 状态 | 说明 |
| -------- | ---- | ---- |
| 基本信息 | ✅ 已完成 | 展示客户基础信息 |
| 医疗与影像记录 | ⏳ 待开发 | 预留，待第三阶段开发 |
| 康复体态评估 | ✅ 已完成 | 包含评估记录关联管理器 |
| 财务与资产 | ✅ 已完成 | 包含两个关联管理器：套餐包管理、消费流水 |

**字段：**
- `patient_id` - 客户编号（唯一）
- `name` - 姓名
- `phone` - 联系电话
- `join_date` - 建档日期
- `membership_no` - 会员号
- `initial_symptoms` - 初始症状

---

## 模块四：财务管理

### 4.1 客户套餐包管理（资产表）

**功能描述：** 管理客户购买的套餐包，记录剩余次数等资产信息，在客户详情页的"财务与资产"Tab下展示。

| 功能点 | 状态 | 说明 |
| ------ | ---- | ---- |
| 套餐包列表 | ✅ 已完成 | 在客户详情页展示该客户所有套餐包 |
| 选择康复套餐 | ✅ 已完成 | 新建时可选择"康复套餐"字典中的套餐 |
| 自动填充数据 | ✅ 已完成 | 选择康复套餐后自动填充套餐信息（仅复制，不使用外键关联） |
| 自动计算有效期 | ✅ 已完成 | 到期日期 = 购买日期 + (康复套餐有效期 + 可延期天数) |
| 新建套餐包 | ✅ 已完成 | 为客户添加新套餐包，有"新建"按钮 |
| 编辑套餐包 | ✅ 已完成 | 修改套餐包信息 |
| 删除套餐包 | ✅ 已完成 | 删除套餐包（级联删除关联消费记录） |
| 状态管理 | ✅ 已完成 | 标记套餐包为 active/completed |
| 自动标记完成 | ✅ 已完成 | 剩余次数≤0 时自动标记为已完成 |
| 次数扣减 | ✅ 已完成 | 创建消费记录时自动扣减剩余次数 |
| 余额不足拦截 | ✅ 已完成 | 扣减时检查余额，不足则拦截 |
| 事务保护 | ✅ 已完成 | 扣减操作使用数据库事务 |
| 共享交易 Service | ✅ 已完成 | 购买/升级、普通套餐维护统一调用 `App\Services\PackageService`；会员划扣、散客/体验开单、单次散客收银及服务提成统一调用 `ConsumptionService`；预约创建/更新统一调用 `AppointmentService`，供 Web 与 `/api/v1` 复用 |

**字段：**
- `patient_profile_id` - 关联客户ID（外键）
- `package_code` - 套餐编码（从康复套餐复制）
- `package_name` - 套餐名称（从康复套餐复制）
- `package_type` - 套餐类型（从康复套餐复制）
- `total_sessions` - 总次数（从康复套餐复制）
- `remaining_sessions` - 剩余次数
- `price` - 套餐价格（从康复套餐复制）
- `original_price` - 原价（从康复套餐复制）
- `average_price` - 均价（从康复套餐复制）
- `status` - 状态（active/completed）
- `description` - 套餐描述（从康复套餐复制）
- `is_extendable` - 是否可延期（从康复套餐复制）
- `extension_days` - 可延期天数（从康复套餐复制）
- `is_shareable` - 是否可共享（从康复套餐复制）
- `purchase_date` - 购买日期
- `expiry_date` - 到期日期（自动计算）

---

### 4.2 消费记录管理（流水表）

**功能描述：** 记录每次康复消费的流水明细，在客户详情页的"财务与资产"Tab下展示。

| 功能点 | 状态 | 说明 |
| ------ | ---- | ---- |
| 消费记录列表 | ✅ 已完成 | 在客户详情页展示该客户所有消费记录 |
| 新建消费记录 | ✅ 已完成 | 记录一次康复消费，有"新建"按钮 |
| 编辑消费记录 | ✅ 已完成 | 修改消费记录 |
| 删除消费记录 | ✅ 已完成 | 删除消费记录 |
| 选择套餐包 | ✅ 已完成 | 下拉选择客户的有效套餐包 |
| 自动扣减逻辑 | ✅ 已完成 | 创建记录时自动扣减套餐包剩余次数 |
| 记录剩余次数快照 | ✅ 已完成 | 记录消费时的剩余次数 |

**字段：**
- `patient_profile_id` - 关联客户ID（外键）
- `patient_package_id` - 关联套餐包ID（外键，可为空）
- `package_name` - 套餐名称
- `deducted_sessions` - 本次扣减次数（默认1）
- `remaining_sessions` - 剩余次数（快照）
- `treatment_date` - 康复日期
- `treatment_content` - 康复内容

---

## 模块五：康复专科 SOP

### 5.1 康复体态评估管理

**功能描述：** 管理康复评估记录，支持围度、柔软度、体态标签等结构化数据录入，在客户详情页的"康复体态评估"Tab下展示。

| 功能点 | 状态 | 说明 |
| ------ | ---- | ---- |
| 评估记录列表 | ✅ 已完成 | 在客户详情页展示该客户所有评估记录 |
| 自动生成评估编号 | ✅ 已完成 | 创建时自动生成唯一评估编号 |
| 选择评估类型 | ✅ 已完成 | 支持初评、复评、末评三种类型 |
| 基础体测录入 | ✅ 已完成 | 身高、体重、BMI、体脂率录入 |
| 详细围度录入 | ✅ 已完成 | 使用Dot Notation映射JSON，包括胸围、腰围、臀围、左右臂、左右大腿 |
| 柔软度评估 | ✅ 已完成 | 使用Dot Notation映射JSON，躯干、腘绳肌、髂腰肌群、股四头肌、小腿、肩部等 |
| 体态评估-侧面观 | ✅ 已完成 | 使用Dot Notation映射JSON，支持多选 |
| 体态评估-背面观 | ✅ 已完成 | 使用Dot Notation映射JSON，支持多选 |
| 人体实景图谱画板 | ✅ 已完成 | 上传真实照片作为背景，支持涂鸦标记 |
| Base64图谱压缩 | ✅ 已完成 | 使用Intervention Image处理，最大宽度800px，输出WebP格式（质量80%） |
| 影像照片深度压缩 | ✅ 已完成 | 使用Intervention Image强制转WebP（50%质量），按天分组存储，极限压缩至原图20%以下 |
| 影像对比防变形 | ✅ 已完成 | 固定3:4比例容器+绝对定位，解决横竖版照片混排对齐问题 |
| 移动端触摸支持 | ✅ 已完成 | 支持触摸和鼠标操作 |
| 红色画笔绘制 | ✅ 已完成 | 3px红色自由画笔 |
| 清除涂鸦功能 | ✅ 已完成 | 保留背景图，清除所有涂鸦 |
| Base64 转文件保存 | ✅ 已完成 | 提交时自动将 Base64 转换为物理图片 |
| 图片回显加载 | ✅ 已完成 | 编辑时自动加载已保存的图片 |
| 状态管理 | ✅ 已完成 | 标记为草稿或已完成 |
| 新增评估记录 | ✅ 已完成 | 为客户添加新评估记录 |
| 编辑评估记录 | ✅ 已完成 | 修改评估记录信息 |
| 删除评估记录 | ✅ 已完成 | 删除评估记录 |
| 评估记录筛选 | ✅ 已完成 | 按评估类型和状态筛选 |
| 按日期排序 | ✅ 已完成 | 默认按评估日期倒序排列 |
| 评估逻辑服务化（AssessmentService） | ✅ 已完成 | 抽离评估编号生成、BMI 计算、实景图谱压缩、结构化 JSON 清洗与成效对比引擎至 `app/Services/AssessmentService`，Web 端与移动端 API 共用，保证数据结构与计算口径 100% 一致 |

**字段：**
- `assessment_no` - 评估编号（自动生成）
- `assessment_date` - 评估日期
- `assessment_type` - 类型（1-初评，2-复评，3-末评）
- `height` - 身高
- `weight` - 体重
- `bmi` - BMI
- `body_fat_rate` - 体脂率
- `circumference` - 围度数据（JSON）
- `flexibility` - 柔软度数据（JSON）
- `posture_tags` - 体态标签（JSON）
- `body_canvas_path` - 实景图谱路径（保存为物理图片）
- `remark` - 备注
- `status` - 状态（0-草稿，1-已完成）

---

### 5.2 康复成效对比系统

**功能描述：** 对比同一客户的多次评估记录（最多5条），展示数据宽表，总成效基于首尾记录计算差值，帮助康复师直观了解康复效果。

| 功能点 | 状态 | 说明 |
| ------ | ---- | ---- |
| 批量选择评估记录 | ✅ 已完成 | 在评估列表支持选择2-5条记录 |
| 对比成效按钮 | ✅ 已完成 | 点击后跳转到对比页面 |
| 数据宽表展示 | ✅ 已完成 | 展示所有选中记录的完整数据 |
| 首尾记录差值计算 | ✅ 已完成 | 基于日期最前和最后记录计算差值 |
| 基础体测对比 | ✅ 已完成 | 身高、体重、BMI、体脂率的差值计算 |
| 详细围度对比 | ✅ 已完成 | 胸围、腰围、臀围、左右臂、左右大腿围的差值 |
| 柔软度评估对比 | ✅ 已完成 | 对比躯干、腘绳肌、髂腰肌群等的变化 |
| 体态评估-侧面对比 | ✅ 已完成 | 对比头部、颈椎、肩胛骨等侧面的变化 |
| 体态评估-背面对比 | ✅ 已完成 | 对比颈椎、肩部、肩胛骨等背面的变化 |
| 成效可视化 | ✅ 已完成 | 数值变好（减小）用绿色向下箭头，变差用红色向上箭头 |
| 定性对比展示 | ✅ 已完成 | 非数值对比显示"有变化"或"无变化" |
| 打印报告 | ✅ 已完成 | 支持一键打印，使用Tailwind print:hidden优化打印样式 |
| 返回功能 | ✅ 已完成 | 支持返回上一页 |

**对比内容：**
- 数据宽表：所有选中记录的完整数据（2-5条）
- 总成效：基于首尾记录计算差值
- 基础体测：身高、体重、BMI、体脂率
- 详细围度：胸围、腰围、臀围、左右臂、左右大腿围
- 柔软度评估：躯干、腘绳肌、髂腰肌群、股四头肌、小腿肌群、肩部
- 体态评估-侧面：头部、颈椎、肩胛骨、胸椎、腰椎、骨盆、膝关节
- 体态评估-背面：颈椎、肩部、肩胛骨、胸腰椎、骨盆、膝关节、足弓
- 数值对比：绿色（&darr;）表示好转，红色（&uarr;）表示变差
- 定性对比：显示"有变化"或"无变化"

---

### 5.3 影像对比记录管理

**功能描述：** 管理康复前、康复后及康复中的影像记录，按 6 个标准体态视角保存照片与步姿视频，并支持多记录分屏对比。

| 功能点 | 状态 | 说明 |
| ------ | ---- | ---- |
| 影像记录列表 | ✅ 已完成 | 客户详情页展示该客户全部影像记录，支持按类型筛选、按康复日期倒序 |
| 自动生成记录编号 | ✅ 已完成 | 创建时自动生成 `IR + YmdHis + 3位随机数` 唯一记录编号 |
| 选择记录类型 | ✅ 已完成 | 支持康复前（1）、康复后（2）、康复中（3） |
| 上传多张图片 | ✅ 已完成 | 固定 6 视角键：`front`、`forward_bending`、`back`、`left_side`、`right_side`、`back_sitting`；经 `ImagingService` 压缩为 WebP（宽≤1080、质量 50），按 `imaging/Y/m/d/` 存储 |
| 上传视频 | ✅ 已完成 | 支持 mp4/mov 步姿视频；新 API 上传至 `imaging/videos/Y-m-d/`，历史 `imaging_videos/` 路径保持兼容 |
| 新增影像记录 | ✅ 已完成 | 为客户添加新影像记录，可关联套餐扣减 |
| 编辑影像记录 | ✅ 已完成 | 修改影像记录信息、替换照片或视频 |
| 删除影像记录 | ✅ 已完成（Web） | Web 端可删除；Pad API 不开放硬删除 |
| 影像对比展示 | ✅ 已完成 | 同一客户 2–5 条记录分屏对比，固定日期/6 视角/备注/视频行；URL 统一由 `ImagingService` 解析 |
| 共享影像服务层 | ✅ 已完成 | `app/Services/ImagingService.php` 统一编号、照片压缩、视频存储、URL 解析、6 视角展示与前后配对；读取兼容历史 `side_sitting` 别名，落库结构保持不变 |

**字段：**
- `record_no` - 记录编号（自动生成）
- `record_type` - 类型（1-康复前，2-康复后）
- `treatment_date` - 康复日期
- `photo_urls` - 图片路径（JSON）
- `video_url` - 视频路径
- `remark` - 备注

---

## 模块六：预约管理

### 6.1 预约看板

**功能描述：** 使用开源的 saade/filament-fullcalendar（基于 FullCalendar）开发预约看板，清晰展示一个月的预约情况，包含预约时间、客人信息、康复师、备注等关键信息。

| 功能点 | 状态 | 说明 |
| ------ | ---- | ---- |
| Appointment 模型 | ✅ 已完成 | 包含客户、康复师、起止时间、备注、状态等字段 |
| appointments 迁移 | ✅ 已完成 | 已创建索引及外键约束 |
| FullCalendar 扩展包 | ✅ 已完成 | 安装 `saade/filament-fullcalendar` v3.2.4 |
| FullCalendar Widget | ✅ 已完成 | `AppointmentCalendarWidget` 继承 FullCalendarWidget，实现 `fetchEvents` 动态加载 |
| 独立导航页面 | ✅ 已完成 | `AppointmentCalendarPage` 挂载 Widget，侧边菜单入口 |
| 事件数据格式化 | ✅ 已完成 | 输出 id, title（客户名·康复师）, start, end, color, extendedProps（备注/状态） |
| 状态颜色区分 | ✅ 已完成 | 已预约=蓝色，已履约=绿色，已取消=灰色 |
| 大屏全屏模式 | ✅ 已完成 | 顶部"大屏模式"按钮，点击隐藏侧边栏和顶栏，日历撑满屏幕 |
| 大屏宽度自适应 | ✅ 已完成 | 页面强制使用 100% 全宽，取消最大宽度限制 |
| 全屏自动刷新 | ✅ 已完成 | 5 分钟自动刷新（`$pollingInterval = '300s'`） |
| 行高自适应 | ✅ 已完成 | FullCalendar `expandRows => true` 自动拉伸行高填满容器 |
| 文本换行 | ✅ 已完成 | `.fc-timegrid-event .fc-event-main { white-space: normal }` 强制换行 |
| 散客预约支持 | ✅ 已完成 | 预约表单新增「无档案散客预约」Toggle，开启后隐藏客户下拉，显示散客姓名输入框 |
| 散客视图兼容 | ✅ 已完成 | 新增 `client_name` 访问器，日历看板统一显示"姓名 (散客)"或会员姓名 |
| 预约导出 | ✅ 已完成 | 预约看板右上角「导出预约」，弹窗按开始/结束日期、康复师（多选）、状态（多选）筛选，同步导出为 .xlsx；含预约日期/时间段/客户姓名/客户类型/客户编号/联系电话/康复师/状态/备注，状态映射中文，手机号防科学计数法 |

**涉及文件：**
- `app/Models/Appointment.php`
- `database/migrations/2026_06_08_160009_create_appointments_table.php`
- `database/migrations/2026_06_18_225608_make_appointments_therapist_id_nullable.php`
- `database/migrations/2026_09_04_142650_add_guest_support_to_appointments_table.php`
- `app/Filament/Widgets/AppointmentCalendarWidget.php`
- `app/Filament/Pages/AppointmentCalendarPage.php`
- `resources/views/filament/pages/appointment-calendar-page.blade.php`

---

## 模块八：全量康复记录看板

### 8.1 全量康复记录只读看板

**功能描述：** 集中展示所有客户的划扣与康复日志，仅提供浏览和跳转能力，支持散客/体验客户快捷开单。

| 功能点 | 状态 | 说明 |
| ------ | ---- | ---- |
| ConsumptionRecord Resource | ✅ 已完成 | 使用 `--simple` 参数生成，仅保留 List 页面 |
| 权限控制 | ✅ 已完成 | 重写 `canCreate()`、`canEdit()`、`canDelete()` 返回 false |
| 默认排序 | ✅ 已完成 | 按康复日期倒序排列 |
| 按月份筛选 | ✅ 已完成 | 新增 `treatment_month` 筛选器：`康复月份` 可搜索下拉，placeholder「全部月份」；选项由 `consumption_records.treatment_date` 的不重复 `YYYY-MM` 倒序生成，显示为 `YYYY年MM月`，并确保当前月始终置顶；选中后按当月起止日期 `whereBetween` 过滤（覆盖每月 1 日与月末，便于命中日期索引），激活时显示可关闭徽章「康复月份: YYYY年MM月」；清除后恢复全部记录 |
| 数据列展示 | ✅ 已完成 | 康复日期、类型标签、客户名称（加粗）、关联套餐、康复师（badge）、消耗次数（badge）、康复内容/备注（截断+tooltip） |
| 查看档案跳转 | ✅ 已完成 | 自定义 Action 点击跳转到该客户的档案编辑页（散客时隐藏） |
| 中文标题 | ✅ 已完成 | 页面标题和导航标签均为中文"康复记录" |
| 导航分组 | ✅ 已完成 | 归入"数据报表"导航组 |
| 散客/体验开单 | ✅ 已完成 | 列表页头部"散客/体验开单"按钮，快捷创建无档案客户的消费记录并自动计算康复师提成 |
| 散客标识 | ✅ 已完成 | 客户名称列自动显示灰色"散客 (无档案)"徽章，金额列仅散客可见 |
| 散客提成兼容 | ✅ 已完成 | 员工提成报表、Excel 导出均兼容散客记录，按绑定康复师正常计算服务提成 |
| 开单类型标记 | ✅ 已完成 | source_type 字段：0-会员，1-体验。散客开单默认体验，客户档案开单默认会员。表格以彩色badge展示 |
| 康复师直接列表 | ✅ 已完成 | 开单表单康复师字段改为直接列出全部员工选项，支持多选+搜索 |
| 金额零元支持 | ✅ 已完成 | 开单金额默认值为0元，允许0金额开单 |
| 客户电子签名凭证 | ✅ 已完成 | `consumption_records.customer_signature_path` 保存签名图片路径，模型提供完整 URL；后台列表显示“已签名”徽章并可点击查看原图 |

**涉及文件：**
- `app/Filament/Resources/ConsumptionRecordResource.php`
- `app/Filament/Resources/ConsumptionRecordResource/Pages/ManageConsumptionRecords.php`
- `app/Models/ConsumptionRecord.php`
- `app/Filament/Pages/EmployeeCommissionReport.php`
- `app/Exports/ServiceDetailSheet.php`
- `database/migrations/2026_08_22_221341_modify_patient_profile_id_nullable_on_consumption_records_table.php`
- `database/migrations/2026_08_22_221512_add_amount_to_consumption_records_table.php`
- `database/migrations/2026_08_24_152733_add_source_type_to_consumption_records_table.php`
- `database/migrations/2026_08_24_154729_change_source_type_to_tinyint_on_consumption_records_table.php`

---

## 模块七：数据看板（Dashboard）

### 6.1 核心指标统计卡片

**功能描述：** 在系统首页展示机构运营核心指标的统计卡片，直观展示健康度和经营分析数据。

| 功能点 | 状态 | 说明 |
| ------ | ---- | ---- |
| 总销售额统计 | ✅ 已完成 | 统计所有客户套餐包的总价，钞票图标 |
| 本月销售额统计 | ✅ 已完成 | 统计本月新增订单金额，与上月对比，美元图标 |
| 本月服务产值 | ✅ 已完成 | 计算本月实际服务产生的价值，星光图标 |
| 本月服务人次 | ✅ 已完成 | 统计本月内产生划扣的去重客户数，用户群图标 |
| 累计服务总次数 | ✅ 已完成 | 统计系统所有划扣记录总数，文档勾选图标 |
| 待处理预警 | ✅ 已完成 | 余额不足3次或超30天未到店，警示三角图标 |
| 待唤醒客户 | ✅ 已完成 | 30天未到店但有余额的客户，危险色 |
| 客户复购率 | ✅ 已完成 | 购买过2个及以上套餐的客户占比，灰色/绿色 |
| 最受欢迎项目 | ✅ 已完成 | 订单量最多的套餐名称，黄色火焰图标 |
| 卡片布局 | ✅ 已完成 | 每行3个卡片布局 |
| 顶部优先展示 | ✅ 已完成 | sort=1 确保在 Dashboard 最上方 |

**统计卡片详细说明：**

| 卡片 | 统计逻辑 | 涉及表字段 | 颜色/图标 |
|------|----------|------------|-----------|
| **总销售额** | `PatientPackage::sum('price')` | `patient_packages.price` | 绿色，heroicon-o-banknotes |
| **本月销售额** | 本月 `purchase_date` 的套餐总价，与上月对比 | `patient_packages.purchase_date`, `patient_packages.price` | 绿色/红色，heroicon-o-currency-dollar |
| **本月服务产值** | SUM(单次均价 × 扣减次数)：`ConsumptionRecord` 关联 `PatientPackage` | `consumption_records.treatment_date`, `patient_packages.average_price`, `consumption_records.deducted_sessions` | 蓝色，heroicon-o-sparkles |
| **本月服务人次** | 本月 `treatment_date` 的去重客户数 | `consumption_records.treatment_date`, `consumption_records.patient_profile_id` | 信息色，heroicon-o-users |
| **累计服务总次数** | `ConsumptionRecord::sum('deducted_sessions')` | `consumption_records.deducted_sessions` | 警告色，heroicon-o-clipboard-document-check |
| **待处理预警** | 余额≤3次 OR 30天内无划扣的活跃套餐 | `patient_packages.status`, `patient_packages.remaining_sessions`, `consumption_records.treatment_date` | 危险色，heroicon-o-exclamation-triangle |
| **待唤醒客户（30天未到店）** | 活跃、有余额且30天无划扣 | `patient_packages.status`, `patient_packages.remaining_sessions`, `consumption_records.treatment_date` | 危险色，heroicon-o-exclamation-triangle |
| **客户复购率** | (购买≥2个套餐的客户数 / 总成交客户数) × 100% | `patient_profiles.id`, `patient_packages.patient_profile_id` | >20%绿色否则灰色，heroicon-o-arrow-path |
| **最受欢迎项目** | 订单量最多的套餐名称 | `patient_packages.package_name` | 警告色，heroicon-o-fire |

**待唤醒客户查询逻辑：**
1. 筛选条件 1：`status = 'active'`（套餐有效）
2. 筛选条件 2：`remaining_sessions > 0`（有余额）
3. 筛选条件 3：`whereDoesntHave('consumptionRecords')` + 子查询 `treatment_date >= 30天前`（最近30天无划扣）
4. 合并以上条件，统计记录数

---

### 6.2 年度月度统计图表（双图并排 + 服务指标全宽图）

**功能描述：** 在统计卡片下方以 2 列网格同行展示销售额/服务产值双折线图与新增客户柱状图，各占 50% 宽度；其下新增一张占满整行的「月度服务人次与服务次数」双折线图，高度统一为 300px。顶部统计卡片 `DashboardStatsOverview` 保持 `columnSpan='full'`、`sort=1`；图表 `sort=2/3/4`。桌面端网格列数为 `['md' => 2, 'xl' => 2]`。

| 功能点 | 状态 | 说明 |
| ------ | ---- | ---- |
| 双折线图：月度销售额与服务产值 | ✅ 已完成 | 今年 1–12 月，两条平滑曲线（tension 0.3），图例开启，Y 轴从 0 开始 |
| 柱状图：月度新增客户人数 | ✅ 已完成 | 今年 1–12 月，翡翠绿 `#10b981`，Y 轴从 0 开始且仅显示整数刻度 |
| 双折线图：月度服务人次与服务次数 | ✅ 已完成 | `MonthlyServiceMetricsChart`，`sort=4`、`columnSpan='full'`、最大高度 300px；青蓝 `#06b6d4` 人次曲线 + 紫色 `#8b5cf6` 次数曲线，tension 0.3，图例开启，Y 轴从 0 开始且仅显示整数刻度 |
| 缺失月份补 0 | ✅ 已完成 | 三图均固定 1–12 月标签，无数据月份补 0 |
| 口径对齐 | ✅ 已完成 | 销售额/服务产值与上方统计卡片一致；服务人次由 `ConsumptionRecord::monthlyServiceMetrics()` 统一聚合，卡片与图表共用 `COUNT(DISTINCT patient_profile_id)`，无档案散客（NULL）不计人次；服务次数按 `treatment_date` 汇总，`deducted_sessions` 为 0/NULL 时每条兜底 1 次，散客体验记录正常计入 |
| 旧图清理 | ✅ 已完成 | 移除功能重叠的 `RevenueChart`，避免仪表板出现重复图表 |

**图表 1：月度销售额与服务产值（双折线图）**

| 项 | 配置 |
| ---- | ---- |
| 标题 | `{今年}年 月度销售额与服务产值趋势` |
| 销售额曲线 | 暖橙 `#f59e0b`，按 `patient_packages.purchase_date` 汇总 `SUM(price)` |
| 服务产值曲线 | 蓝 `#3b82f6`，按 `consumption_records.treatment_date` 关联套餐后汇总 `SUM(average_price * deducted_sessions)` |
| X 轴 | 固定 `1月` … `12月` |
| 交互 | `legend.display=true`；`scales.y.beginAtZero=true` |

**图表 2：月度新增客户人数（柱状图）**

| 项 | 配置 |
| ---- | ---- |
| 标题 | `{今年}年 月度新增客户人数` |
| 统计口径 | `patient_profiles` 表，日期取 `COALESCE(join_date, DATE(created_at))`，按月聚合计数 |
| 配色 | 边框 `#10b981`，半透明填充 `rgba(16, 185, 129, 0.5)`，`borderRadius=4` |
| Y 轴 | `beginAtZero=true`，`ticks.precision=0`（仅整数刻度） |

**图表 3：月度服务人次与服务次数（双折线图，全宽）**

| 项 | 配置 |
| ---- | ---- |
| 标题 | `{今年}年 月度服务人次与服务次数趋势` |
| 服务人次曲线 | 青蓝 `#06b6d4`，每月 `COUNT(DISTINCT patient_profile_id)`，与顶部“本月服务人次”卡片同源，NULL 散客不计 |
| 服务次数曲线 | 紫色 `#8b5cf6`，每月 `SUM(CASE WHEN deducted_sessions > 0 THEN deducted_sessions ELSE 1 END)`，包含散客与体验记录 |
| X 轴 | 固定 `1月` … `12月`，缺失月份补 0 |
| 布局/交互 | `sort=4`、`columnSpan='full'`、`maxHeight='300px'`；`legend.display=true`；`scales.y.beginAtZero=true`、`ticks.precision=0` |

**文件位置：**
- `app/Filament/Pages/Dashboard.php`（2 列布局与 widget 注册）
- `app/Filament/Widgets/DashboardStatsOverview.php`（顶部统计卡片，`columnSpan='full'`、`sort=1`）
- `app/Filament/Widgets/MonthlyRevenueAndOutputChart.php`（双折线图，`sort=2`）
- `app/Filament/Widgets/MonthlyNewPatientsChart.php`（柱状图，`sort=3`）
- `app/Filament/Widgets/MonthlyServiceMetricsChart.php`（服务人次/次数双折线图，`sort=4`）
- `app/Models/ConsumptionRecord.php`（`monthlyServiceMetrics()` 统一月度聚合口径）

---

## 开发中功能

| 模块 | 功能 | 状态 | 说明 |
| ---- | ---- | ---- | ---- |
| 客户档案 | 医疗与影像记录 | ⏳ 待开发 | 第三阶段功能 |
| 康复专科 SOP | 影像对比展示 | ⏳ 待开发 | 第三阶段功能 |
| 财务模块 | 电子签名确认 | ⏳ 待开发 | 康复后客户电子签名 |
| 财务模块 | 消费通知推送 | ⏳ 待开发 | 第四阶段功能 |

---

## 模块七：员工绩效与提成

### 7.1 提成设置

**功能描述：** 在康复套餐中设置单次服务的提成金额。

| 功能点 | 状态 | 说明 |
| ------ | ---- | ---- |
| 套餐提成设置 | ✅ 已完成 | 在康复套餐表单中添加「单次服务提成金额」字段 |

**涉及字段：**
- `rehab_packages.commission_per_service` - 单次服务提成金额

### 7.2 划扣记录与提成分配

**功能描述：** 在创建划扣记录时选择服务员工，系统自动计算并分配提成。

| 功能点 | 状态 | 说明 |
| ------ | ---- | ---- |
| 员工多选 | ✅ 已完成 | 在划扣表单中支持多选服务员工 |
| 提成自动计算 | ✅ 已完成 | 根据套餐设置的提成 × 扣减次数计算总提成 |
| 提成平分 | ✅ 已完成 | 总提成在选中的员工间平分 |
| 划扣记录显示员工 | ✅ 已完成 | 在划扣表格中显示服务员工列表 |

**涉及表：**
- `consumption_record_user` - 划扣记录与员工的中间表，存储提成金额

### 7.3 员工月度提成报表

**功能描述：** 查看各员工月度提成汇总及详细记录。

| 功能点 | 状态 | 说明 |
| ------ | ---- | ---- |
| 月度提成汇总 | ✅ 已完成 | 显示各员工当月总提成和服务次数 |
| 月份筛选 | ✅ 已完成 | 支持选择任意月份统计 |
| 查看详情 | ✅ 已完成 | 点击查看该员工当月的所有服务记录明细 |

**文件位置：**
- `app/Filament/Pages/EmployeeCommissionReport.php`

### 7.4 客户转化分析（新增）

**功能描述：** 在「数据报表」分组下按月统计新增客户的转化率与转化周期（从建档到首次购买套餐的天数），采用 Cohort 同期群口径。

| 功能点 | 状态 | 说明 |
| ------ | ---- | ---- |
| 同期群口径 | ✅ 已完成 | 建档日期 `COALESCE(join_date, DATE(created_at))`，首购日期 `COALESCE(purchase_date, DATE(created_at))`；转化周期取自然日差值并兜底为非负；`CustomerConversionService` 两条 SQL 完成整年聚合，无 N+1 |
| 年度汇总卡片 | ✅ 已完成 | 5 张卡片：年度新增、已转化（含未转化副标题）、整体转化率、平均/中位转化周期、当日转化（含占已转化百分比） |
| 双图表 | ✅ 已完成 | 左图月度新增/转化柱 + 转化率折线（右轴 0–100%）；右图四档周期分布柱（0天/1-7天/8-30天/30天+）；均复用 Filament 内置 ChartWidget，无外部 CDN |
| 筛选栏 | ✅ 已完成 | 年份下拉（默认当前年，URL 可分享）、排除“单次”套餐开关（默认关闭），切换实时刷新全页 |
| 12 月明细表 | ✅ 已完成 | 每月新增、已转化、转化率、当日转化、平均/中位周期、四档分布人数 |
| 客户下钻弹窗 | ✅ 已完成 | 每行「查看明细」弹窗展示该月全部新增客户，支持 全部/已转化/未转化 切换；姓名新标签页跳转档案编辑；当日转化绿色徽章 |

**文件位置：**
- `app/Services/CustomerConversionService.php`
- `app/Filament/Pages/CustomerConversionReport.php`
- `app/Filament/Widgets/CustomerConversionTrendChart.php`
- `app/Filament/Widgets/CustomerConversionCycleChart.php`
- `resources/views/filament/pages/customer-conversion-report.blade.php`

---

## 模块九：Android Pad / API v1 基础底座

### 9.1 Sanctum 设备鉴权与基础字典

**功能描述：** 面向门店共用 Android Pad 提供 `/api/v1` JSON 接口，使用长期 Sanctum Personal Access Token 鉴权。

| 功能点 | 状态 | 说明 |
| ------ | ---- | ---- |
| 统一响应格式 | ✅ 已完成 | 成功/错误均为 `{code, message, data}`；401/403/404/422/500 返回标准 JSON |
| 账号或邮箱登录 | ✅ 已完成 | `POST /api/v1/auth/login`，支持 `device_name`，登录限流 10 次/分钟 |
| 最小权限 Token | ✅ 已完成 | 仅签发 `pad:appointments`、`pad:patients`、`pad:consumptions`、`pad:assessments`、`pad:imaging`，不包含删除、报表、系统设置权限 |
| 当前设备与账号 | ✅ 已完成 | `GET /api/v1/auth/me` 返回用户、设备名、abilities、最后使用时间和过期时间 |
| 当前设备退出 | ✅ 已完成 | `POST /api/v1/auth/logout` 只删除当前 Token，不影响其他设备 |
| 离职访问控制 | ✅ 已完成 | 已标记离职员工禁止登录；旧 Token 访问时返回 403 并删除当前 Token |
| Pad 初始化字典 | ✅ 已完成 | `GET /api/v1/dictionaries/init` 返回未离职员工、启用套餐、生效活动及赠送规则、预约/消费枚举、体态评估字典 |
| 评估键名对齐 | ✅ 已完成 | 7 个围度键、7 个柔软度键、14 个体态标签键及选项严格对齐现有 Filament 评估表单 |
| 接口契约 | ✅ 已完成 | Phase 0/1 全部接口的请求字段、响应示例、签名传输、分页与错误说明见 [RHIS_API_CONTRACT.md](docs/RHIS_API_CONTRACT.md)；后续接口变更必须同步更新 |

### 9.2 预约看板 API

| 功能点 | 状态 | 说明 |
| ------ | ---- | ---- |
| 预约列表 | ✅ 已完成 | `GET /api/v1/appointments`，支持开始/结束日期、康复师、状态筛选，按开始时间升序 |
| 新建/修改预约 | ✅ 已完成 | `POST/PUT /api/v1/appointments[/{id}]`，复用 `AppointmentService`，严格兼容会员与无档案散客 |
| 状态流转 | ✅ 已完成 | `PATCH /api/v1/appointments/{id}/status`，支持已预约、已履约、已取消 |
| 权限控制 | ✅ 已完成 | 预约路由校验 `pad:appointments`，无权限返回标准 403 JSON |
| 统一展示 | ✅ 已完成 | 返回规范化 `client_name`、`is_guest`、`guest_name`、客户 ID、康复师对象和状态文案 |

### 9.3 客户档案、套餐聚合与购卡升级 API

| 功能点 | 状态 | 说明 |
| ------ | ---- | ---- |
| 客户分页搜索 | ✅ 已完成 | `GET /api/v1/patients`，按姓名、电话、客户编号模糊搜索，默认每页 15 条 |
| 有效套餐聚合 | ✅ 已完成 | 列表返回 `active_packages`、有效套餐数和剩余总次数，复用 `activePackages()` 判定，避免 N+1 |
| 新建客户 | ✅ 已完成 | `POST /api/v1/patients`；可传手工客户编号，未传时生成 `LS+YYYYMMDD+4位序列` 并做唯一重试 |
| 客户详情 | ✅ 已完成 | 返回基本资料、全部套餐及 `is_active`、最近 20 条消费记录；不删除历史套餐 |
| Pad 购卡 | ✅ 已完成 | `POST /api/v1/patients/{id}/packages/purchase`，复用 `PackageService` 的活动赠送、固定到期日、多销售平分逻辑；Pad 明确将 0 天有效期视为永久 |
| Pad 升级/续充 | ✅ 已完成 | `POST /api/v1/patients/{id}/packages/{packageId}/upgrade`，复用次数累计、结转、活动、到期顺延及销售分成逻辑，并校验套餐归属 |
| 权限控制 | ✅ 已完成 | 客户与购卡/升级路由校验 `pad:patients`，不提供删除客户或删除套餐接口 |

### 9.4 快速划扣、体验开单与电子签名 API

| 功能点 | 状态 | 说明 |
| ------ | ---- | ---- |
| 会员快速划扣 | ✅ 已完成 | `POST /api/v1/consumptions/deduct`，严格校验客户归属、余额和正整数次数，复用 `ConsumptionService` 事务扣次及多人服务提成平分，返回最新剩余次数 |
| 无档案体验开单 | ✅ 已完成 | `POST /api/v1/consumptions/anonymous`，允许 0 元，自动写入 `is_anonymous=true`、`source_type=1`，不关联客户或套餐 |
| 签名上传 | ✅ 已完成 | 支持 multipart 图片或 Base64 PNG/WebP，校验真实图片内容和 5 MB 上限，保存到 `signatures/Y-m-d/`；失败事务同步清理文件 |
| 流水查询 | ✅ 已完成 | `GET /api/v1/consumptions`，按指定日期/日期区间、来源类型、客户筛选并分页，预加载客户与康复师 |
| 权限控制 | ✅ 已完成 | 消费接口校验 `pad:consumptions`，不提供删除流水接口 |

### 9.5 体态评估 CRUD 与实景图谱上传 API

**功能描述：** 面向 Android Pad「体态评估」菜单，复用 `AssessmentService` 提供评估记录的列表、详情、新建与更新，支持草稿/已完成状态，兼容 Base64 与 multipart 文件传图。

| 功能点 | 状态 | 说明 |
| ------ | ---- | ---- |
| 全局评估列表 | ✅ 已完成 | `GET /api/v1/assessments`，按评估日期倒序分页，支持 `patient_profile_id`、`assessment_type`、`status`、`keyword`（客户姓名/编号/评估编号）筛选，附带客户简要信息 |
| 客户评估列表 | ✅ 已完成 | `GET /api/v1/patients/{patientId}/assessments`，按评估日期倒序，支持类型与状态筛选 |
| 评估详情 | ✅ 已完成 | `GET /api/v1/assessments/{id}`，返回完整结构化数据与解析后的 `body_canvas_url`，便于移动端回显与二次标注 |
| 新建评估 | ✅ 已完成 | `POST /api/v1/patients/{patientId}/assessments`，支持存为草稿（status=0）或已完成（status=1）；自动生成评估编号、缺省 BMI 自动计算；支持 `body_canvas_image` 文件或 `body_canvas_base64` 传图，经 Intervention 压缩为 WebP（宽≤800、质量 80） |
| 更新评估 | ✅ 已完成 | `PUT /api/v1/assessments/{id}`，兼容 `POST /api/v1/assessments/{id}`（multipart + `_method=PUT`）；未传新画板时保留原 `body_canvas_path`，`clear_body_canvas=true` 时清空 |
| 数据一致性 | ✅ 已完成 | 落库前经 `AssessmentService::sanitizeAssessmentData` 清洗围度/柔软度/体态标签，键名与 Web 端 Dot Notation 存储结构 100% 一致 |
| 成效对比聚合 | ✅ 已完成 | `POST /api/v1/patients/{patientId}/assessments/compare`，入参 `assessment_ids`（2–5 条且均属于该客户），返回按评估日期升序的列头与 5 组行数据（基础体测/详细围度/柔软度评估/体态评估-侧面/体态评估-背面），含首尾差值、差值文本（如 `-5.00 cm` / `有变化` / `无变化`）与趋势标记（improved / worsened / changed / unchanged），复用 Web 端同一对比计算引擎 |
| 评估字典补全 | ✅ 已完成 | `GET /api/v1/dictionaries/init` 的评估字典统一由 `AssessmentService::dictionary()` 派生，完整覆盖围度字段（键名/中文名/单位）、柔软度部位与选项、侧面 7 项与背面 7 项体态部位及各部位完整多选标签选项，避免移动端硬编码，且与 Web 表单定义零漂移 |
| 权限控制 | ✅ 已完成 | 评估路由校验 `pad:assessments`；公用设备不开放已完成评估的硬删除接口 |

### 9.6 影像记录 CRUD、照片视频上传与前后分屏对比 API

**功能描述：** 面向 Android Pad「影像对比」一级菜单，复用 `ImagingService` 提供影像记录浏览、详情、分视角照片与步姿视频上传、更新保留及康复前后 6 视角对齐。

| 功能点 | 状态 | 说明 |
| ------ | ---- | ---- |
| 全局影像列表 | ✅ 已完成 | `GET /api/v1/imaging`，按康复日期与 id 倒序分页，支持 `patient_profile_id`、`record_type`（1 前 / 2 后 / 3 中）、`keyword`（客户姓名/编号/记录编号），附带客户简要信息、完整图片 URL、照片数与是否有视频 |
| 客户影像列表 | ✅ 已完成 | `GET /api/v1/patients/{patientId}/imaging`，分页返回记录并附 `counts`（before/after/during/total） |
| 影像详情 | ✅ 已完成 | `GET /api/v1/imaging/{id}`，返回 `photo_paths`（原始相对路径）、`photo_urls`（同 6 键完整 URL）与 `photos`（按 SOP 排序的 key/label/path/url），以及完整视频播放 URL |
| 新建影像记录 | ✅ 已完成 | `POST /api/v1/patients/{patientId}/imaging`，multipart 支持 `photos[front]` 等 6 视角字段与 `video`；允许先建记录、分次补图，不因缺图阻塞；照片压缩为 WebP（宽≤1080、质量 50），视频限 mp4/mov、50MB，存至 `imaging/videos/Y-m-d/` |
| 更新影像记录 | ✅ 已完成 | `PUT /api/v1/imaging/{id}` 或 `POST /api/v1/imaging/{id}`（multipart）；单视角替换、补传/替换视频、修改日期与备注；未传视角与原视频保留，`clear_photos[]`/`clear_video` 可显式清空 |
| 前后分屏对比 | ✅ 已完成 | `GET /api/v1/patients/{patientId}/imaging/compare`，支持 `left_id`、`right_id`（兼容 `before_id`、`after_id`）指定任意两条不同记录，不再强制康复前+康复后；默认最早康复前 vs 最新康复后 → 最早康复前 vs 最新康复中 → 最早 vs 最新；按侧立、侧弯、正立、正弯、背立、坐姿返回 6 组对齐图片、双视频、日期与备注；第 6 视角保留侧坐/背坐文案，存储键统一 `back_sitting` 并兼容历史 `side_sitting`；返回 `available_records` 供选择；少于 2 条时 HTTP 200 + `can_compare=false` 与引导文案，不再报 422 |
| 客户影像数量标记 | ✅ 已完成 | 客户列表通过 `withCount('imagingRecords')` 返回 `imaging_records_count`，支持 `has_imaging=1` 仅看有影像客户并按数量倒序，供移动端「发起对比 → 选择客户」弹窗使用 |
| 权限控制 | ✅ 已完成 | 影像路由校验 `pad:imaging`；公用设备不开放硬删除接口 |

### 9.7 脊柱-内脏神经映射数据接口

**功能描述：** 将 Web 独立沙盘的脊柱节段、神经类型、支配器官、关联症状与徒手干预逻辑抽离为统一 JSON 数据源，Web 沙盘与 Pad 共用，支持移动端在线同步及内置离线兜底。

| 功能点 | 状态 | 说明 |
| ------ | ---- | ---- |
| 标准化映射数据 | ✅ 已完成 | `docs/SPINE_MAPPING_DATA.json` 完整保留 4 个节段（颈椎 C1-C7、胸椎上段 T1-T4、胸椎中下段 T5-T11、腰骶段 T12-L2/S2-S4）、16 个器官标签、16 条症状及全部干预文案；含 title/description/disclaimer，字段与 Web 沙盘一致 |
| 只读查询接口 | ✅ 已完成 | `GET /api/v1/tools/spine-mapping`，仅要求 `auth:sanctum`（不限制具体 Pad ability），直接返回完整结构化 JSON |
| Web 沙盘同源复用 | ✅ 已完成 | `/spine-mapping-standalone` 改为由 `SpineMappingService` 读取同一 JSON 并注入 `spineData`，页面渲染与交互不变，避免 Web/API 数据漂移 |

### 9.8 Pad 应用版本管理与 OTA

**功能描述：** 在 Filament「设置 → Pad版本管理」发布 Android APK，维护版本号、更新说明、强制更新与发布状态，并为 Pad 提供版本检测及下载能力。

| 功能点 | 状态 | 说明 |
| ------ | ---- | ---- |
| 版本数据模型 | ✅ 已完成 | `app_versions` 保存平台、版本名/versionCode、APK 路径/体积/SHA-256、更新说明、强制更新与发布状态；`(platform, version_code)` 唯一；`AppVersion` 在 APK 路径变化时自动计算字节数与 SHA-256，提供 `formatted_size`、`download_url` |
| Filament 版本管理 | ✅ 已完成 | 中文标签「Pad版本管理」，按 versionCode 倒序；表单含版本名、versionCode、APK 上传（public/releases，最大 100MB，仅校验 `.apk` 后缀、不限严苛 MIME）、多行更新说明、强制更新、立即发布；列表展示版本、大小、更新摘要、强制/发布状态、发布时间及「下载 APK」快捷按钮 |
| 大文件上传配置 | ✅ 已完成 | Livewire 临时上传规则放宽为 `required,file,max:102400`（100MB），预览类型加入 `apk`；APK 与 `storage/app/public/releases/` 已加入 `.gitignore`，测试包不进入 Git |
| 版本检测接口 | ✅ 已完成 | `GET /api/v1/app/version/check`，公开无需 Token；按 platform 返回最高生效版本，比较 `version_code` 得出 `has_update`，含大小、SHA-256、更新说明、强制标记、下载 URL 与发布时间；无发布版本时 `latest=null` |
| APK 下载接口 | ✅ 已完成 | `GET /api/v1/app/version/{id}/download`，公开流式下载；显式 `application/vnd.android.package-archive`、精确 `Content-Length` 与 `rhis-pad-v{version_name}.apk` 文件名；版本或文件缺失返回 404 |

---

## 已移除功能

| 模块 | 功能 | 移除时间 | 原因 |
| ---- | ---- | -------- | ---- |
| 数据字典 | 收费项目管理 | 2026-04-17 | 功能已整合至康复套餐表 |

---

## Bug修复记录

### 2026-04-26
1. **修复划扣记录服务员工不显示问题**
   - 问题：在划扣记录表格中，服务员工列显示为空
   - 解决：使用`formatStateUsing`方法正确获取并显示关联的员工姓名

2. **修复员工提成报表页面报错**
   - 问题：访问员工提成报表时出现错误"Typed static property Filament\Pages\BasePage::$view must not be accessed before initialization"
   - 解决：
     - 在`EmployeeCommissionReport`类中添加`protected static string $view = 'filament.pages.employee-commission-report';`属性
     - 创建对应的视图文件`/resources/views/filament/pages/employee-commission-report.blade.php`

3. **修复划扣记录员工关联保存问题（最终、正确的 Filament v3 方案）**
   - **根本原因：** 在 Filament v3 中，RelationManager 不会触发页面级生命周期钩子（`mutateFormDataBeforeCreate`, `afterCreate` 等），导致员工数据丢失
   - **中间表：** `consumption_record_user`
   - **解决方案：**
     - 删除所有失效的页面级钩子方法
     - 保留核心计算逻辑 `syncEmployees` 方法
     - 在 Table Action 级别使用钩子：
       - **第 151-156 行：** `CreateAction` 使用 `->after()` 钩子，通过 `$form->getRawState()` 获取员工ID
       - **第 159-168 行：** `EditAction` 使用 `->mutateRecordDataUsing()` 回填数据，和 `->after()` 钩子同步关联
     - 保持 `employee_ids` 的 `->dehydrated(false)` 配置

4. **修复员工提成报表计算问题**
   - 问题：提成计算不正确
   - 解决：优化提成计算逻辑，使用更可靠的方式获取pivot数据

*最后更新：2026-06-08*
