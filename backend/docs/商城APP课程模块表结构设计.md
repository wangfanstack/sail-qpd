# 商城APP课程模块 · 表结构设计文档

> 依据：《商城APP课程模块产品需求文档 PRD V1.3》《商城APP课程模块开发规划.md》《商城APP课程模块技术设计.md》《商城APP课程模块用户端接口文档.md》
> 项目：mall_2601（PHP webman + ThinkORM）
> 文档状态：待审核
> 生成日期：2026-09-15

---

# 一、设计总则

## 1.1 设计约束

| 约束项 | 约定 |
|--------|------|
| 存储引擎 | InnoDB |
| 字符集 | utf8mb4 |
| 主键 | `int(11) unsigned AUTO_INCREMENT`（`course_learn_log` 用 `bigint(20)`） |
| 时间戳 | 毫秒时间戳，`bigint(13)`，默认 `0`，由模型 `insertAuto` 自动填充 |
| 软删除 | `del_time bigint(13) DEFAULT NULL`，非 NULL 即已删除 |
| ThinkORM 命名 | 字段名全小写下划线；模型继承 `BaseModel`；`create_time`/`update_time` 自动管理 |
| 幂等唯一键 | 权益 `uk_uid_course`、积分 `uk_uid_course`、订单 `uk_order_sn`、兑换 `uk_code`、关联 `uk_package_course`、收藏/浏览 `uk_uid_course`、视频级进度 `uk_uid_course_video` |
| 金额类型 | `decimal(10,2)` |
| 枚举存储 | 字符串（`varchar`）存小写枚举值，与接口透出值一致、免转换 |

## 1.2 表清单总览

| 序号 | 表名 | 类型 | 说明 |
|------|------|------|------|
| 1 | `course` | ALTER（存量） | 课程主表，新增 type/category_id/price/points/trial_mode 等字段 |
| 2 | `course_category` | 新建 | 课程分类 |
| 3 | `course_chapter` | 新建 | 章节 |
| 4 | `course_video` | 新建 | 视频（VOD/OSS 双源） |
| 5 | `user_course_progress` | ALTER（存量） | 学习进度；`watched_duration`/`finished_videos` 两列为**设计稿未落地**（线上无此二列，见 §3.5.2） |
| 6 | `user_course_benefit` | 新建 | 用户课程权益（购买/兑换/分销/免费四源统一） |
| 7 | `course_order` | 新建 | 课程订单（独立于 mall_order） |
| 8 | `course_package` | 新建 | 课程包 |
| 9 | `course_package_course` | 新建 | 课程包-课程关联 |
| 10 | `course_package_redeem_record` | 新建 | 课程包兑换记录 |
| 11 | `course_learn_log` | 新建 | 学习时长明细日志（增量真实时长） |
| 12 | `course_points_log` | 新建 | 学习积分明细 |
| 13 | `course_comment` | 新建 | 课程评论（先审后发） |
| 14 | `course_comment_image` | 新建 | 评论图片 |
| 15 | `course_sensitive_word` | 新建 | 敏感词库 |
| 16 | `user_video_progress` | 新建 | 视频级学习进度（已学时长/断点/完课） |
| 17 | `user_course_favorite` | 新建 | 用户课程收藏关系表（uid+course_id 唯一，软删除） |
| 18 | `user_course_browse` | 新建 | 用户课程浏览记录（uid+course_id 唯一，软删除） |
| — | `mall_order_virtual_code` | 复用（现有） | 权益码，课程包兑换通过 action 扩展接入 |
| — | 商城轮播图配置 | 复用（现有） | 课程 Banner（用户端接口文档 §2.5）复用，以 `dis_site=course_home` 过滤，不新建课程专属表 |

> 课程 Banner（§2.5）不新建表；若后续需课程模块独立管理，可再新增 `course_banner` 表。

---

# 二、字段枚举值定义（全局）

## 2.1 课程类型 `course.type`

| 值 | 说明 | 可单独购买 | 可见范围 |
|----|------|-----------|----------|
| `free` | 免费课 | — | 所有用户 |
| `paid` | 普通付费课 | 是 | 所有用户 |
| `open_class` | 开班课（分销员培训） | 否 | 仅分销员 |
| `member_only` | 会员专属（预留） | — | 本期不展示 |

## 2.2 订单状态 `course_order.status`

| 值 | 说明 |
|----|------|
| `0` | 待支付 |
| `1` | 已支付 |
| `2` | 已取消（用户主动） |
| `3` | 已关闭（超时自动） |

## 2.3 学习状态 `user_course_progress.status`

| 值 | 说明 |
|----|------|
| `0` | 未开始 |
| `1` | 学习中 |
| `2` | 已完成 |

## 2.4 试看模式 `course.trial_mode`

> 试看**统一按视频配置**：每个视频通过 `course_video.trial_seconds` 独立设置试看时长（N 秒）。课程级 `trial_mode` 仅作为"未单独配置视频"的兜底默认；`chapter`（按章节试看）模式**自本期起废弃，不再支持**。

| 值 | 说明 |
|----|------|
| `空` | 课程级不开放试看（各视频默认不可试看，除非视频单独设置 `trial_seconds > 0`） |
| `second` | 课程级默认"按时长试看"：未单独配置 `trial_seconds` 的视频，可试看前 `trial_value` 秒（作为视频级兜底） |
| `chapter` | （**已废弃**）历史"前 N 章试看"，不再使用；既有数据按"各视频 `trial_seconds=0` 且课程不试看"处理 |

## 2.5 权益来源 `user_course_benefit.source`

| 值 | 说明 |
|----|------|
| `1` | 单独购买（buy） |
| `2` | 兑换（redeem） |
| `3` | 分销开通（distributor） |
| `4` | 免费课自动（free） |

## 2.6 权益状态 `user_course_benefit.status`

| 值 | 说明 |
|----|------|
| `0` | 失效（开班课回收） |
| `1` | 有效 |

## 2.7 视频源类型 `course_video.source_type`

| 值 | 说明 |
|----|------|
| `1` | OSS 直存（存量兼容） |
| `2` | 阿里云 VOD |

## 2.8 转码状态 `course_video.transcode_status`

| 值 | 说明 |
|----|------|
| `0` | 上传中 |
| `1` | 转码中 |
| `2` | 成功 |
| `3` | 失败 |

## 2.9 审核状态 `course_video.audit_status`

| 值 | 说明 |
|----|------|
| `0` | 无需审核 |
| `1` | 审核中 |
| `2` | 通过 |
| `3` | 未通过（自动下架课程） |

## 2.10 评论审核状态 `course_comment.status`

| 值 | 说明 |
|----|------|
| `0` | 审核中 |
| `1` | 审核通过（已展示） |
| `2` | 审核未通过 |

## 2.11 课程包状态 `course_package.status`

| 值 | 说明 |
|----|------|
| `0` | 下线 |
| `1` | 上架 |

---

# 三、表结构详细设计

---

## 3.1 `course` 课程主表（ALTER 增量）

### 3.1.1 存量表现状

现有 `course` 表（`sql/feature_2601.sql` 第 181-197 行）字段：
`id`、`title`、`cover_image`、`video`、`intro`、`duration`、`sort`、`status`、`create_time`、`update_time`、`del_time`

### 3.1.2 ALTER 新增字段清单

| 字段名 | 类型 | 默认值 | 可空 | 注释 | 索引 |
|--------|------|--------|------|------|------|
| `category_id` | int(11) unsigned | 0 | 否 | 分类ID（0=未分类） | `idx_category` |
| `type` | varchar(20) | 'paid' | 否 | 课程类型（free/paid/open_class/member_only） | `idx_type` |
| `price` | decimal(10,2) | 0.00 | 否 | 售价（元，type=paid 时有效） | — |
| `points` | int(11) unsigned | 0 | 否 | 完课奖励积分（默认0=不发） | — |
| `trial_mode` | varchar(10) | '' | 否 | 试看模式（空=不试看/second=课程级默认按时长试看；`chapter` 已废弃，统一按视频 `trial_seconds` 配置） | — |
| `trial_value` | int(11) unsigned | 0 | 否 | 课程级默认试看秒数（仅 `trial_mode=second` 时，作为视频未单独设置 `trial_seconds` 的兜底；单位秒） | — |
| `is_member` | tinyint(1) | 0 | 否 | 会员专属（预留，本期恒0） | — |
| `view_count` | int(11) unsigned | 0 | 否 | 学习人数（去重学习用户数；用户首次开始学习课程时 +1，同一用户同一课程仅 +1），课程排行榜排序依据 | `idx_view_count` |
| `comment_count` | int(11) unsigned | 0 | 否 | 评论数（审核通过的评论总数，由后台评论模块维护，评论新增/删除/审核驳回时实时更新） | `idx_comment_count` |
| `favorite_count` | int(11) unsigned | 0 | 否 | 收藏数（由收藏/取消/清空接口实时维护，下限 0，幂等） | `idx_favorite_count` |
| `related_goods_ids` | varchar(512) | '' | 否 | 关联商品ID（JSON数组） | — |
| `publish_time` | bigint(13) | 0 | 否 | 发布时间（毫秒，排序用） | — |

### 3.1.3 完整 DDL（ALTER 语句）

```sql
-- ① course 表 ALTER（存量表，仅增列不破坏）
ALTER TABLE `course`
  ADD COLUMN `category_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '分类ID(course_category.id, 0=未分类)' AFTER `title`,
  ADD COLUMN `type` varchar(20) NOT NULL DEFAULT 'paid' COMMENT '课程类型(free免费/paid付费/open_class开班课/member_only预留)' AFTER `category_id`,
  ADD COLUMN `price` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '售价(元, type=paid 时有效)' AFTER `type`,
  ADD COLUMN `points` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '完课奖励积分(默认0=不发)' AFTER `price`,
  ADD COLUMN `trial_mode` varchar(10) NOT NULL DEFAULT '' COMMENT '试看模式(空=不试看/second=课程级默认按时长试看;chapter已废弃,统一按视频trial_seconds配置)' AFTER `points`,
  ADD COLUMN `trial_value` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程级默认试看秒数(仅trial_mode=second时作为视频未单独设置trial_seconds的兜底)' AFTER `trial_mode`,
  ADD COLUMN `is_member` tinyint(1) NOT NULL DEFAULT 0 COMMENT '会员专属(预留,本期恒0)' AFTER `trial_value`,
  ADD COLUMN `view_count` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '学习人数(支付/兑换/开班开通/免费首播去重后+1)' AFTER `is_member`,
  ADD COLUMN `comment_count` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '评论数(审核通过的评论总数,由后台评论模块维护,评论新增/删除/审核驳回时实时更新)' AFTER `view_count`,
  ADD COLUMN `favorite_count` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '收藏数(由收藏/取消/清空接口实时维护,下限0,幂等)' AFTER `comment_count`,
  ADD COLUMN `related_goods_ids` varchar(512) NOT NULL DEFAULT '' COMMENT '关联商品ID(JSON数组,预留)' AFTER `favorite_count`,
  ADD COLUMN `publish_time` bigint(13) NOT NULL DEFAULT 0 COMMENT '发布时间(毫秒,排序latest用)' AFTER `del_time`,
  ADD KEY `idx_category` (`category_id`),
  ADD KEY `idx_type` (`type`),
  ADD KEY `idx_view_count` (`view_count`),
  ADD KEY `idx_comment_count` (`comment_count`),
  ADD KEY `idx_favorite_count` (`favorite_count`);
```

### 3.1.4 与接口文档参数对应关系

| 接口 | 读写字段 | 说明 |
|------|----------|------|
| `GET /api/course/list` | 读：`id`、`title`、`type`、`type_name`、`category_id`、`category_name`、`chapter_count`、`cover_image`、`price`、`is_free`、`view_count`、`comment_count`、`favorite_count`、`duration`、`learning_status`、`progress` | `is_free` = `type='free'`；`category_name` 经 `category_id` 关联 `course_category.name`（未分类空串）；`chapter_count` = `course_chapter` 未删除计数；`learning_status`/`progress` 来自 `user_course_progress`；排序字段：`publish_time`(latest)、`view_count`(click)、`comment_count`(comment)、`favorite_count`(favorite) |
| `GET /api/course/detail` | 读：`id`、`title`、`type`、`type_name`、`category_name`、`chapter_count`、`cover_image`、`intro`、`price`、`view_count`、`comment_count`、`favorite_count`、`duration`、`points`、`related_goods`、`chapters`、`permission`、`learning_status`、`progress`、`comments`、`rank` | `comments.count` = `comment_count`；`good_rate` 由 `course_comment` 聚合查询（score≥4占比）；`category_name`/`chapter_count` 派生规则同列表 |
| `POST /api/course/order/create` | 读：`id`、`title`、`type`、`price`、`status` | 校验课程在售（`type='paid'` 且 `status=1` 且 `del_time IS NULL`） |
| `POST /api/course/order/pay` | 读：`id`、`title` | `goods_name` 快照 |
| `POST /api/course/progress/report` | 读：`id`、`points` | 完课时读 `points` 用于积分发放 |
| `GET /api/course/learn/overview` | 读：`id`、`title`、`cover_image` | 最近在学/已完成/我的课程 |
| `GET /api/course/class/list` | 读：`id`、`title`、`type`、`cover_image`、`price`、`view_count`、`duration` | 仅 `type='open_class'` 且 `status=1` |
| `GET /api/course/comment/list` | 读：`id`、`title` | 评论关联课程 |
| `POST /api/course/comment/add` | 读：`id`、`title` | 校验课程存在 |
| 后台课程管理 | 读写：全部字段 | 创建/编辑/上下架 |

---

## 3.2 `course_category` 课程分类表

### 3.2.1 字段清单

| 字段名 | 类型 | 默认值 | 可空 | 注释 | 索引 |
|--------|------|--------|------|------|------|
| `id` | int(11) unsigned | AUTO_INCREMENT | 否 | 主键 | PRIMARY |
| `name` | varchar(50) | '' | 否 | 分类名称 | — |
| `icon` | varchar(512) | '' | 否 | 图标（OSS 相对路径） | — |
| `sort` | int(11) | 0 | 否 | 排序（值越大越靠前） | `idx_sort` |
| `is_show` | tinyint(1) | 1 | 否 | 前台展示（0隐藏/1展示） | — |
| `status` | tinyint(1) | 1 | 否 | 状态（0禁用/1启用） | — |
| `create_time` | bigint(13) | 0 | 否 | 创建时间（毫秒） | — |
| `update_time` | bigint(13) | 0 | 否 | 更新时间（毫秒） | — |
| `del_time` | bigint(13) | NULL | 是 | 删除时间（毫秒） | — |

### 3.2.2 DDL

```sql
DROP TABLE IF EXISTS `course_category`;
CREATE TABLE `course_category` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL DEFAULT '' COMMENT '分类名称',
  `icon` varchar(512) NOT NULL DEFAULT '' COMMENT '图标(OSS相对路径)',
  `sort` int(11) NOT NULL DEFAULT 0 COMMENT '排序(值越大越靠前)',
  `is_show` tinyint(1) NOT NULL DEFAULT 1 COMMENT '前台展示(0隐藏/1展示)',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '状态(0禁用/1启用)',
  `create_time` bigint(13) NOT NULL DEFAULT 0,
  `update_time` bigint(13) NOT NULL DEFAULT 0,
  `del_time` bigint(13) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_sort` (`sort`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='课程分类表';
```

### 3.2.3 与接口文档参数对应关系

| 接口 | 读写字段 | 说明 |
|------|----------|------|
| `GET /api/course/category/list` | 读：`id`、`name`、`icon`、`is_show` | 公开接口，仅返回 `status=1` 且 `del_time IS NULL` 且 `is_show=1` 的记录 |
| `GET /api/course/list` | 读：`category_id` | 筛选条件 |
| 后台分类管理 | 读写：全部字段 | CRUD/排序/展示开关；删除校验"分类下无课程" |

---

## 3.3 `course_chapter` 章节表

### 3.3.1 字段清单

| 字段名 | 类型 | 默认值 | 可空 | 注释 | 索引 |
|--------|------|--------|------|------|------|
| `id` | int(11) unsigned | AUTO_INCREMENT | 否 | 主键 | PRIMARY |
| `course_id` | int(11) unsigned | 0 | 否 | 课程ID | `idx_course` |
| `title` | varchar(200) | '' | 否 | 章节标题 | — |
| `sort` | int(11) | 0 | 否 | 排序（值越大越靠前） | `idx_sort` |
| `is_trial` | tinyint(1) | 0 | 否 | （**已废弃**）历史"试看章节标记"，自本期起试看统一按视频 `course_video.trial_seconds` 配置，本字段不再用于试看判定，保留以兼容存量数据 | — |
| `create_time` | bigint(13) | 0 | 否 | 创建时间（毫秒） | — |
| `update_time` | bigint(13) | 0 | 否 | 更新时间（毫秒） | — |
| `del_time` | bigint(13) | NULL | 是 | 删除时间（毫秒） | — |

### 3.3.2 DDL

```sql
DROP TABLE IF EXISTS `course_chapter`;
CREATE TABLE `course_chapter` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `course_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程ID',
  `title` varchar(200) NOT NULL DEFAULT '' COMMENT '章节标题',
  `sort` int(11) NOT NULL DEFAULT 0 COMMENT '排序(值越大越靠前)',
  `is_trial` tinyint(1) NOT NULL DEFAULT 0 COMMENT '试看章节标记(已废弃,试看统一按视频trial_seconds配置,保留兼容存量)',
  `create_time` bigint(13) NOT NULL DEFAULT 0,
  `update_time` bigint(13) NOT NULL DEFAULT 0,
  `del_time` bigint(13) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_course` (`course_id`),
  KEY `idx_sort` (`sort`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='课程章节表';
```

### 3.3.3 与接口文档参数对应关系

| 接口 | 读写字段 | 说明 |
|------|----------|------|
| `GET /api/course/detail` | 读：`chapters[].id`、`chapters[].title`、`chapters[].videos` | 章节树聚合；`chapters[].is_trial` 为**废弃字段**（恒 0），试看以 `chapters[].videos[].trial_seconds` / `is_trial` 为准 |
| 后台章节管理 | 读写：全部字段 | 章节排序、试看标记同步 |

---

## 3.4 `course_video` 视频表

### 3.4.1 字段清单

| 字段名 | 类型 | 默认值 | 可空 | 注释 | 索引 |
|--------|------|--------|------|------|------|
| `id` | int(11) unsigned | AUTO_INCREMENT | 否 | 主键 | PRIMARY |
| `course_id` | int(11) unsigned | 0 | 否 | 课程ID（冗余，免联查） | `idx_course` |
| `chapter_id` | int(11) unsigned | 0 | 否 | 章节ID | `idx_chapter` |
| `title` | varchar(200) | '' | 否 | 视频标题 | — |
| `source_type` | tinyint(1) | 1 | 否 | 视频源（1=OSS直存/2=VOD） | — |
| `oss_path` | varchar(512) | '' | 否 | OSS相对路径（`source_type=1` 时使用） | — |
| `vod_video_id` | varchar(128) | '' | 否 | VOD视频ID（`source_type=2` 时使用） | `idx_vod_video_id` |
| `duration` | int(11) unsigned | 0 | 否 | 时长（秒，VOD转码完成后回填） | — |
| `cover_image` | varchar(512) | '' | 否 | 视频封面（OSS相对路径） | — |
| `transcode_status` | tinyint(1) | 0 | 否 | 转码状态（0上传中/1转码中/2成功/3失败；`source_type=1` 恒2） | — |
| `audit_status` | tinyint(1) | 2 | 否 | 审核状态（0无需审核/1审核中/2通过/3未通过；未通过自动下架课程） | — |
| `definition_list` | text | NULL | 是 | 清晰度列表（JSON `[{"name":"1080p","url":"..."}]`，VOD多码率回填） | — |
| `trial_seconds` | int(11) unsigned | 0 | 否 | 单视频试看时长（秒）。`0`=继承课程级配置（课程 `trial_mode=''` 则不可试看；`='second'` 则用课程 `trial_value`）；`>0`=该视频独立开启试看并覆盖课程级，可试看前 `trial_seconds` 秒 | — |
| `is_trial` | tinyint(1) | 0 | 否 | 试看标记（派生：有效试看秒数 `>0` 时为 1，即 `trial_seconds>0` 或课程级 `second` 兜底生效）；供详情/播放接口快速判定 | — |
| `sort` | int(11) | 0 | 否 | 章节内排序 | — |
| `status` | tinyint(1) | 1 | 否 | 状态（0禁用/1启用） | — |
| `create_time` | bigint(13) | 0 | 否 | 创建时间（毫秒） | — |
| `update_time` | bigint(13) | 0 | 否 | 更新时间（毫秒） | — |
| `del_time` | bigint(13) | NULL | 是 | 删除时间（毫秒） | — |

### 3.4.2 DDL

```sql
DROP TABLE IF EXISTS `course_video`;
CREATE TABLE `course_video` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `course_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程ID(冗余,免联查)',
  `chapter_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '章节ID',
  `title` varchar(200) NOT NULL DEFAULT '' COMMENT '视频标题',
  `source_type` tinyint(1) NOT NULL DEFAULT 1 COMMENT '视频源(1=OSS直存/2=VOD)',
  `oss_path` varchar(512) NOT NULL DEFAULT '' COMMENT 'OSS相对路径(source_type=1时使用)',
  `vod_video_id` varchar(128) NOT NULL DEFAULT '' COMMENT 'VOD视频ID(source_type=2时使用)',
  `duration` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '时长(秒,VOD转码完成后回填)',
  `cover_image` varchar(512) NOT NULL DEFAULT '' COMMENT '视频封面(OSS相对路径)',
  `transcode_status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '转码状态(0上传中/1转码中/2成功/3失败; source_type=1恒2)',
  `audit_status` tinyint(1) NOT NULL DEFAULT 2 COMMENT '审核状态(0无需审核/1审核中/2通过/3未通过;未通过自动下架课程)',
  `definition_list` text COMMENT '清晰度列表(JSON:[{name,url}]，VOD多码率回填)',
  `trial_seconds` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '单视频试看时长(秒,0=继承课程级配置/>0=该视频独立试看前N秒)',
  `is_trial` tinyint(1) NOT NULL DEFAULT 0 COMMENT '试看标记(派生:有效试看秒数>0时为1)',
  `sort` int(11) NOT NULL DEFAULT 0 COMMENT '章节内排序',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '状态(0禁用/1启用)',
  `create_time` bigint(13) NOT NULL DEFAULT 0,
  `update_time` bigint(13) NOT NULL DEFAULT 0,
  `del_time` bigint(13) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_course` (`course_id`),
  KEY `idx_chapter` (`chapter_id`),
  KEY `idx_vod_video_id` (`vod_video_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='课程视频表';
```

### 3.4.3 与接口文档参数对应关系

| 接口 | 读写字段 | 说明 |
|------|----------|------|
| `GET /api/course/play/info` | 读：`id`、`course_id`、`chapter_id`、`title`、`duration`、`trial_seconds`、`is_trial`、`vod_video_id`、`oss_path`、`source_type`、`definition_list`、`transcode_status`、`audit_status` | 播放鉴权后返回 `play_url`（VOD 走 `getPlayInfo`，OSS 拼 URL）；试看判定以 `trial_seconds`（>0）或课程级 `second` 兜底为准，返回 `trial_limit`/`trial_end`；`resume_position` 取自 `user_video_progress.position`；`next_video` |
| `POST /api/course/progress/report` | 读：`id`、`duration`、`course_id` | 校验视频存在、完课判定（≥95% 或 片尾剩余 ≤min(5s, 时长×5%)）；同时写 `user_video_progress`（position/watched_duration/status/finish_time）与 `user_course_progress` |
| `GET /api/course/detail` | 读：`chapters[].videos[]` 全部字段 + `user_video_progress` | 章节树聚合，含 `is_trial`、`trial_seconds`、`learned`、`progress`、`learned_duration`（视频已学时长，取自 `user_video_progress.watched_duration`）；课程级返回 `current_video`（正在学习的视频标识与播放位置，取自 `user_video_progress`） |
| 后台视频管理 | 读写：全部字段 | VOD 上传凭证签发、转码状态轮询、失败重传 |

---

## 3.5 `user_course_progress` 学习进度表（ALTER 增量）

### 3.5.1 存量表现状

现有字段：`id`、`uid`、`course_id`、`learned_duration`、`status`、`finish_time`、`create_time`、`update_time`、`del_time`
唯一键：`uk_uid_course` (`uid`,`course_id`)

### 3.5.2 ALTER 新增字段清单（设计稿，未落地）

> 与线上实际结构不一致（2026-09 核对）：**下列两列均未落库**。线上 `user_course_progress` 实际列为
> `id/uid/course_id/learned_duration/status/finish_time/create_time/update_time/del_time`。
> 视频级进度改由 `user_video_progress` 承载（见 §3.16）；课程级"已完成视频数"改为**响应字段** `learned_lessons`，
> 读取时按 `user_video_progress` 中 `status=2` 的行数实时统计，不再单独建列。

| 字段名 | 类型 | 默认值 | 可空 | 注释 | 索引 | 落地状态 |
|--------|------|--------|------|------|------|----------|
| `watched_duration` | int(11) unsigned | 0 | 否 | 累计真实观看秒数（增量累加，拖动/挂机不计） | — | 未落地（数据在 `user_video_progress.watched_duration`） |
| `finished_videos` | int(11) unsigned | 0 | 否 | 已完成视频数（视频级完课计数） | — | 未落地（改响应字段 `learned_lessons` 实时统计） |

### 3.5.3 DDL（历史设计稿，**未执行**，勿照此迁移）

```sql
-- 历史设计稿：未执行。课程级不新增这两列，视频级进度见 §3.16 user_video_progress。
-- ALTER TABLE `user_course_progress`
--   ADD COLUMN `watched_duration` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '累计真实观看秒数(增量累加,拖动/挂机不计)' AFTER `learned_duration`,
--   ADD COLUMN `finished_videos` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '已完成视频数(视频级完课计数)' AFTER `watched_duration`;
```

### 3.5.4 字段语义说明

| 字段 | 语义 | 数据来源 | 用途 |
|------|------|----------|------|
| `learned_duration` | 课程级累计已学时长（秒）；旧接口 `syncProgress` 仍写入位置值（兼容保留） | `progress/report` 按该用户该课程全部视频 `watched_duration` 求和写入；`syncProgress` 取 max 防回退 | 课程进度条、学习统计、旧接口兼容 |
| ~~`watched_duration`~~ | 累计真实观看秒数（**课程级未落地**） | 现由视频级 `user_video_progress.watched_duration` 承载 | 排行榜汇总兜底、学习统计 |
| ~~`finished_videos`~~ | 已完成视频数（**课程级未落地**） | 改由响应字段 `learned_lessons` 按视频级完课判定实时统计 | 课程进度计算（视频完成数 / 视频总数） |
| `status` | 学习状态 | 完课判定（`finish` / 观看量 ≥95% / 片尾剩余 ≤min(5s, 时长×5%)） | 学习中/已完成 |
| `finish_time` | 完成时间（毫秒） | 首次完课时写入 | 已完成列表排序 |

### 3.5.5 与接口文档参数对应关系

| 接口 | 读写字段 | 说明 |
|------|----------|------|
| `GET /api/course/list` | 读：`learning_status`、`progress` | 来自 `user_course_progress` |
| `GET /api/course/detail` | 读：`learning_status`、`progress` | 来自 `user_course_progress` |
| `POST /api/course/progress/report` | 写：课程级 `learned_duration`（= 该课程全部视频 `watched_duration` 求和）、`status`、`finish_time`；视频级见 §3.16 | 完课判定（`finish` / 观看量 ≥95% / 片尾剩余 ≤min(5s, 时长×5%)） |
| `GET /api/course/learn/overview` | 读：`watched_duration`、`status`、`finish_time` | 统计、最近在学、已完成 |
| `POST /api/course/syncProgress`（旧接口） | 读写：`learned_duration`、`status`、`finish_time` | 原样保留，决策②口径不变 |

---

## 3.6 `user_course_benefit` 用户课程权益表

### 3.6.1 字段清单

| 字段名 | 类型 | 默认值 | 可空 | 注释 | 索引 |
|--------|------|--------|------|------|------|
| `id` | int(11) unsigned | AUTO_INCREMENT | 否 | 主键 | PRIMARY |
| `uid` | int(11) unsigned | 0 | 否 | 用户ID | `uk_uid_course`（唯一）、`idx_uid` |
| `course_id` | int(11) unsigned | 0 | 否 | 课程ID | `uk_uid_course`（唯一）、`idx_course` |
| `source` | tinyint(1) | 1 | 否 | 来源（1=单独购买/2=兑换/3=分销开通/4=免费课自动） | — |
| `source_sn` | varchar(64) | '' | 否 | 来源单号（课程订单号/兑换码/礼包订单号） | — |
| `package_id` | int(11) unsigned | 0 | 否 | 来源课程包ID（0=非包） | — |
| `status` | tinyint(1) | 1 | 否 | 权益状态（1有效/0失效，开班课回收用） | — |
| `grant_time` | bigint(13) | 0 | 否 | 权益生效时间（毫秒） | — |
| `create_time` | bigint(13) | 0 | 否 | 创建时间（毫秒） | — |
| `update_time` | bigint(13) | 0 | 否 | 更新时间（毫秒） | — |
| `del_time` | bigint(13) | NULL | 是 | 删除时间（毫秒） | — |

### 3.6.2 幂等设计

**唯一键 `uk_uid_course` (`uid`,`course_id`)**：同一用户对同一课程只保留一行。重复授权（支付回调重放/兑换并发/重复成为分销员/免费课重复播放）命中唯一键即跳过。

**来源覆盖规则**：若未来出现"更高优先级来源覆盖"场景（如分销开通后单独购买），以 `update source` 覆盖而非插行。

### 3.6.3 DDL

```sql
DROP TABLE IF EXISTS `user_course_benefit`;
CREATE TABLE `user_course_benefit` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '用户ID',
  `course_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程ID',
  `source` tinyint(1) NOT NULL DEFAULT 1 COMMENT '来源(1=单独购买/2=兑换/3=分销开通/4=免费课自动)',
  `source_sn` varchar(64) NOT NULL DEFAULT '' COMMENT '来源单号(课程订单号/兑换码/礼包订单号)',
  `package_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '来源课程包ID(0=非包)',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '权益状态(1有效/0失效,开班课回收用)',
  `grant_time` bigint(13) NOT NULL DEFAULT 0 COMMENT '权益生效时间(毫秒)',
  `create_time` bigint(13) NOT NULL DEFAULT 0,
  `update_time` bigint(13) NOT NULL DEFAULT 0,
  `del_time` bigint(13) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_uid_course` (`uid`,`course_id`),
  KEY `idx_uid` (`uid`),
  KEY `idx_course` (`course_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户课程权益表';
```

### 3.6.4 与接口文档参数对应关系

| 接口 | 读写字段 | 说明 |
|------|----------|------|
| `GET /api/course/detail` | 读：`permission.access`、`permission.purchased`、`permission.redeemed`、`permission.is_distributor`、`permission.trial_enabled`、`permission.button` | 综合 `user_course_benefit`（`status=1`）+ `is_distributor` + `trial_mode` 判定 |
| `GET /api/course/play/info` | 读：`uid`、`course_id`、`status` | 播放鉴权：查 `uk_uid_course` 是否存在且 `status=1` |
| `POST /api/course/order/create` | 读：`uid`、`course_id`、`status` | 重复购买拦截：存在 `status=1` 的权益 → 40201 |
| `GET /api/course/learn/overview` | 读：`course_id`、`source`、`source_sn`、`package_id`、`grant_time` | `mine` 列表：已购/已兑换/分销开通 |
| `GET /api/course/class/list` | 读：`uid`、`course_id`、`status` | 开班课可见性：`source=3` 且 `status=1` |
| 后台权益管理 | 读写：全部字段 | 按用户查询权益、手动失效/恢复 |
| `CourseBusiness::success` | 写：`uid`、`course_id`、`source=1`、`source_sn=order_sn` | 支付成功后事务内开通 |
| `CoursePackageService::redeemByCode` | 写：`uid`、`course_id`、`source=2`、`source_sn=code`、`package_id` | 兑换批量开通 |
| `CourseBenefitService::grantOpenClassByDistributor` | 写：`uid`、`course_id`、`source=3` | 礼包支付成功后开通开班课 |
| `CourseBenefitService::revokeOpenClass` | 写：`status=0` | 取消分销资格回收开班课 |
| `CourseBenefitService::restoreOpenClass` | 写：`status=1` | 重新成为分销员恢复 |

---

## 3.7 `course_order` 课程订单表

### 3.7.1 字段清单

| 字段名 | 类型 | 默认值 | 可空 | 注释 | 索引 |
|--------|------|--------|------|------|------|
| `id` | int(11) unsigned | AUTO_INCREMENT | 否 | 主键 | PRIMARY |
| `order_sn` | varchar(40) | '' | 否 | 订单编号（C+日期+序列） | `uk_order_sn`（唯一） |
| `uid` | int(11) unsigned | 0 | 否 | 用户ID | `idx_uid` |
| `course_id` | int(11) unsigned | 0 | 否 | 课程ID | `idx_course` |
| `course_title` | varchar(200) | '' | 否 | 课程名称快照 | — |
| `course_cover` | varchar(512) | '' | 否 | 课程封面快照（OSS相对路径） | — |
| `amount` | decimal(10,2) | 0.00 | 否 | 订单金额 | — |
| `payment` | int(11) | 0 | 否 | 支付方式编号（100微信/101支付宝等） | — |
| `pay_time` | bigint(13) | 0 | 否 | 支付时间（毫秒，0=未支付） | — |
| `status` | tinyint(1) | 0 | 否 | 状态（0待支付/1已支付/2已取消/3已关闭） | `idx_status_expire` |
| `expire_at` | bigint(13) | 0 | 否 | 支付截止时间（毫秒，`create_time+30min`） | `idx_status_expire` |
| `create_time` | bigint(13) | 0 | 否 | 创建时间（毫秒） | — |
| `update_time` | bigint(13) | 0 | 否 | 更新时间（毫秒） | — |
| `del_time` | bigint(13) | NULL | 是 | 删除时间（毫秒） | — |

### 3.7.2 幂等设计

**唯一键 `uk_order_sn` (`order_sn`)**：订单号全局唯一，支付回调重放时通过 `status` 判重（已支付直接返回）。

**并发安全**：`CourseBusiness::success` 与 `CourseOrderCloseJob` 都基于 `status=0` 条件更新，天然互斥。

### 3.7.3 DDL

```sql
DROP TABLE IF EXISTS `course_order`;
CREATE TABLE `course_order` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `order_sn` varchar(40) NOT NULL DEFAULT '' COMMENT '订单编号(C+日期+序列)',
  `uid` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '用户ID',
  `course_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程ID',
  `course_title` varchar(200) NOT NULL DEFAULT '' COMMENT '课程名称快照',
  `course_cover` varchar(512) NOT NULL DEFAULT '' COMMENT '课程封面快照(OSS相对路径)',
  `amount` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT '订单金额',
  `payment` int(11) NOT NULL DEFAULT 0 COMMENT '支付方式编号(100微信/101支付宝等)',
  `pay_time` bigint(13) NOT NULL DEFAULT 0 COMMENT '支付时间(毫秒,0=未支付)',
  `status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '状态(0待支付/1已支付/2已取消/3已关闭)',
  `expire_at` bigint(13) NOT NULL DEFAULT 0 COMMENT '支付截止时间(毫秒,create_time+30min)',
  `create_time` bigint(13) NOT NULL DEFAULT 0,
  `update_time` bigint(13) NOT NULL DEFAULT 0,
  `del_time` bigint(13) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_order_sn` (`order_sn`),
  KEY `idx_uid` (`uid`),
  KEY `idx_course` (`course_id`),
  KEY `idx_status_expire` (`status`,`expire_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='课程订单表';
```

### 3.7.4 与接口文档参数对应关系

| 接口 | 读写字段 | 说明 |
|------|----------|------|
| `POST /api/course/order/create` | 写：`order_sn`、`uid`、`course_id`、`course_title`、`course_cover`、`amount`、`status=0`、`expire_at` | 重复购买拦截（查 `user_course_benefit`）；复用待支付订单 |
| `POST /api/course/order/pay` | 读：`order_sn`、`uid`、`amount`、`status`、`course_title` | 透传 PayBusiness |
| `GET /api/course/order/list` | 读：`order_sn`、`uid`、`amount`、`payment`、`pay_time`、`status`、`create_time` + `course`（order=对象 / redeem=数组）；兑换视图关联 `course_package_redeem_record`/`user_course_benefit` | 支持 `kind=order|redeem|all` 合并视图；每条订单结构与 §4.4 详情一致 |
| `GET /api/course/order/detail` | 读：全部字段 + `course` | `kind=redeem` 时 `course` 返回课程包内课程数组（不返回课程包元信息）；不提供退款入口 |
| `POST /api/course/order/cancel` | 写：`status=2` | 仅待支付可取消 |
| `POST /api/course/order/delete` | 写：`del_time` | 仅 `status∈{2,3}`（已取消/已关闭）可删除（软删除），否则 40205 |
| `CourseBusiness::success` | 写：`status=1`、`pay_time`、`payment` | 事务内，幂等 |
| `CourseOrderCloseJob` | 写：`status=3` | 定时任务，`status=0 AND create_time<=now-30min` |

---

## 3.8 `course_package` 课程包表

### 3.8.1 字段清单

| 字段名 | 类型 | 默认值 | 可空 | 注释 | 索引 |
|--------|------|--------|------|------|------|
| `id` | int(11) unsigned | AUTO_INCREMENT | 否 | 主键 | PRIMARY |
| `name` | varchar(200) | '' | 否 | 课程包名称 | — |
| `goods_id` | bigint(20) unsigned | NULL | 是 | 关联商品ID（一对一，外键关联 mall_goods.id；NULL=未关联商品） | `idx_goods` |
| `intro` | varchar(1000) | '' | 否 | 课程包说明 | — |
| `status` | tinyint(1) | 1 | 否 | 状态（0下线/1上架；下线后码不可兑换） | — |
| `create_time` | bigint(13) | 0 | 否 | 创建时间（毫秒） | — |
| `update_time` | bigint(13) | 0 | 否 | 更新时间（毫秒） | — |
| `del_time` | bigint(13) | NULL | 是 | 删除时间（毫秒） | — |

### 3.8.2 DDL

```sql
DROP TABLE IF EXISTS `course_package`;
CREATE TABLE `course_package` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(200) NOT NULL DEFAULT '' COMMENT '课程包名称',
  `goods_id` bigint(20) unsigned DEFAULT NULL COMMENT '关联商品ID(一对一,外键关联mall_goods.id;NULL=未关联商品)',
  `intro` varchar(1000) NOT NULL DEFAULT '' COMMENT '课程包说明',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '状态(0下线/1上架;下线后码不可兑换)',
  `create_time` bigint(13) NOT NULL DEFAULT 0,
  `update_time` bigint(13) NOT NULL DEFAULT 0,
  `del_time` bigint(13) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_goods` (`goods_id`),
  KEY `idx_goods` (`goods_id`),
  CONSTRAINT `fk_course_package_goods` FOREIGN KEY (`goods_id`) REFERENCES `mall_goods` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='课程包表';
```

### 3.8.3 与接口文档参数对应关系

| 接口 | 读写字段 | 说明 |
|------|----------|------|
| `POST /api/course/package/redeem` | 读：`id`、`name`、`goods_id`、`status` | 按 `goods_id` 定位课程包；校验 `status=1`；若 `goods_id` 非空，兑换成功响应中携带关联商品信息 |
| `GET /api/course/package/records` | 读：`id`、`name`、`goods_id` | 兑换记录关联 |
| 后台课程包管理 | 读写：全部字段 | CRUD、关联课程、关联商品（goods_id 选择器）、查看兑换用户数、一键同步 |

---

## 3.9 `course_package_course` 课程包-课程关联表

### 3.9.1 字段清单

| 字段名 | 类型 | 默认值 | 可空 | 注释 | 索引 |
|--------|------|--------|------|------|------|
| `id` | int(11) unsigned | AUTO_INCREMENT | 否 | 主键 | PRIMARY |
| `package_id` | int(11) unsigned | 0 | 否 | 课程包ID | `uk_package_course`（唯一） |
| `course_id` | int(11) unsigned | 0 | 否 | 课程ID | `uk_package_course`（唯一）、`idx_course` |
| `sort` | int(11) | 0 | 否 | 排序 | — |
| `create_time` | bigint(13) | 0 | 否 | 创建时间（毫秒） | — |
| `update_time` | bigint(13) | 0 | 否 | 更新时间（毫秒） | — |

### 3.9.2 幂等设计

**唯一键 `uk_package_course` (`package_id`,`course_id`)**：同一课程包内同一课程只关联一次。

### 3.9.3 DDL

```sql
DROP TABLE IF EXISTS `course_package_course`;
CREATE TABLE `course_package_course` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `package_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程包ID',
  `course_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程ID',
  `sort` int(11) NOT NULL DEFAULT 0 COMMENT '排序',
  `create_time` bigint(13) NOT NULL DEFAULT 0,
  `update_time` bigint(13) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_package_course` (`package_id`,`course_id`),
  KEY `idx_course` (`course_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='课程包-课程关联表';
```

### 3.9.4 与接口文档参数对应关系

| 接口 | 读写字段 | 说明 |
|------|----------|------|
| `POST /api/course/package/redeem` | 读：`package_id`、`course_id` | 冻结快照课程清单（兑换时读当前关联） |
| 后台课程包管理 | 读写：全部字段 | 关联课程多选 |

---

## 3.10 `course_package_redeem_record` 课程包兑换记录表

### 3.10.1 字段清单

| 字段名 | 类型 | 默认值 | 可空 | 注释 | 索引 |
|--------|------|--------|------|------|------|
| `id` | int(11) unsigned | AUTO_INCREMENT | 否 | 主键 | PRIMARY |
| `uid` | int(11) unsigned | 0 | 否 | 兑换用户ID | `idx_uid` |
| `package_id` | int(11) unsigned | 0 | 否 | 课程包ID | `idx_package` |
| `package_name` | varchar(200) | '' | 否 | 课程包名称快照 | — |
| `goods_name` | varchar(255) | '' | 否 | 礼包商品名称快照（取自码） | — |
| `code` | varchar(64) | '' | 否 | 兑换码（唯一，防重放） | `uk_code`（唯一） |
| `course_count` | int(11) unsigned | 0 | 否 | 解锁课程数快照 | — |
| `redeem_time` | bigint(13) | 0 | 否 | 兑换时间（毫秒） | — |
| `create_time` | bigint(13) | 0 | 否 | 创建时间（毫秒） | — |
| `update_time` | bigint(13) | 0 | 否 | 更新时间（毫秒） | — |
| `del_time` | bigint(13) | NULL | 是 | 删除时间（毫秒） | — |

### 3.10.2 幂等设计

**唯一键 `uk_code` (`code`)**：同一兑换码只产生一条兑换记录，防重放。

### 3.10.3 DDL

```sql
DROP TABLE IF EXISTS `course_package_redeem_record`;
CREATE TABLE `course_package_redeem_record` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '兑换用户ID',
  `package_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程包ID',
  `package_name` varchar(200) NOT NULL DEFAULT '' COMMENT '课程包名称快照',
  `goods_name` varchar(255) NOT NULL DEFAULT '' COMMENT '礼包商品名称快照(取自码)',
  `code` varchar(64) NOT NULL DEFAULT '' COMMENT '兑换码(唯一,防重放)',
  `course_count` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '解锁课程数快照',
  `redeem_time` bigint(13) NOT NULL DEFAULT 0 COMMENT '兑换时间(毫秒)',
  `create_time` bigint(13) NOT NULL DEFAULT 0,
  `update_time` bigint(13) NOT NULL DEFAULT 0,
  `del_time` bigint(13) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_code` (`code`),
  KEY `idx_uid` (`uid`),
  KEY `idx_package` (`package_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='课程包兑换记录表';
```

### 3.10.4 与接口文档参数对应关系

| 接口 | 读写字段 | 说明 |
|------|----------|------|
| `POST /api/course/package/redeem` | 写：`uid`、`package_id`、`package_name`、`goods_name`、`code`、`course_count`、`redeem_time` | 与权益开通同事务 |
| `GET /api/course/package/records` | 读：`package_id`、`package_name`、`goods_name`、`redeem_time`、`course_count` | 我的兑换记录 |
| `GET /api/course/order/list`（`kind=redeem|all`） | 读：`package_id`、`package_name`、`goods_name`、`redeem_time`、`course_count` | 与购买订单合并视图 |

---

## 3.11 `course_learn_log` 学习时长明细日志表

### 3.11.1 字段清单

| 字段名 | 类型 | 默认值 | 可空 | 注释 | 索引 |
|--------|------|--------|------|------|------|
| `id` | bigint(20) unsigned | AUTO_INCREMENT | 否 | 主键 | PRIMARY |
| `uid` | int(11) unsigned | 0 | 否 | 用户ID | `idx_uid_course` |
| `course_id` | int(11) unsigned | 0 | 否 | 课程ID | `idx_uid_course` |
| `video_id` | int(11) unsigned | 0 | 否 | 视频ID | — |
| `duration_delta` | int(11) unsigned | 0 | 否 | 本次真实观看秒数（服务端限幅后） | — |
| `event` | varchar(10) | 'heartbeat' | 否 | 事件（heartbeat/seek/pause/exit/finish） | — |
| `report_time` | bigint(13) | 0 | 否 | 上报时间（毫秒） | `idx_report_time` |
| `create_time` | bigint(13) | 0 | 否 | 创建时间（毫秒） | — |

### 3.11.2 设计说明

- **高频写入**：每 5 秒一条心跳，按规划 2.5 结论独立于进度表。
- **防刷**：`duration_delta` 服务端限幅（默认上限 10 秒/次），超限截断并记防刷日志。
- **聚合用途**："他们也在学" = 按 `uid` 去重取最新 `report_time`；学习统计 = `SUM(duration_delta)`。课程排行榜基于 `course.view_count`（学习人数去重），不依赖本表。
- **归档策略**：90 天前明细可归档，汇总表承接（本期预留，不实现）。

### 3.11.3 DDL

```sql
DROP TABLE IF EXISTS `course_learn_log`;
CREATE TABLE `course_learn_log` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '用户ID',
  `course_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程ID',
  `video_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '视频ID',
  `duration_delta` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '本次真实观看秒数(服务端限幅后)',
  `event` varchar(10) NOT NULL DEFAULT 'heartbeat' COMMENT '事件(heartbeat/seek/pause/exit/finish)',
  `report_time` bigint(13) NOT NULL DEFAULT 0 COMMENT '上报时间(毫秒)',
  `create_time` bigint(13) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_uid_course` (`uid`,`course_id`),
  KEY `idx_report_time` (`report_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='课程学习流水表(增量真实时长)';
```

### 3.11.4 与接口文档参数对应关系

| 接口 | 读写字段 | 说明 |
|------|----------|------|
| `POST /api/course/progress/report` | 写：`uid`、`course_id`、`video_id`、`duration_delta`、`event`、`report_time` | 每 5 秒心跳/seek/pause/exit/finish 事件 |
| `GET /api/course/ranking` | 读：`course.view_count`（降序）/id/title/cover_image/type/type_name | 按学习人数降序取前 10，公开接口 |
| `GET /api/course/learn/peers` | 读：`uid`、`course_id`、`report_time` | 按 `uid` 去重取最新，按 `report_time` 倒序取前 5 |
| `GET /api/course/learn/overview` | 读：`uid`、`duration_delta` | 聚合 `SUM(duration_delta)` 得 `total_duration` |

---

## 3.12 `course_points_log` 学习积分明细表

### 3.12.1 字段清单

| 字段名 | 类型 | 默认值 | 可空 | 注释 | 索引 |
|--------|------|--------|------|------|------|
| `id` | int(11) unsigned | AUTO_INCREMENT | 否 | 主键 | PRIMARY |
| `uid` | int(11) unsigned | 0 | 否 | 用户ID | `uk_uid_course`（唯一）、`idx_uid` |
| `course_id` | int(11) unsigned | 0 | 否 | 课程ID | `uk_uid_course`（唯一） |
| `points` | int(11) | 0 | 否 | 发放积分数 | — |
| `create_time` | bigint(13) | 0 | 否 | 发放时间（毫秒） | — |

### 3.12.2 幂等设计

**唯一键 `uk_uid_course` (`uid`,`course_id`)**：同一课程只发放一次积分。重复播放已完成课程不重复发。

### 3.12.3 DDL

```sql
DROP TABLE IF EXISTS `course_points_log`;
CREATE TABLE `course_points_log` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '用户ID',
  `course_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程ID',
  `points` int(11) NOT NULL DEFAULT 0 COMMENT '发放积分数',
  `create_time` bigint(13) NOT NULL DEFAULT 0 COMMENT '发放时间(毫秒)',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_uid_course` (`uid`,`course_id`),
  KEY `idx_uid` (`uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='学习积分明细表';
```

### 3.12.4 与接口文档参数对应关系

| 接口 | 读写字段 | 说明 |
|------|----------|------|
| `POST /api/course/progress/report` | 写：`uid`、`course_id`、`points` | 完课（≥95% 或 片尾剩余 ≤5s）实时发放，条件插入（冲突即已发放） |
| `GET /api/course/points/list` | 读：`id`、`course_id`、`course_title`、`points`、`create_time` | 积分明细列表（关联 `course` 表取 `title`） |
| `GET /api/course/learn/overview` | 读：`uid`、`points` | 聚合 `SUM(points)` 得 `total_points` |

---

## 3.13 `course_comment` 课程评论表

### 3.13.1 字段清单

| 字段名 | 类型 | 默认值 | 可空 | 注释 | 索引 |
|--------|------|--------|------|------|------|
| `id` | int(11) unsigned | AUTO_INCREMENT | 否 | 主键 | PRIMARY |
| `uid` | int(11) unsigned | 0 | 否 | 发表用户ID | `idx_uid` |
| `course_id` | int(11) unsigned | 0 | 否 | 课程ID | `idx_course_status` |
| `score` | tinyint(1) | 5 | 否 | 评分（1~5星整数） | — |
| `content` | varchar(600) | '' | 否 | 评论内容（≤500字，校验在服务层） | — |
| `status` | tinyint(1) | 0 | 否 | 审核状态（0审核中/1审核通过/2审核未通过） | `idx_course_status` |
| `create_time` | bigint(13) | 0 | 否 | 发表时间（毫秒） | — |
| `update_time` | bigint(13) | 0 | 否 | 更新时间（毫秒） | — |
| `del_time` | bigint(13) | NULL | 是 | 软删除（用户删/后台删） | — |

### 3.13.2 业务规则

- **先审后发**：`status=0` 审核中，仅 `status=1` 对外可见（含发表者本人）。
- **敏感词拦截**：命中敏感词直接返回 40505，不产生评论记录。
- **好评率计算**：`score>=4` 的评论占比（整数百分比 0~100，无评论时为 0）。
- **删除后联动**：删除/审核驳回后，详情页 `comments.count/good_rate` 实时更新（聚合查询 + 60s 缓存）。

### 3.13.3 DDL

```sql
DROP TABLE IF EXISTS `course_comment`;
CREATE TABLE `course_comment` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '发表用户ID',
  `course_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程ID',
  `score` tinyint(1) NOT NULL DEFAULT 5 COMMENT '评分(1~5星整数)',
  `content` varchar(600) NOT NULL DEFAULT '' COMMENT '评论内容(≤500字,校验在服务层)',
  `status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '审核状态(0审核中/1审核通过/2审核未通过)',
  `create_time` bigint(13) NOT NULL DEFAULT 0 COMMENT '发表时间(毫秒)',
  `update_time` bigint(13) NOT NULL DEFAULT 0,
  `del_time` bigint(13) DEFAULT NULL COMMENT '软删除(用户删/后台删)',
  PRIMARY KEY (`id`),
  KEY `idx_course_status` (`course_id`,`status`),
  KEY `idx_uid` (`uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='课程评论表(先审后发)';
```

### 3.13.4 与接口文档参数对应关系

| 接口 | 读写字段 | 说明 |
|------|----------|------|
| `GET /api/course/comment/list` | 读：`id`、`uid`、`course_id`、`score`、`content`、`create_time` | 仅 `status=1` 且 `del_time IS NULL`；昵称脱敏；图片来自 `course_comment_image` |
| `POST /api/course/comment/add` | 写：`uid`、`course_id`、`score`、`content`、`status=0` | 学习校验（40501）→ 参数校验（40502/40503/40504）→ 敏感词（40505） |
| `POST /api/course/comment/delete` | 写：`del_time` | 仅本人可删（40507）；软删除 |
| `GET /api/course/detail` | 读：`course_id`、`status` | `comments.count`/`good_rate` 聚合查询 |
| 后台评论审核 | 读写：`status`（1通过/2驳回）、`del_time` | 审核列表、通过/驳回、删除 |

---

## 3.14 `course_comment_image` 评论图片表

### 3.14.1 字段清单

| 字段名 | 类型 | 默认值 | 可空 | 注释 | 索引 |
|--------|------|--------|------|------|------|
| `id` | int(11) unsigned | AUTO_INCREMENT | 否 | 主键 | PRIMARY |
| `comment_id` | int(11) unsigned | 0 | 否 | 评论ID | `idx_comment` |
| `path` | varchar(512) | '' | 否 | 图片路径（OSS相对路径） | — |
| `sort` | int(11) | 0 | 否 | 排序 | — |
| `create_time` | bigint(13) | 0 | 否 | 创建时间（毫秒） | — |

### 3.14.2 DDL

```sql
DROP TABLE IF EXISTS `course_comment_image`;
CREATE TABLE `course_comment_image` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `comment_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '评论ID',
  `path` varchar(512) NOT NULL DEFAULT '' COMMENT '图片路径(OSS相对路径)',
  `sort` int(11) NOT NULL DEFAULT 0 COMMENT '排序',
  `create_time` bigint(13) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_comment` (`comment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='课程评论图片表(单评论≤3张)';
```

### 3.14.3 与接口文档参数对应关系

| 接口 | 读写字段 | 说明 |
|------|----------|------|
| `POST /api/course/comment/add` | 写：`comment_id`、`path`、`sort` | 图片 ≤3 张（40503） |
| `GET /api/course/comment/list` | 读：`comment_id`、`path` | 批量组装完整 URL |

---

## 3.15 `course_sensitive_word` 敏感词库表

### 3.15.1 字段清单

| 字段名 | 类型 | 默认值 | 可空 | 注释 | 索引 |
|--------|------|--------|------|------|------|
| `id` | int(11) unsigned | AUTO_INCREMENT | 否 | 主键 | PRIMARY |
| `word` | varchar(100) | '' | 否 | 敏感词 | `uk_word`（唯一） |
| `status` | tinyint(1) | 1 | 否 | 状态（0停用/1启用） | — |
| `create_time` | bigint(13) | 0 | 否 | 创建时间（毫秒） | — |
| `update_time` | bigint(13) | 0 | 否 | 更新时间（毫秒） | — |
| `del_time` | bigint(13) | NULL | 是 | 删除时间（毫秒） | — |

### 3.15.2 DDL

```sql
DROP TABLE IF EXISTS `course_sensitive_word`;
CREATE TABLE `course_sensitive_word` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `word` varchar(100) NOT NULL DEFAULT '' COMMENT '敏感词',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '状态(0停用/1启用)',
  `create_time` bigint(13) NOT NULL DEFAULT 0,
  `update_time` bigint(13) NOT NULL DEFAULT 0,
  `del_time` bigint(13) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_word` (`word`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='课程敏感词库';
```

### 3.15.3 与接口文档参数对应关系

| 接口 | 读写字段 | 说明 |
|------|----------|------|
| `POST /api/course/comment/add` | 读：`word`、`status` | 敏感词 DFA 匹配（全量缓存），命中即拦截 40505 |
| 后台敏感词库维护 | 读写：全部字段 | 增删改 + 批量导入；变更后刷新缓存 |

---

## 3.16 `user_video_progress` 视频级学习进度表（新建）

> 背景：试看改为按视频配置、且课程详情需返回"每个视频的已学时长"与"正在学习的视频及播放位置"，原有 `user_course_progress` 仅有课程级 `learned_duration`/`status`/`finish_time`（设计稿中的 `watched_duration`/`finished_videos` 未落地，见 §3.5.2）粒度不足。新增本表承载**视频级**进度，与课程级进度表共存：课程级用于课程进度聚合与榜单，视频级用于详情/播放/续播的精细化展示。

### 3.16.1 字段清单

| 字段名 | 类型 | 默认值 | 可空 | 注释 | 索引 |
|--------|------|--------|------|------|------|
| `id` | int(11) unsigned | AUTO_INCREMENT | 否 | 主键 | PRIMARY |
| `uid` | int(11) unsigned | 0 | 否 | 用户ID | `uk_uid_course_video`（唯一）、`idx_uid` |
| `course_id` | int(11) unsigned | 0 | 否 | 课程ID | `uk_uid_course_video`（唯一）、`idx_course_video` |
| `video_id` | int(11) unsigned | 0 | 否 | 视频ID | `uk_uid_course_video`（唯一）、`idx_course_video` |
| `watched_duration` | int(11) unsigned | 0 | 否 | 累计真实观看秒数（该视频，增量累加；拖动/挂机不计） | — |
| `position` | int(11) unsigned | 0 | 否 | 断点续播位置（秒，`max` 防回退） | — |
| `last_position` | int(11) unsigned | 0 | 否 | 最近一次上报播放位置（秒） | — |
| `status` | tinyint(1) | 0 | 否 | 视频级学习状态（0未开始/1学习中/2已完成；完课判定 `position/duration>=0.95`） | — |
| `finish_time` | bigint(13) | 0 | 否 | 完成时间（毫秒，首次完课时写入） | — |
| `update_time` | bigint(13) | 0 | 否 | 更新时间（毫秒） | — |

### 3.16.2 DDL

```sql
DROP TABLE IF EXISTS `user_video_progress`;
CREATE TABLE `user_video_progress` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '用户ID',
  `course_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程ID',
  `video_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '视频ID',
  `watched_duration` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '累计真实观看秒数(该视频,增量累加,拖动/挂机不计)',
  `position` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '断点续播位置(秒,max防回退)',
  `last_position` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '最近一次上报播放位置(秒)',
  `status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '视频级学习状态(0未开始/1学习中/2已完成)',
  `finish_time` bigint(13) NOT NULL DEFAULT 0 COMMENT '完成时间(毫秒,首次完课时写入)',
  `update_time` bigint(13) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_uid_course_video` (`uid`,`course_id`,`video_id`),
  KEY `idx_uid` (`uid`),
  KEY `idx_course_video` (`course_id`,`video_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='视频级学习进度表(已学时长/断点/完课)';
```

### 3.16.3 字段语义说明

| 字段 | 语义 | 数据来源 | 用途 |
|------|------|----------|------|
| `watched_duration` | 视频已学时长（真实观看秒数，增量） | `course_learn_log`（该 `video_id`）增量累加；片尾通道完成时对齐为视频时长（展示口径，与 finish 分支一致） | 课程详情"视频已学时长信息"；课程级 `watched_duration` 的拆分依据 |
| `position` | 断点续播位置 | `progress/report` 取 `max` 防回退；参与片尾完课判定（剩余秒数 ≤min(5s, 时长×5%)） | 播放 `resume_position`、详情 `current_video.position` |
| `last_position` | 最近上报位置 | `progress/report` 每次上报 | 辅助判定"正在学习"的视频 |
| `status` | 视频级学习状态 | 完课判定（`finish` / 观看量 ≥95% / 片尾剩余 ≤min(5s, 时长×5%)，片尾通道只看位置） | 视频 `learned`/`progress`；课程级 `learned_lessons`（已完成视频数）实时统计 |
| `finish_time` | 完成时间 | 首次完课时写入 | 已完成列表排序 |

### 3.16.4 与接口文档参数对应关系

| 接口 | 读写字段 | 说明 |
|------|----------|------|
| `GET /api/course/detail` | 读：`watched_duration`、`position`、`status` | `chapters[].videos[].learned_duration` = `watched_duration`；课程级 `current_video.video_id`/`chapter_id`/`position` 由此表推导（正在学习的视频 = 状态为学习中且 `position` 最大者，无则取首个未完成视频） |
| `POST /api/course/progress/report` | 写：`watched_duration`（增量）、`position`（max）、`last_position`、`status`、`finish_time` | 与 `user_course_progress` 同事务更新 |
| `GET /api/course/play/info` | 读：`position` | `resume_position` 取自本表 |
| `GET /api/course/learn/overview` | 读：`watched_duration` | 可按需从本表聚合（与课程级 `watched_duration` 一致） |

---

## 3.17 `user_course_favorite` 用户课程收藏表（新建）

> 背景：需记录用户与课程之间的收藏关系，支撑"添加收藏/取消收藏/我的收藏列表/收藏状态判定/清空收藏"，并实时维护 `course.favorite_count`（收藏数计数器）。采用软删除 + 唯一键，保证"取消后可重新收藏"且计数幂等。

### 3.17.1 字段清单

| 字段名 | 类型 | 默认值 | 可空 | 注释 | 索引 |
|--------|------|--------|------|------|------|
| `id` | int(11) unsigned | AUTO_INCREMENT | 否 | 主键 | PRIMARY |
| `uid` | int(11) unsigned | 0 | 否 | 用户ID | `uk_uid_course`（唯一）、`idx_uid` |
| `course_id` | int(11) unsigned | 0 | 否 | 课程ID | `uk_uid_course`（唯一）、`idx_course` |
| `favorite_time` | bigint(13) | 0 | 否 | 收藏时间（毫秒；取消后重藏更新为最新） | `idx_favorite_time` |
| `create_time` | bigint(13) | 0 | 否 | 创建时间（毫秒） | — |
| `update_time` | bigint(13) | 0 | 否 | 更新时间（毫秒） | — |
| `del_time` | bigint(13) | NULL | 是 | 软删除（取消收藏置非 NULL；重藏置 NULL） | — |

### 3.17.2 幂等设计

**唯一键 `uk_uid_course` (`uid`,`course_id`)**：同一用户对同一课程仅保留一行（含软删除态）。
- 添加收藏：行不存在 → 插入（`favorite_count+1`）；行存在且 `del_time IS NULL` → 已收藏，幂等成功（`favorite_count` 不重复 +1）；行存在且 `del_time` 非 NULL → 重藏（置 `del_time=NULL`、`favorite_time=now`，`favorite_count+1`）。
- 取消收藏：置 `del_time=now`（影响行数>0 时 `favorite_count-1`，下限 0）；未收藏（行不存在或已删除）调用视为幂等成功，不影响计数。
- 计数维护：仅在"非收藏→收藏"或"收藏→非收藏"跳变时增减，保证 `favorite_count` 与有效收藏数一致。

### 3.17.3 DDL

```sql
DROP TABLE IF EXISTS `user_course_favorite`;
CREATE TABLE `user_course_favorite` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '用户ID',
  `course_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程ID',
  `favorite_time` bigint(13) NOT NULL DEFAULT 0 COMMENT '收藏时间(毫秒,取消后重藏更新)',
  `create_time` bigint(13) NOT NULL DEFAULT 0,
  `update_time` bigint(13) NOT NULL DEFAULT 0,
  `del_time` bigint(13) DEFAULT NULL COMMENT '软删除(取消收藏置非NULL)',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_uid_course` (`uid`,`course_id`),
  KEY `idx_uid` (`uid`),
  KEY `idx_course` (`course_id`),
  KEY `idx_favorite_time` (`favorite_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户课程收藏表';
```

### 3.17.4 与接口文档参数对应关系

| 接口 | 读写字段 | 说明 |
|------|----------|------|
| `POST /api/course/favorite/add` | 写：`uid`、`course_id`、`favorite_time`、`del_time`；读/写 `course.favorite_count` | 插入或重藏，计数 +1（幂等） |
| `POST /api/course/favorite/cancel` | 写：`del_time`；写 `course.favorite_count` | 软删除，计数 -1（下限 0，幂等） |
| `GET /api/course/favorite/list` | 读：`uid`、`course_id`、`favorite_time`（过滤 `del_time IS NULL`）；关联 `course` 拼课程摘要 | 按 `favorite_time` 倒序分页 |
| `GET /api/course/favorite/check` | 读：`uid`、`course_id`（过滤 `del_time IS NULL`） | 判定 `is_favorite` |
| `POST /api/course/favorite/clear` | 写：`del_time`（批量）；写 `course.favorite_count`（按课程聚合批量 -1，下限 0） | 清空当前用户全部有效收藏，事务内幂等，返回 `cleared` |
| `GET /api/course/detail` | 读：`is_favorite`（按 `uid+course_id` 是否存在有效收藏） | 详情页收藏按钮态 |

---

## 3.18 权益券查询（复用 `mall_order_virtual_code`）

> 背景：用户"权益券"即礼包/虚拟商品支付成功后即时生成的兑换码（`mall_order_virtual_code`，**复用现有表**，非课程模块新建）。课程包类权益券核销（`VirtualCodeService` 的 COURSE_PACKAGE 分支）后开通课程包内课程。该表**无 uid 字段**，码归属经 `order_id` 关联 `mall_order.uid` 判定；本查询按此路径读取当前用户持有的券，不新建表。

### 3.18.1 与接口文档参数对应关系

| 接口 | 读写字段 | 说明 |
|------|----------|------|
| `GET /api/course/voucher/list` | 读：`code`、`status`、`goods_id`、`order_id`、`order_goods_id`、`used_time`、`create_time`（经 `order_id` → `mall_order.uid` 过滤） | 按 `mall_order.uid=?` 过滤；`status` 0有效/1已使用/2已作废；`goods_id` 关联 `mall_goods` 取 `goods_name`；课程包类券由关联订单商品解析 `package_id`/`package_name`/`course_count` |
| `GET /api/course/voucher/count` | 读：`status`（经 `order_id` → `mall_order.uid` 过滤） | 按 `mall_order.uid=?` 分组计数：`valid_count`(status=0)/`used_count`(status=1)/`invalid_count`(status=2)/`total` |

- 字段权威定义见《虚拟商品(权益卡)与礼包组合改造计划.md》§4.5；课程包接入说明见《用户端接口文档.md》第五章 权益码兑换。

---

## 3.19 `user_course_browse` 用户课程浏览记录表（新建）

> 背景：支撑"浏览记录"功能（用户端接口文档 §3.6）。用户访问课程详情时由服务端自动 upsert 一条浏览记录（同一课程仅保留最近一次），列表按 `browse_time` 倒序返回。采用软删除 + 唯一键，结构口径与收藏表（§3.17）一致。

### 3.19.1 字段清单

| 字段名 | 类型 | 默认值 | 可空 | 注释 | 索引 |
|--------|------|--------|------|------|------|
| `id` | int(11) unsigned | AUTO_INCREMENT | 否 | 主键 | PRIMARY |
| `uid` | int(11) unsigned | 0 | 否 | 用户ID | `uk_uid_course`（唯一）、`idx_uid` |
| `course_id` | int(11) unsigned | 0 | 否 | 课程ID | `uk_uid_course`（唯一）、`idx_course` |
| `browse_time` | bigint(13) | 0 | 否 | 最近浏览时间（毫秒；重复浏览更新为最新） | `idx_browse_time` |
| `create_time` | bigint(13) | 0 | 否 | 创建时间（毫秒） | — |
| `update_time` | bigint(13) | 0 | 否 | 更新时间（毫秒） | — |
| `del_time` | bigint(13) | NULL | 是 | 软删除（清空时置非 NULL） | — |

### 3.19.2 幂等设计

**唯一键 `uk_uid_course` (`uid`,`course_id`)**：同一用户对同一课程仅保留一行。
- 记录浏览：行不存在 → 插入（`browse_time=now`）；行存在 → 更新 `browse_time=now`、`del_time=NULL`（去重，仅保留最近一次）。
- 过期/删除（预留）：置 `del_time=now`（软删除）；本期仅提供列表查询（§3.6），删除/清空接口为预留能力，未在用户端接口文档开放；浏览记录不参与 `course` 计数（`course.view_count` 仍为学习人数去重口径）。

### 3.19.3 DDL

```sql
DROP TABLE IF EXISTS `user_course_browse`;
CREATE TABLE `user_course_browse` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `uid` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '用户ID',
  `course_id` int(11) unsigned NOT NULL DEFAULT 0 COMMENT '课程ID',
  `browse_time` bigint(13) NOT NULL DEFAULT 0 COMMENT '最近浏览时间(毫秒,重复浏览更新)',
  `create_time` bigint(13) NOT NULL DEFAULT 0,
  `update_time` bigint(13) NOT NULL DEFAULT 0,
  `del_time` bigint(13) DEFAULT NULL COMMENT '软删除',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_uid_course` (`uid`,`course_id`),
  KEY `idx_uid` (`uid`),
  KEY `idx_course` (`course_id`),
  KEY `idx_browse_time` (`browse_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户课程浏览记录表';
```

### 3.19.4 与接口文档参数对应关系

| 接口 | 读写字段 | 说明 |
|------|----------|------|
| `GET /api/course/detail` | 写：`uid`、`course_id`、`browse_time` | 访问详情时 upsert 浏览记录（去重，保留最近一次） |
| `GET /api/course/browse/list` | 读：`uid`、`course_id`、`browse_time`（过滤 `del_time IS NULL`）；关联 `course`/`course_category`/`course_chapter` 拼卡片字段 | 按 `browse_time` 倒序分页；仅返回在售课程 |

---

# 四、实体关系图（ER 图）

## 4.1 PlantUML ER 图

```plantuml
@startuml
skinparam linetype ortho

entity "course_category" as cc {
  *id : int11 PK
  --name
  --icon
  --sort
  --is_show
  --status
}

entity "course" as c {
  *id : int11 PK
  --title
  --category_id
  --type
  --price
  --points
  --trial_mode
  --trial_value
  --view_count
  --status
}

entity "course_chapter" as ch {
  *id : int11 PK
  --course_id
  --title
  --sort
  --is_trial
}

entity "course_video" as v {
  *id : int11 PK
  --course_id
  --chapter_id
  --title
  --source_type
  --vod_video_id
  --duration
  --transcode_status
  --audit_status
  --trial_seconds
  --is_trial
  --sort
  --status
}

entity "user_course_benefit" as b {
  *id : int11 PK
  --uid
  --course_id UK
  --source
  --source_sn
  --package_id
  --status
}

entity "course_order" as o {
  *id : int11 PK
  --order_sn UK
  --uid
  --course_id
  --amount
  --status
  --expire_at
}

entity "mall_goods" as mg {
  *id : bigint PK
  --title
  --price
  --status
}

entity "course_package" as pkg {
  *id : int11 PK
  --name
  --goods_id UK
  --status
}

entity "course_package_course" as pc {
  *id : int11 PK
  --package_id
  --course_id UK
}

entity "course_package_redeem_record" as rr {
  *id : int11 PK
  --uid
  --package_id
  --code UK
  --course_count
  --redeem_time
}

%% user_course_progress：设计稿中的 watched_duration / finished_videos 未落地（见 §3.5.2）；已完成视频数为响应字段 learned_lessons，按 user_video_progress.status=2 实时统计
entity "user_course_progress" as p {
  *id : int11 PK
  --uid
  --course_id UK
  --learned_duration
  --status
  --finish_time
}

entity "user_video_progress" as vp {
  *id : int11 PK
  --uid
  --course_id UK
  --video_id UK
  --watched_duration
  --position
  --last_position
  --status
  --finish_time
}

entity "user_course_favorite" as fav {
  *id : int11 PK
  --uid
  --course_id UK
  --favorite_time
  --del_time
}

entity "user_course_browse" as brw {
  *id : int11 PK
  --uid
  --course_id UK
  --browse_time
  --del_time
}

entity "course_learn_log" as l {
  *id : bigint PK
  --uid
  --course_id
  --video_id
  --duration_delta
  --event
  --report_time
}

entity "course_points_log" as pl {
  *id : int11 PK
  --uid
  --course_id UK
  --points
}

entity "course_comment" as cm {
  *id : int11 PK
  --uid
  --course_id
  --score
  --content
  --status
}

entity "course_comment_image" as cmi {
  *id : int11 PK
  --comment_id
  --path
}

entity "course_sensitive_word" as sw {
  *id : int11 PK
  --word UK
  --status
}

cc ||--o{ c : "category_id"
c ||--o{ ch : "1:N chapters"
ch ||--o{ v : "1:N videos"
c ||--o{ b : "1:N benefits"
c ||--o{ o : "1:N orders"
c ||--o{ p : "1:1 progress"
c ||--o{ vp : "1:N video_progress(按视频)"
c ||--o{ fav : "1:N favorites(用户收藏)"
c ||--o{ brw : "1:N browse(浏览记录)"
c ||--o{ l : "1:N learn_log"
c ||--o{ pl : "1:1 points_log"
c ||--o{ cm : "1:N comments"
cm ||--o{ cmi : "1:N images"
pkg ||--o{ pc : "1:N package_course"
c }o--o{ pkg : "via pc"
pkg ||--o{ rr : "1:N redeem_records"
mg ||--o| pkg : "1:1 课程包关联商品(goods_id外键)"
@enduml
```

## 4.2 关系说明

| 关系 | 类型 | 说明 |
|------|------|------|
| `course_category` → `course` | 1:N | 分类下多课程；`category_id` 外键（逻辑） |
| `course` → `course_chapter` | 1:N | 课程下多章节；`course_id` 外键 |
| `course_chapter` → `course_video` | 1:N | 章节下多视频；`chapter_id` 外键 |
| `course` → `user_course_benefit` | 1:N | 课程多用户权益；`course_id` 外键 |
| `user_course_benefit` → `course_order` | N:1 | `source=buy` 时溯源订单 |
| `course` → `course_order` | 1:N | 课程多订单 |
| `course` ↔ `course_package` | N:N | 通过 `course_package_course` 多对多 |
| `course_package` → `mall_goods` | 1:1（可选） | `goods_id` 外键关联 `mall_goods.id`，可空；UNIQUE KEY 保证一对一 |
| `course_package` → `course_package_course` | 1:N | 课程包多关联 |
| `course_package` → `course_package_redeem_record` | 1:N | 课程包多兑换记录 |
| `course` → `user_course_progress` | 1:1（每用户每课一行） | 进度表 |
| `course` → `course_learn_log` | 1:N | 学习流水 |
| `course` → `course_points_log` | 1:1（每用户每课一行） | 积分明细 |
| `course` → `course_comment` | 1:N | 课程多评论 |
| `course_comment` → `course_comment_image` | 1:N | 评论多图片 |

---

# 五、`mall_order_virtual_code` 复用关系说明

## 5.1 复用原则

**不新建权益码表、不加字段**，完全复用现有 `mall_order_virtual_code` 表，通过 `action` 扩展点接入。

## 5.2 现有表关键字段与课程兑换用途

| 字段 | 课程兑换用途 |
|------|-------------|
| `code` | 兑换码，唯一索引，用户输入的就是这个 |
| `order_id` / `order_sn` | 来源礼包订单，通过它可反查购买用户（`mall_order.uid`） |
| `order_goods_id` / `goods_id` | 订单商品行与商品ID（`mall_goods.id`），据此判断该码兑换后应开通哪个课程包 |
| `goods_name` | 商品名称快照，兑换成功页可展示 |
| `status` | 0=有效，1=已使用，2=已作废；兑换时条件必须 `status=0` |
| `action` | 核销动作标识（`virtual_code_redeem` 配置快照），课程包兑换作为新的 `COURSE_PACKAGE` 动作类型接入 |
| `used_time` | 核销时间（毫秒时间戳），兑换成功后更新为当前时间 |
| `expire_time` | 0=不过期，本期课程码固定为 0 |

## 5.3 关键设计结论

1. **归属校验**：该表无 `user_id` / `used_by` 字段，码的归属通过 `order_id` 关联 `mall_order` 得知购买人；核销人（实际兑换用户）与购买人可能不同（如礼物码转赠），课程权益记录在 `user_course_benefit` 中按实际兑换用户ID写入，与表中 `order_id` 并存留痕。

2. **不新增表字段**：课程兑换不新增表字段，而是复用 `action` 扩展点：在 `virtual_code_redeem` 配置中新增 `COURSE_PACKAGE` 动作类型，动作处理逻辑由课程服务实现。课程包 `goods_id` 字段已外键关联 `mall_goods.id`（一对一，可空），兑换时按码上 `goods_id` 定位课程包。

3. **并发安全**：复用现有条件更新防重模式（`WHERE status=0 AND (expire_time=0 OR expire_time>now)` 置 1，受影响行数为 0 即并发失败）。

4. **事务边界**：现有 `VirtualCodeService::redeem()` 中核销成功与业务动作（开通权益）**不在同一事务**；课程包兑换要求"码状态更新 + 权益批量开通 + 兑换记录"原子完成，改造点为：校验与条件更新逻辑保留，但把"置已使用 + 业务动作"移入同一数据库事务。

## 5.4 兑换流程与表交互

```
用户输入 code
  → VirtualCodeService.redeem(code, uid)
    → 查 mall_order_virtual_code（不存在 → 40301）
    → 归属校验：通用核销保持 order_id → mall_order.uid = 本人；action == COURSE_PACKAGE 时跳过本人校验（允许礼物码转赠，权益按实际兑换用户 uid 写入，与 PRD §6.5.1 一致）
    → 状态/过期校验（status=0 → 40302/40303）
     → 读 action 快照
     → action == COURSE_PACKAGE ?
       → 是：Db::transaction 内
         → 按 goods_id 定位 course_package（course_package.goods_id 外键关联 mall_goods.id；不存在/下架 → 40304）
        → 条件更新码 status 0→1（乐观锁，受影响行数=0 → 40305）
        → 读 course_package_course 冻结快照课程清单
        → 逐课程调 CourseBenefitService::grantByRedeem（唯一键防重）
        → 写 course_package_redeem_record（uk_code 防重）
        → 提交事务
      → 否：走原有通用核销
```

---

# 六、存量数据迁移与兼容说明

## 6.1 `course` 表迁移策略

| 策略 | 说明 |
|------|------|
| 增量 ALTER | 仅增列，不修改/删除任何现有字段，旧客户端读写不受影响 |
| `type` 默认值 | 存量课程 `type` 默认为 `'paid'`（符合"培训课程"历史语义） |
| `publish_time` | 存量课程 `publish_time` 默认为 0，首次编辑时由后台填充 |
| `view_count` | 初始为 0，支付/兑换/开班开通/免费首播时去重 +1 |
| `video` 字段 | 保留不删，作为 OSS 播放兜底兼容源 |

## 6.2 存量视频迁移策略

将存量 `course.video` 直存课程升级为"单章节单视频"结构（`source_type=1` OSS），幂等可重跑：

```sql
-- 迁移默认章节
INSERT INTO `course_chapter` (`course_id`,`title`,`sort`,`is_trial`,`create_time`,`update_time`)
SELECT c.`id`, '默认章节', 100, 0, c.`create_time`, c.`update_time`
FROM `course` c
WHERE c.`del_time` IS NULL
  AND c.`video` <> ''
  AND NOT EXISTS (SELECT 1 FROM `course_chapter` ch WHERE ch.`course_id` = c.`id` AND ch.`del_time` IS NULL);

-- 迁移默认视频
INSERT INTO `course_video` (`course_id`,`chapter_id`,`title`,`source_type`,`oss_path`,`duration`,`transcode_status`,`audit_status`,`sort`,`status`,`create_time`,`update_time`)
SELECT c.`id`, ch.`id`, c.`title`, 1, c.`video`, c.`duration`, 2, 2, 100, 1, c.`create_time`, c.`update_time`
FROM `course` c
JOIN `course_chapter` ch ON ch.`course_id` = c.`id` AND ch.`del_time` IS NULL
WHERE c.`del_time` IS NULL
  AND c.`video` <> ''
  AND NOT EXISTS (SELECT 1 FROM `course_video` v WHERE v.`chapter_id` = ch.`id` AND v.`del_time` IS NULL);
```

## 6.3 接口兼容策略

| 现有接口 | 处置 | 兼容要点 |
|----------|------|----------|
| `GET /api/course/list` | 增强 | 响应保留全部现有字段；新增字段为增量；旧参数 `sort_field`/`sort_order` 继续生效；自动过滤 `open_class` 与下架课程 |
| `GET /api/course/detail` | 增强 | 顶层保留旧字段全集；新增 `chapters/related_goods/permission/comments/rank` 为增量字段 |
| `POST /api/course/syncProgress` | 原样保留 | 行为与口径完全不变（决策②）；内部抽取"完课判定 + completeTraining"为共用方法 |

## 6.4 路由变更

| 变更 | 说明 |
|------|------|
| `list`/`detail`/`category/list`/`learn/peers`/`comment/list`/`ranking` | 从登录组迁至公开组（无 `ApiTokenCheck`） |
| `play/info`/`progress/report`/`learn/overview`/`points/list`/`order/*`/`package/*`/`class/list`/`comment/add`/`comment/delete`/`syncProgress` | 留在登录组不变 |
| `POST /api/course/vod/callback` | 免鉴权但独立验签组 |

---

# 七、幂等唯一键汇总

| 表 | 唯一键 | 字段 | 用途 |
|----|--------|------|------|
| `user_course_benefit` | `uk_uid_course` | `uid`,`course_id` | 权益开通幂等（购买/兑换/分销/免费） |
| `course_order` | `uk_order_sn` | `order_sn` | 订单号唯一，支付回调幂等 |
| `course_package` | `uk_goods` | `goods_id` | 商品ID唯一关联课程包(一对一,外键fk_course_package_goods) |
| `course_package_course` | `uk_package_course` | `package_id`,`course_id` | 课程包内课程唯一关联 |
| `course_package_redeem_record` | `uk_code` | `code` | 兑换记录防重放 |
| `course_points_log` | `uk_uid_course` | `uid`,`course_id` | 积分发放幂等 |
| `course_comment_image` | — | — | 无唯一键，靠 `comment_id` 关联 |
| `course_sensitive_word` | `uk_word` | `word` | 敏感词唯一 |
| `mall_order_virtual_code` | `uk_code`（现有） | `code` | 兑换码唯一（现有） |
| `user_course_progress` | `uk_uid_course`（现有） | `uid`,`course_id` | 用户课程进度唯一（现有） |
| `user_video_progress` | `uk_uid_course_video` | `uid`,`course_id`,`video_id` | 视频级进度唯一（新建） |
| `user_course_favorite` | `uk_uid_course` | `uid`,`course_id` | 收藏关系唯一（同用户同课程仅一行，软删除后允许重藏） |
| `user_course_browse` | `uk_uid_course` | `uid`,`course_id` | 浏览记录唯一（同用户同课程仅保留最近一次浏览，去重） |
| `course` | — | — | 无唯一键，靠 `id` 主键 |
| `course_chapter` | — | — | 无唯一键，靠 `id` 主键 |
| `course_video` | — | — | 无唯一键，靠 `id` 主键；`vod_video_id` 普通索引 |
| `course_comment` | — | — | 无唯一键，靠 `id` 主键 |

---

# 八、文档输出摘要

## 8.1 文档路径

```
/Users/apple/CodeBuddy/mall_2601/docs/商城APP课程模块表结构设计.md
```

## 8.2 表清单（共 18 张表）

| # | 表名 | 操作类型 | 主键 | 唯一键数 | 索引数 |
|---|------|----------|------|----------|--------|
| 1 | `course` | ALTER | int11 PK | 0 | 5 |
| 2 | `course_category` | 新建 | int11 PK | 0 | 1 |
| 3 | `course_chapter` | 新建 | int11 PK | 0 | 2 |
| 4 | `course_video` | 新建 | int11 PK | 0 | 3 |
| 5 | `user_course_progress` | ALTER | int11 PK | 1（现有） | 5（含现有） |
| 6 | `user_course_benefit` | 新建 | int11 PK | 1 | 3 |
| 7 | `course_order` | 新建 | int11 PK | 1 | 4 |
| 8 | `course_package` | 新建 | int11 PK | 1 | 2 |
| 9 | `course_package_course` | 新建 | int11 PK | 1 | 2 |
| 10 | `course_package_redeem_record` | 新建 | int11 PK | 1 | 3 |
| 11 | `course_learn_log` | 新建 | bigint20 PK | 0 | 2 |
| 12 | `course_points_log` | 新建 | int11 PK | 1 | 2 |
| 13 | `course_comment` | 新建 | int11 PK | 0 | 2 |
| 14 | `course_comment_image` | 新建 | int11 PK | 0 | 1 |
| 15 | `course_sensitive_word` | 新建 | int11 PK | 1 | 1 |
| 16 | `user_video_progress` | 新建 | int11 PK | 1 | 3 |
| 17 | `user_course_favorite` | 新建 | int11 PK | 1 | 4 |
| 18 | `user_course_browse` | 新建 | int11 PK | 1 | 4 |
| — | `mall_goods` | 复用（现有，新增 FK 引用） | — | — | — |

## 8.3 与接口文档参数对应关系摘要

| 接口域 | 接口数 | 主要读写表 |
|--------|--------|-----------|
| 课程中心（展示域） | 5 | `course`、`course_category`、`course_chapter`、`course_video`、`user_course_benefit`、`course_comment`；Banner 复用商城轮播图配置（`dis_site=course_home`，不新建表） |
| 播放与学习（学习域） | 8 | `course_video`、`user_video_progress`、`user_course_progress`、`user_course_benefit`、`course_learn_log`、`course_points_log`、`user_course_browse`（课程排行榜基于 `course.view_count`，不依赖 learn_log） |
| 课程购买（交易域） | 6 | `course_order`（含软删除 `del_time`）、`course`、`user_course_benefit` |
| 权益码兑换（兑换域） | 2 | `mall_order_virtual_code`（复用）、`course_package`、`mall_goods`（FK）、`course_package_course`、`user_course_benefit`、`course_package_redeem_record` |
| 开班课（分销员） | 1 | `course`、`user_course_benefit`、`user_course_progress` |
| 课程评论（社交域） | 3 | `course_comment`、`course_comment_image`、`course_sensitive_word` |
| 课程收藏（社交域） | 5 | `user_course_favorite`、`course`（favorite_count 实时维护） |
| 浏览记录（学习域） | 1（与学习域交叉引用，不重复计数） | `user_course_browse`、`course`、`course_category`、`course_chapter`（拼卡片字段） |
| 权益券查询（复用域） | 2（复用，与学习域交叉引用，不重复计数） | `mall_order_virtual_code`（复用，经 `order_id` 关联 `mall_order.uid` 查询用户兑换码，关联商品/课程包） |
| **合计** | **30** | 用户端接口总数（与技术设计 §2.2.1、接口文档章节合计一致） |

## 8.4 关键业务规则对齐确认

| 业务规则 | 表字段 | 对齐状态 |
|----------|--------|----------|
| 课程类型 FREE/PAID/OPEN_CLASS/MEMBER_ONLY | `course.type` varchar(20) | ✅ |
| 试看按视频配置（每个视频 `trial_seconds` 独立设置，覆盖课程级 `second` 兜底；`chapter` 模式废弃） | `course_video.trial_seconds` int(11) unsigned + `course.trial_mode` varchar(10) | ✅ |
| 完课判定 ≥95% | `user_course_progress.status=2` + `finish_time` | ✅ |
| 订单状态 0待支付/1已支付/2已取消/3已关闭 | `course_order.status` tinyint(1) | ✅ |
| 权益来源 buy/redeem/distributor/free | `user_course_benefit.source` tinyint(1) | ✅ |
| 权益状态 1有效/0失效 | `user_course_benefit.status` tinyint(1) | ✅ |
| 评论先审后发（0审核中/1通过/2未通过） | `course_comment.status` tinyint(1) | ✅ |
| 转码状态 0上传中/1转码中/2成功/3失败 | `course_video.transcode_status` tinyint(1) | ✅ |
| 审核状态 0无需/1中/2通过/3未通过 | `course_video.audit_status` tinyint(1) | ✅ |
| 毫秒时间戳 | 所有 `*_time` 字段 `bigint(13)` | ✅ |
| 软删除 | 所有表含 `del_time` | ✅ |
| 幂等唯一键 | 12 个唯一键/幂等键 | ✅ |
| 课程包-商品一对一关联（可空，外键） | `course_package.goods_id` bigint FK → `mall_goods.id` | ✅ |
| 评论数/收藏数计数器 | `course.comment_count` / `course.favorite_count` | ✅ |
| 收藏关系（用户-课程，软删除） | `user_course_favorite`（`uid`,`course_id` 唯一）+ `course.favorite_count` 实时维护（取消/清空按跳变与批量回减，下限 0） | ✅ |
| 浏览记录（用户-课程，软删除） | `user_course_browse`（`uid`,`course_id` 唯一）+ `browse_time` 详情访问 upsert | ✅ |

---

> 文档结束。本文档为《商城APP课程模块表结构设计》，与《商城APP课程模块开发规划.md》《商城APP课程模块技术设计.md》《商城APP课程模块用户端接口文档.md》共同构成课程模块需求规格 + 技术设计基线。
