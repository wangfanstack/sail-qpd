# 商城APP课程模块 · 用户端接口文档（供审核）

> 依据：《商城APP课程模块产品需求文档 PRD V1.3》（2026-09-15）
> 项目：mall_2601（PHP webman + ThinkORM）
> 文档状态：评审中（课程评论已确认纳入本期、开班课完课判定口径维持现状，决策结论详见《商城APP课程模块开发规划.md》"四、决策记录"）
> 关联文档：业务背景、PRD 理解、现有架构分析、开发阶段与里程碑对应关系，见同目录《商城APP课程模块开发规划.md》；字段类型/枚举/约束的权威定义见《商城APP课程模块表结构设计.md》。
> 接口与开发阶段对应关系（速查）：
> - 课程中心（第二章，含 §2.5 课程 Banner）→ 开发规划 Phase 1（M1 课程展示域）
> - 播放与学习（第三章，含我的课程状态分桶列表 + 权益券列表/数量 + 浏览记录）→ 开发规划 Phase 2（M2 播放与学习闭环）
> - 课程购买（第四章，含 §4.6 订单删除）→ 开发规划 Phase 3（M3 课程购买闭环）
> - 权益码兑换（第五章）→ 开发规划 Phase 4（M4 兑换与一键同步）
> - 开班课（第七章）→ 开发规划 Phase 5（M5 开班课与分销员联动）
> - 课程评论（第八章）→ 开发规划 Phase 6（M6 评论与运营增强，已确认纳入本期）
> - 课程收藏（第九章，含 §9.5 清空收藏）→ 开发规划 Phase 6（M6 评论与运营增强，收藏随本期纳入）
> - 合并视图（第六章，非独立接口，复用 §4.3 订单列表 `kind=redeem`）→ 随 Phase 3/4

---

# 一、通用约定

## 1.1 Base URL 与鉴权

- **Base URL**：`/api`（`config('api.app_alias')`，默认 `api`）
- **鉴权**：`ApiTokenCheck` 中间件；"公开"接口无需登录，其余需携带用户 token。无权限返回业务错误码，播放接口**绝不返回播放地址**。

## 1.2 字段类型与响应信封约定

- **响应信封**：`{ "code": 0, "msg": "success", "data": { } }`（0 成功；失败默认 -1，业务错误见 §1.3）
- **分页**：`page`（默认1）、`limit`（默认10，上限50）；返回 `total`（总记录数）、`per_page`、`current_page`、`last_page`
- **类型简写**（后文参数表统一使用）：

  | 简写 | 含义 | 示例 |
  |---|---|---|
  | `int` | 整数（含 `int(11) unsigned` / `tinyint(1)`） | `1` |
  | `bigint` | 长整数（毫秒时间戳，`bigint(13)`） | `1739000000000` |
  | `decimal` | 金额，`decimal(10,2)`，字符串透出 | `"69.00"` |
  | `string` | 字符串 / 枚举值 | `"paid"` |
  | `bool` | 布尔，接口以 `0`/`1` 表示 | `1` |
  | `object` | 复合对象 | `{...}` |
  | `array` | 数组 | `[...]` |
  | `image` | 图片对象 `{ "path": "相对路径", "url": "完整URL" }` | — |

- **图片**：统一为 `{ "path": "相对路径", "url": "完整URL" }`
- **时间**：所有 `*_time` 字段为毫秒时间戳（`bigint`）；展示用相对时间（如"5分钟前"）由客户端按 `report_time`/`create_time` 计算
- **金额**：数字字符串（如 `"69.00"`），前端按字符串展示，避免浮点误差
- **参数表列说明**：请求参数 = `参数 | 类型 | 必填 | 说明/约束 | 示例`；响应字段 = `字段 | 类型 | 说明 | 示例/枚举`

## 1.3 课程模块业务错误码

| code | 场景 |
|---|---|
| 40101 | 未购买该付费课（试看受限时播放引导） |
| 40102 | 非分销员（访问开班课） |
| 40103 | 课程不存在或已下架 |
| 40104 | 当前不是分销员（被回收后播放开班课） |
| 40201 | 重复购买该课程 |
| 40202 | 订单不存在 |
| 40203 | 订单已支付 |
| 40204 | 订单已关闭/已取消 |
| 40301 | 兑换码无效，请检查后重试（不存在） |
| 40302 | 该兑换码已被使用 |
| 40303 | 兑换码已作废 |
| 40304 | 课程包已下线，如需帮助请联系客服 |
| 40305 | 重复兑换（并发只成功一次） |
| 40401 | 积分明细无更多数据/参数错误 |
| 40501 | 未学习该课程，暂不可评论 |
| 40502 | 评论内容超出 500 字限制 |
| 40503 | 评论图片超过 3 张限制 |
| 40504 | 评分值非法（须为 1~5 星整数） |
| 40505 | 评论包含敏感词/违规内容，无法提交 |
| 40506 | 评论不存在或已删除 |
| 40507 | 仅可删除本人发表的评论 |
| 40205 | 订单不可删除（仅已取消/已关闭可删除） |

## 1.4 状态与类型枚举

- 课程类型 `type`：`free`=免费课 / `paid`=普通付费课 / `open_class`=开班课（分销员培训，仅分销员可见）/ `member_only`=会员专属（预留，本期不展示）
- 课程类型中文 `type_name`：`free`→`免费`、`paid`→`付费`、`open_class`→`开班课`、`member_only`→`会员专属`
- 排序 `sort`：`latest`=最新发布（默认，按 `publish_time`）/ `learning`=学习人数最多（按 `view_count`）/ `click`=点击量（同 `view_count`）/ `comment`=评论数（按 `comment_count`）/ `favorite`=收藏数（按 `favorite_count`）
- 订单状态 `status`：`0`=待支付 / `1`=已支付 / `2`=已取消（用户主动） / `3`=已关闭（超时自动）
- 学习状态 `learning_status`：`0`=未开始 / `1`=学习中 / `2`=已完成
- 试看模式 `trial_mode`：试看**统一按视频配置**，课程级仅作兜底。``（空=课程不试看）/ `second`=课程级默认按时长试看（前 `trial_value` 秒，作为视频未单独设置时的兜底）。每个视频通过 `trial_seconds`（秒）独立设置试看时长：`trial_seconds>0` 覆盖课程级；`chapter`（按章节试看）模式已废弃不再支持。
- 评论审核状态 `comment_status`：`0`=审核中 / `1`=审核通过（已展示） / `2`=审核未通过（先审后发，仅审核通过对外可见）
- 权益来源 `source`（我的课程 `mine[].source`）：`buy`=单独购买 / `redeem`=兑换 / `distributor`=分销开通 / `free`=免费课自动（表 `user_course_benefit.source` 对应 1/2/3/4）
- 进度上报事件 `event`：`heartbeat`=5秒心跳 / `seek`=拖拽 / `pause`=暂停 / `exit`=退出 / `finish`=自然结束
- 详情页按钮 `button.type`：`learn`=继续学习 / `buy`=立即购买 / `open_class`=请先成为分销员（开班课非分销员） / `not_sale`=已下架

---

# 二、课程中心（展示域）

## 2.1 课程分类列表

- **GET** `/api/course/category/list` ｜ 公开
- 请求参数：无
- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例 |
  |---|---|---|---|
  | `list` | `array` | 分类数组（仅返回 `status=1` 且 `is_show=1` 且未删除） | — |
  | `list[].id` | `int` | 分类ID | `1` |
  | `list[].name` | `string` | 分类名称 | `"电商运营"` |
  | `list[].icon` | `image` | 分类图标（OSS相对路径） | `{ "path": "...", "url": "https://..." }` |
  | `list[].is_show` | `bool` | 前台展示开关（0隐藏/1展示） | `1` |

```json
{ "list": [ { "id": 1, "name": "电商运营", "icon": { "path": "...", "url": "https://..." }, "is_show": 1 } ] }
```

## 2.2 课程列表

- **GET** `/api/course/list` ｜ 公开（返回学习状态需登录，未登录一律返回未开始）
- 请求参数：

  | 参数 | 类型 | 必填 | 说明 | 示例 |
  |---|---|---|---|---|
  | `page` | `int` | 否 | 页码，默认1 | `1` |
  | `limit` | `int` | 否 | 每页条数，默认10，上限50 | `10` |
  | `category_id` | `int` | 否 | 分类筛选，0/空=全部 | `1` |
  | `keyword` | `string` | 否 | 课程名称模糊匹配（`LIKE %keyword%`） | `"抖音"` |
  | `sort` | `string` | 否 | 排序枚举，默认 `latest`（见 §1.4） | `learning` |

- 说明：自动过滤下架/删除课程与开班课（开班课仅可在第七章接口查询）
- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例/枚举 |
  |---|---|---|---|
  | `list` | `array` | 课程数组 | — |
  | `list[].id` | `int` | 课程ID | `1` |
  | `list[].title` | `string` | 课程标题 | `"7天玩转抖音电商"` |
  | `list[].type` | `string` | 课程类型 | `free`/`paid`/`open_class` |
  | `list[].type_name` | `string` | 类型中文名 | `"付费"` |
  | `list[].category_id` | `int` | 分类ID（0=未分类） | `1` |
  | `list[].category_name` | `string` | 分类名称（取自 `course_category.name`；未分类为空串） | `"电商运营"` |
  | `list[].lesson_count` | `int` | 课时总数（统计该课程未删除 course_video 数，一个视频即一个课时） | `5` |
  | `list[].learned_lessons` | `int` | 已学课时数（当前用户已完成 course_video 数，未登录为 0） | `2` |
  | `list[].cover_image` | `image` | 课程封面 | `{ "path": "...", "url": "https://..." }` |
  | `list[].price` | `decimal` | 售价（`type=paid` 时有效，免费课为 `"0.00"`） | `"69.00"` |
  | `list[].is_free` | `bool` | 是否免费（`type='free'` 时为1） | `0` |
  | `list[].view_count` | `int` | 学习人数（去重） | `1234` |
  | `list[].comment_count` | `int` | 评论数（审核通过总数） | `56` |
  | `list[].favorite_count` | `int` | 收藏数 | `89` |
  | `list[].duration` | `int` | 课程总时长（秒） | `7200` |
  | `list[].learning_status` | `int` | 当前用户学习状态（未登录恒为0） | `0/1/2` |
  | `list[].progress` | `int` | 学习进度百分比（0~100，未登录恒为0） | `45` |
  | `total` | `int` | 总记录数 | `20` |
  | `per_page` | `int` | 每页条数 | `10` |
  | `current_page` | `int` | 当前页 | `1` |
  | `last_page` | `int` | 最后一页 | `2` |

```json
{
  "list": [ {
    "id": 1, "title": "7天玩转抖音电商", "type": "paid", "type_name": "付费",
    "category_id": 1, "category_name": "电商运营", "lesson_count": 5, "learned_lessons": 2,
    "cover_image": { "path": "...", "url": "https://..." },
    "price": "69.00", "is_free": 0,
    "view_count": 1234, "comment_count": 56, "favorite_count": 89, "duration": 7200,
    "learning_status": 1, "progress": 45
  } ],
  "total": 20, "per_page": 10, "current_page": 1, "last_page": 2
}
```

## 2.3 课程详情

- **GET** `/api/course/detail` ｜ 公开（含购买权限态需登录）
- 请求参数：

  | 参数 | 类型 | 必填 | 说明 | 示例 |
  |---|---|---|---|---|
  | `id` | `int` | 是 | 课程ID | `1` |

- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例/枚举 |
  |---|---|---|---|
  | `id` | `int` | 课程ID | `1` |
  | `title` | `string` | 课程标题 | `"7天玩转抖音电商"` |
  | `type` | `string` | 课程类型 | `free`/`paid`/`open_class` |
  | `type_name` | `string` | 类型中文名 | `"付费"` |
  | `category_id` | `int` | 分类ID（0=未分类） | `1` |
  | `category_name` | `string` | 分类名称（取自 `course_category.name`；未分类为空串） | `"电商运营"` |
  | `lesson_count` | `int` | 课时总数（统计该课程未删除 course_video 数，一个视频即一个课时） | `5` |
  | `learned_lessons` | `int` | 已学课时数（当前用户已完成 course_video 数，未登录为 0） | `2` |
  | `cover_image` | `image` | 课程封面 | `{ "path": "...", "url": "https://..." }` |
  | `intro` | `string` | 课程简介（富文本HTML） | `"<p>...</p>"` |
  | `price` | `decimal` | 售价 | `"69.00"` |
  | `view_count` | `int` | 学习人数（去重） | `1234` |
  | `comment_count` | `int` | 评论数（审核通过总数，与 `comments.count` 同源） | `12` |
  | `favorite_count` | `int` | 收藏数 | `89` |
  | `duration` | `int` | 课程总时长（秒） | `7200` |
  | `points` | `int` | 完课奖励积分（0=不发） | `100` |
  | `related_goods` | `array` | 关联商品数组（由 `related_goods_ids` JSON 解析 + 商品服务实时获取） | — |
  | `related_goods[].id` | `int` | 商品ID | `8` |
  | `related_goods[].title` | `string` | 商品标题 | `"直播补光灯"` |
  | `related_goods[].image` | `image` | 商品图片 | `{ "path":"...", "url":"..." }` |
  | `related_goods[].price` | `decimal` | 商品价格 | `"89.00"` |
  | `chapters` | `array` | 章节树 | — |
  | `chapters[].id` | `int` | 章节ID | `11` |
  | `chapters[].title` | `string` | 章节标题 | `"第一章 基础认知"` |
  | `chapters[].is_trial` | `bool` | （**废弃字段，恒 0**）历史"试看章节标记"，本期试看统一按视频配置，以 `chapters[].videos[].trial_seconds` / `is_trial` 为准 | `0` |
  | `chapters[].videos` | `array` | 章节下视频数组 | — |
  | `chapters[].videos[].id` | `int` | 视频ID | `101` |
  | `chapters[].videos[].title` | `string` | 视频标题 | `"1-1 平台规则"` |
  | `chapters[].videos[].cover_image` | `image` | 视频封面（转码完成后由 VOD 首帧自动截帧生成并转存自有 OSS；未生成/生成中/失败时为空对象 `{ "path": "", "url": "" }`，客户端按无封面兜底展示） | `{ "path": "course_cover/xxx.jpg", "url": "https://cdn.example.com/course_cover/xxx.jpg" }` |
  | `chapters[].videos[].duration` | `int` | 视频时长（秒） | `633` |
  | `chapters[].videos[].trial_seconds` | `int` | 该视频试看时长（秒）。`0`=继承课程级配置（课程 `trial_mode=''` 则不可试看；`='second'` 用课程 `trial_value`）；`>0`=该视频独立试看前 N 秒（覆盖课程级） | `300` |
  | `chapters[].videos[].is_trial` | `bool` | 该视频是否处于试看范围（派生：有效试看秒数 `>0` 时为 1） | `1` |
  | `chapters[].videos[].learned` | `bool` | 当前用户是否已学完该视频（`status=2`） | `1` |
  | `chapters[].videos[].learned_duration` | `int` | 当前用户在该视频的累计真实观看秒数（视频已学时长，未学为 0；取自 `user_video_progress.watched_duration`） | `420` |
  | `chapters[].videos[].progress` | `int` | 该视频学习进度百分比（0~100，`learned_duration/duration` 取整） | `66` |
  | `current_video` | `object` | 当前学习进度定位（正在学习的视频标识及其播放位置）；未登录/未学习时为 `null` | — |
  | `current_video.video_id` | `int` | 正在学习（推荐续播）的视频ID | `101` |
  | `current_video.chapter_id` | `int` | 该视频所属章节ID | `11` |
  | `current_video.position` | `int` | 该视频断点续播位置（秒，未学为 0） | `120` |
  | `permission` | `object` | 当前用户权限态（见下） | — |
  | `learning_status` | `int` | 当前用户学习状态 | `0/1/2` |
  | `progress` | `int` | 课程学习进度百分比（0~100） | `45` |
  | `comments` | `object` | 评论汇总（见下） | — |
  | `rank` | `int` | 本课程在课程排行榜（按学习人数降序）中的名次，未上榜为0 | `3` |
  | `is_favorite` | `bool` | 当前用户是否已收藏该课程（未登录恒为0） | `1` |

  `permission` 子对象：

  | 字段 | 类型 | 说明 | 示例/枚举 |
  |---|---|---|---|
  | `access` | `bool` | 是否可观看（已解锁/免费/试看范围内） | `true` |
  | `access_name` | `string` | 权限状态文案 | `"已解锁"` |
  | `purchased` | `bool` | 是否已购买 | `false` |
  | `redeemed` | `bool` | 是否已兑换 | `false` |
  | `is_distributor` | `bool` | 当前用户是否为分销员 | `false` |
  | `trial_enabled` | `bool` | 是否开启试看 | `true` |
  | `trial_mode` | `string` | 课程级试看模式（兜底；实际试看以视频 `trial_seconds` 为准） | `second`/`""` |
  | `trial_value` | `int` | 课程级默认试看秒数（仅 `trial_mode=second` 时，作为视频未单独设置 `trial_seconds` 的兜底） | `300` |
  | `button` | `object` | 主操作按钮（见下） | — |

  `permission.button` 子对象：

  | 字段 | 类型 | 说明 | 示例/枚举 |
  |---|---|---|---|
  | `type` | `string` | 按钮类型 | `learn`/`buy`/`open_class`/`not_sale` |
  | `text` | `string` | 按钮文案 | `"立即购买"` |
  | `price` | `decimal` | 按钮展示价格（购买时） | `"69.00"` |

  `comments` 子对象：

  | 字段 | 类型 | 说明 | 示例 |
  |---|---|---|---|
  | `count` | `int` | 审核通过的评论总数 | `12` |
  | `good_rate` | `int` | 好评率（评分≥4星占比，整数百分比0~100，无评论为0） | `92` |

- 说明：
  - `comments.count` = `course.comment_count`；`good_rate` 由 `course_comment` 聚合（score≥4 占比）。
  - `rank`：本课程在课程排行榜（§2.4）中的名次，未上榜为 0。
  - `is_favorite`：当前用户是否已收藏该课程（未登录恒为 0），由 `user_course_favorite` 有效收藏判定；与 §9.4 收藏状态判定接口同源。
  - `current_video` 推导：取该课程下 `user_video_progress.status=1`（学习中）且 `position` 最大（或 `update_time` 最新）的视频；若无学习中记录，取首个未完成（`status≠2`）视频（`position=0`）；全部完成则为 `null`。`position` 即该视频断点位置，供"继续学习/续播"使用。
  - `chapters[].videos[].cover_image`：视频封面由后台在**转码完成后自动截取 VOD 首帧**生成（转存自有 OSS 后按 CDN 域名下发），无需人工上传；生成前/生成中/失败时返回空对象（`path`、`url` 均为空串），客户端应做无封面兜底展示。
  - 试看判定：视频 `is_trial`/`trial_seconds` 优先；课程级 `trial_mode=second` 仅对未单独配置 `trial_seconds` 的视频兜底。已购/已兑换/免费课不受试看限制。

```json
{
  "id": 1, "title": "7天玩转抖音电商", "type": "paid", "type_name": "付费",
  "category_id": 1, "category_name": "电商运营", "lesson_count": 5, "learned_lessons": 2,
  "cover_image": { "path": "...", "url": "https://..." },
  "intro": "富文本HTML", "price": "69.00", "view_count": 1234,
  "comment_count": 12, "favorite_count": 89,
  "duration": 7200, "points": 100,
  "related_goods": [ { "id": 8, "title": "直播补光灯", "image": { "path":"...", "url":"..." }, "price": "89.00" } ],
  "chapters": [ {
    "id": 11, "title": "第一章 基础认知", "is_trial": 0,
    "videos": [ { "id": 101, "title": "1-1 平台规则",
                   "cover_image": { "path": "course_cover/xxx.jpg", "url": "https://cdn.example.com/course_cover/xxx.jpg" },
                   "duration": 633, "trial_seconds": 300, "is_trial": 1,
                   "learned": 1, "learned_duration": 420, "progress": 66 } ]
  } ],
  "current_video": { "video_id": 101, "chapter_id": 11, "position": 120 },
  "permission": {
    "access": true,
    "access_name": "已解锁",
    "purchased": false,
    "redeemed": false,
    "is_distributor": false,
    "trial_enabled": true, "trial_mode": "second", "trial_value": 300,
    "button": { "type": "buy", "text": "立即购买", "price": "69.00" }
  },
  "learning_status": 1, "progress": 45,
  "comments": { "count": 12, "good_rate": 92 },
  "rank": 3,
  "is_favorite": 1
}
```

## 2.4 课程排行榜

> 口径：仅统计上架课程，**排除开班课（OPEN_CLASS）**——开班课不公开，不进本榜（与 §2.2 课程列表口径一致）。

- **GET** `/api/course/ranking` ｜ 公开
- 请求参数：

  | 参数 | 类型 | 必填 | 说明 | 示例 |
  |---|---|---|---|---|
  | `limit` | `int` | 否 | 返回条数，默认10，最大100；无分页（固定返回前 N） | `10` |

- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例/枚举 |
  |---|---|---|---|
  | `list` | `array` | 课程排行数组（按 `view_count` 降序，同分按 `publish_time` 倒序） | — |
  | `list[].rank` | `int` | 名次（从1开始） | `1` |
  | `list[].id` | `int` | 课程ID | `1` |
  | `list[].title` | `string` | 课程标题 | `"7天玩转抖音电商"` |
  | `list[].type` | `string` | 课程类型 | `free`/`paid`/`open_class` |
  | `list[].type_name` | `string` | 类型中文名 | `"付费"` |
  | `list[].price` | `decimal` | 售价（`type=paid` 时有效；免费课为 `"0.00"`；字符串两位小数，口径同 §2.2 列表） | `"69.00"` |
  | `list[].category_name` | `string` | 分类名称（取自 `course_category.name`，未分类为空串） | `"电商运营"` |
  | `list[].lesson_count` | `int` | 课时总数（统计该课程未删除 course_video 数，一个视频即一个课时） | `5` |
  | `list[].cover_image` | `image` | 课程封面 | `{ "path":"...", "url":"..." }` |
  | `list[].view_count` | `int` | 学习人数（去重，即排名依据） | `1234` |
  | `list[].comment_count` | `int` | 评论数（审核通过总数） | `56` |
  | `list[].favorite_count` | `int` | 收藏数 | `89` |
  | `total` | `int` | 返回条数（≤limit，不足则全部） | `10` |

- 排序：按课程 `view_count`（学习人数，去重）降序；`view_count` 相同按 `publish_time` 倒序。
- 数据来源：用户开始学习某课程首次计 1 次，同一用户同一课程仅计 1 次（见 PRD §6.8）。

```json
{
  "list": [
    { "rank": 1, "id": 1, "title": "7天玩转抖音电商", "type": "paid", "type_name": "付费",
      "category_name": "电商运营", "price": "69.00", "lesson_count": 5, "cover_image": { "path":"...", "url":"..." },
      "view_count": 1234, "comment_count": 56, "favorite_count": 89 },
    { "rank": 2, "id": 3, "title": "新手开店指南", "type": "free", "type_name": "免费",
      "category_name": "开店入门", "price": "0.00", "lesson_count": 3, "cover_image": { "path":"...", "url":"..." },
      "view_count": 980, "comment_count": 21, "favorite_count": 40 }
  ],
  "total": 10
}
```

## 2.5 课程 Banner

- **GET** `/api/course/banner` ｜ 公开
- 请求参数：无
- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例 |
  |---|---|---|---|
  | `list` | `array` | 课程页轮播 Banner 数组（按 `sort` 倒序，仅返回启用项） | — |
  | `list[].id` | `int` | Banner ID | `1` |
  | `list[].image` | `image` | Banner 图片 | `{ "path":"...", "url":"https://..." }` |
  | `list[].title` | `string` | 标题/文案（可为空串） | `"新人专享 · 课程 5 折"` |
  | `list[].link_type` | `string` | 跳转类型：`course`=课程详情 / `category`=课程分类 / `url`=H5 外链 / `none`=纯展示不跳转 | `course` |
  | `list[].link_value` | `string` | 跳转目标值（`course`→课程ID；`category`→分类ID；`url`→完整链接；`none`→空串） | `"1"` |
  | `list[].sort` | `int` | 排序（值越大越靠前） | `10` |

- 数据来源：复用商城轮播图配置机制（以展示位置标识 `dis_site=course_home` 过滤，与首页轮播同源），本期**不新建课程专属 Banner 表**；后台在轮播图管理中按该位置维护课程 Banner。
- 说明：`link_type=course` 时点击进入课程详情（§2.3）；`link_type=none` 仅作展示不可点击；无配置返回 `{ "list": [] }`。

```json
{ "list": [ { "id": 1, "image": { "path":"...", "url":"https://..." },
              "title": "新人专享 · 课程 5 折", "link_type": "course", "link_value": "1", "sort": 10 } ] }
```

---

# 三、播放与学习（学习域）

## 3.1 获取播放信息（含试看/断点）

- **GET** `/api/course/play/info` ｜ 需登录
- 请求参数：

  | 参数 | 类型 | 必填 | 说明 | 示例 |
  |---|---|---|---|---|
  | `video_id` | `int` | 是 | 视频ID | `101` |

- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例/枚举 |
  |---|---|---|---|
  | `video_id` | `int` | 视频ID | `101` |
  | `course_id` | `int` | 课程ID | `1` |
  | `chapter_id` | `int` | 章节ID | `11` |
  | `title` | `string` | 视频标题 | `"1-1 平台规则"` |
  | `duration` | `int` | 视频时长（秒） | `633` |
  | `play_url` | `string` | 播放地址（**无权限时绝不返回**，见错误码） | `"https://vod.../play.m3u8"` |
  | `definition_list` | `array` | 清晰度列表（本期仅 1080p；多码率后续迭代） | — |
  | `definition_list[].name` | `string` | 清晰度名称 | `"1080p"` |
  | `definition_list[].url` | `string` | 该清晰度播放地址 | `"https://..."` |
  | `is_trial` | `bool` | 当前视频是否处于试看范围（有效试看秒数 `>0` 时为 1） | `0` |
  | `trial_limit` | `int` | 试看上限（秒，=有效试看秒数；0=无试看/不限） | `0` |
  | `trial_end` | `int` | 试看截止位置（秒，=有效试看秒数；0=无） | `0` |
  | `resume_position` | `int` | 断点续播位置（秒，取自 `user_video_progress.position`，未学为0） | `120` |
  | `next_video` | `object` | 下一集（无则为空对象） | — |
  | `next_video.id` | `int` | 下一视频ID | `102` |
  | `next_video.title` | `string` | 下一视频标题 | `"1-2 账号搭建"` |

- 试看秒数计算（有效试看秒数）：`video.trial_seconds > 0` → 取该视频独立试看秒数；否则 `course.trial_mode = 'second'` → 取课程级 `trial_value`；否则 0（不可试看）。已购/已兑换/免费课用户不受试看限制（`is_trial=0`、`trial_limit=0`）。
- 错误：`40101`（未购买且无试看权限，**绝不返回 play_url**）、`40102`/`40104`（开班课）、`40103`（课程/视频不存在或下架）。

```json
{
  "video_id": 101, "course_id": 1, "chapter_id": 11,
  "title": "1-1 平台规则", "duration": 633,
  "play_url": "https://vod.../play.m3u8",
  "definition_list": [ { "name": "1080p", "url": "https://..." } ],
  "is_trial": 0,
  "trial_limit": 0,
  "trial_end": 0,
  "resume_position": 120,
  "next_video": { "id": 102, "title": "1-2 账号搭建" }
}
```

## 3.2 播放进度上报

- **POST** `/api/course/progress/report` ｜ 需登录
- 请求参数：

  | 参数 | 类型 | 必填 | 说明 | 示例 |
  |---|---|---|---|---|
  | `video_id` | `int` | 是 | 视频ID | `101` |
  | `course_id` | `int` | 是 | 课程ID | `1` |
  | `position` | `int` | 否 | 当前播放位置（秒），断点续播用 | `120` |
  | `duration_delta` | `int` | 否 | 本次实际观看秒数（增量，含5秒心跳/拖拽后/暂停退出），默认0；服务端限幅（默认≤60秒/次） | `5` |
  | `event` | `string` | 否 | 上报事件，默认 `heartbeat` | `heartbeat`/`seek`/`pause`/`exit`/`finish` |
  | `is_finish` | `bool` | 否 | 是否自然结束，默认0 | `0`/`1` |

- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例/枚举 |
  |---|---|---|---|
  | `course_id` | `int` | 课程ID | `1` |
  | `learning_status` | `int` | 课程学习状态（完课置2） | `1` |
  | `course_progress` | `int` | 课程进度百分比（0~100） | `45` |
  | `completed` | `bool` | 本次是否触发完课（≥95%，或播放位置到达片尾：剩余 ≤min(5s, 时长×5%)） | `0` |
  | `points_granted` | `int` | 本次发放的完课积分（未发放为0，幂等不重复） | `0` |
  | `training_done` | `bool` | 是否触发开班课培训完成（分销员生效判定，决策②口径） | `0` |
  | `video_status` | `int` | 本次上报后**该视频**的状态：1=学习中、2=已完成 | `2` |
  | `video_completed` | `bool` | 本次上报后该视频是否已计为完成（等价 `video_status=2`；可直接用于打勾/自动下一集，不受课程级判定影响） | `1` |
  | `course_completed` | `bool` | **课程当前**是否已完成（提交后回读，幂等、只升不降；并发上报时先提交的那条也会据此返回已完成） | `0` |
  | `learned_lessons` | `int` | 课程级已完成课时数（口径同课程详情 `learned_lessons`） | `3` |

- 服务端规则：`duration_delta` 限幅校验（防刷）；**视频完课由三条通道任一触发**：① `finish` 事件（`is_finish=1` / `event=finish`）；② 观看量 ≥ 时长 × 0.95；③ 播放位置到达片尾（剩余秒数 ≤ `min(5, 时长×5%)`，**只看位置、不校验已观看时长**）。
- 并发保护：同一 `(uid, course_id)` 的进度上报**串行化**（Redis 锁，等待上限 2 秒、超时降级放行）；并发上报（如「上一节 exit/finish」与「下一节首帧心跳」同时到达）不会互踩（首报间隙锁死锁、完课判定快照互不可见），且 **`learning_status`/`course_completed` 以提交后回读为准**，最后返回的响应一定与库内一致。
- 课程级完课：须课程内**全部有效视频**完成 且 用户有有效权益 → 积分发放（幂等）+ 开班课判定；试看/无权益用户仅保留进度，不触发完课与积分。
- 写入：`user_video_progress`（`position` 取 max 防回退、`watched_duration` 增量累加（片尾通道完成时对齐为视频时长）、`last_position` 实时、`status`/`finish_time` 按完课判定）与 `user_course_progress`（课程级 `learned_duration`/`status`/`finish_time`）同事务更新。
- 派生展示（不落库，读取时实时统计）：`user_course_progress` 表内**没有** `learned_lessons` / `finished_videos` 列（实际列为 `id/uid/course_id/learned_duration/status/finish_time/create_time/update_time/del_time`）；**课程级已完成课时数 `learned_lessons`** 为响应字段，按 `user_video_progress` 中该用户该课程 `status=2` 的已完成视频数实时统计；**视频级 `learned_duration`** 同为响应字段（对应列 `user_video_progress.watched_duration`）。二者均由本接口写入的数据派生，供详情页"视频已学时长"与"正在学习的视频"展示。

```json
{
  "course_id": 1, "learning_status": 1, "course_progress": 45,
  "completed": 0,
  "points_granted": 0,
  "training_done": 0,
  "video_status": 2, "video_completed": 1,
  "course_completed": 0, "learned_lessons": 3
}
```

## 3.3 我的课程

> 我的课程聚合"试看/购买/兑换/免费"四种获得途径下当前用户的全部课程，按学习状态分桶展示（**不含开班课 OPEN_CLASS**——其获取途径为分销员资格，不属于这四类，故不进入本列表，也不计入 `total_duration` 学习时长统计）；权益券（兑换码）列表查询用户持有的礼包兑换码。

### 3.3.1 课程列表（按状态分桶）

- **GET** `/api/course/learn/overview` ｜ 需登录
- 请求参数：

  | 参数 | 类型 | 必填 | 说明 | 示例 |
  |---|---|---|---|---|
  | `status` | `int` | 否 | 学习状态筛选：0 待学习 / 1 学习中 / 2 已完成；不传返回全部（按状态分桶） | `1` |
  | `page` | `int` | 否 | 页码，默认1 | `1` |
  | `limit` | `int` | 否 | 每页条数，默认10，上限50 | `10` |

- 业务规则：列表 = 用户权益（`user_course_benefit` 且 `status=1`）+ 试看/学习流水（`user_course_progress` 存在）的并集，按 `learning_status`（0/1/2）分桶；试看课程以学习流水判定，免费课访问自动落权益（`source=free`）一并归入。
- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例 |
  |---|---|---|---|
  | `stats` | `object` | 状态汇总 | — |
  | `stats.pending_count` | `int` | 待学习课程数（status=0） | `5` |
  | `stats.learning_count` | `int` | 学习中课程数（status=1） | `7` |
  | `stats.finished_count` | `int` | 已完成课程数（status=2） | `3` |
  | `stats.total_duration` | `int` | 累计真实观看时长（秒，聚合 `watched_duration`） | `36000` |
  | `stats.total_points` | `int` | 累计获得学习积分（聚合 `course_points_log`） | `230` |
  | `list` | `array` | 课程数组（按 `learning_status` 升序分桶；传 `status` 时仅返回该桶；不传返回全部） | — |
  | `list[].course_id` | `int` | 课程ID | `1` |
  | `list[].title` | `string` | 课程标题 | `"7天玩转抖音电商"` |
  | `list[].category_id` | `int` | 课程分类ID | `2` |
  | `list[].category_name` | `string` | 课程分类名称（由 `course.category_id` 关联 `course_category.name` 获取） | `"运营干货"` |
  | `list[].lesson_count` | `int` | 课时总数（统计该课程未删除 course_video 数，一个视频即一个课时） | `8` |
  | `list[].cover_image` | `image` | 课程封面 | `{ "path":"...","url":"..." }` |
  | `list[].type` | `string` | 课程类型 | `free`/`paid`/`open_class` |
  | `list[].type_name` | `string` | 类型中文名 | `"付费"` |
  | `list[].is_free` | `bool` | 是否免费 | `0` |
  | `list[].price` | `decimal` | 售价（`type=paid` 时有效） | `"69.00"` |
  | `list[].learning_status` | `int` | 学习状态 0/1/2 | `1` |
  | `list[].progress` | `int` | 学习进度百分比（0~100） | `60` |
  | `list[].duration` | `int` | 课程总时长（秒） | `7200` |
  | `list[].learned_lessons` | `int` | 已学课时数（当前用户已完成 course_video 数，未学为 0） | `3` |
  | `list[].last_study_time` | `bigint` | 最近学习时间（毫秒） | `1739000000000` |
  | `list[].expire` | `int` | 有效期（毫秒，0=永久有效） | `0` |
  | `list[].source` | `string` | 获得方式 | `trial`/`buy`/`redeem`/`free` |
  | `list[].source_name` | `string` | 获得方式中文名 | `"试看"`/`"单独购买"`/`"兑换"`/`"免费"` |
  | `total` / `per_page` / `current_page` / `last_page` | `int` | 分页信息 | `15`/`10`/`1`/`2` |

- 说明：`source=trial` 表示仅试看获得（无正式权益）；`buy`/`redeem`/`free` 对应 `user_course_benefit.source` 1/2/4；`learning_status` 来自 `user_course_progress.status`（试看亦产生进度）。列表仅返回课程卡片所需字段。点击可进入课程详情/续播（seek 到上次位置）。

```json
{
  "stats": { "pending_count": 5, "learning_count": 7, "finished_count": 3, "total_duration": 36000, "total_points": 230 },
  "list": [ { "course_id": 1, "title": "7天玩转抖音电商", "category_id": 2, "category_name": "运营干货", "lesson_count": 8, "cover_image": { "path":"...","url":"..." },
             "type": "paid", "type_name": "付费", "is_free": 0, "price": "69.00",
             "learning_status": 1, "progress": 60, "duration": 7200, "learned_lessons": 3,
             "last_study_time": 1739000000000, "expire": 0, "source": "buy", "source_name": "单独购买" } ],
  "total": 15, "per_page": 10, "current_page": 1, "last_page": 2
}
```

- 说明补充：`learned_lessons`/`lesson_count` 用于课程卡片"已学 3/8"展示（`learned_lessons` = 当前用户已完成 course_video 数；`lesson_count` = 该课程未删除 course_video 总数，一个视频即一个课时）；未产生进度时 `learned_lessons` 为 `0`。`category_name` 由 `course.category_id` 关联 `course_category.name` 获取，课时口径与 §2.2 课程列表一致。

### 3.3.2 权益券列表

- **GET** `/api/course/voucher/list` ｜ 需登录
- 请求参数：

  | 参数 | 类型 | 必填 | 说明 | 示例 |
  |---|---|---|---|---|
  | `status` | `int` | 否 | 券状态筛选：0 有效 / 1 已使用 / 2 已作废；不传返回全部 | `0` |
  | `page` | `int` | 否 | 页码，默认1 | `1` |
  | `limit` | `int` | 否 | 每页条数，默认10，上限50 | `10` |

- 业务规则：查询当前用户持有的权益券（兑换码），数据源为礼包生成的兑换码表 `mall_order_virtual_code`（该表**无 uid 字段**，归属经 `order_id` 关联 `mall_order.uid=?` 过滤）；返回券码、状态、关联商品（`goods_id`/`goods_name`）、关联课程包（课程包类券核销后开通课程，`package_id`/`package_name`/`course_count` 由关联订单商品解析）、获得时间、核销时间。
- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例 |
  |---|---|---|---|
  | `list` | `array` | 权益券数组 | — |
  | `list[].id` | `int` | 兑换码记录ID | `1001` |
  | `list[].code` | `string` | 兑换码 | `"882301234567"` |
  | `list[].status` | `int` | 状态 0有效/1已使用/2已作废 | `0` |
  | `list[].goods_id` | `int` | 关联虚拟商品（权益卡/礼包）ID | `300` |
  | `list[].goods_name` | `string` | 关联商品名称 | `"超级权益礼包"` |
  | `list[].package_id` | `int` | 关联课程包ID（课程包类券） | `5` |
  | `list[].package_name` | `string` | 课程包名称（课程包类券） | `"抖音运营全能课包"` |
  | `list[].course_count` | `int` | 课程包含课程数（课程包类券） | `12` |
  | `list[].create_time` | `bigint` | 获得时间（毫秒） | `1737000000000` |
  | `list[].used_time` | `bigint` | 核销时间（毫秒，0=未核销） | `0` |
  | `total` / `per_page` / `current_page` / `last_page` | `int` | 分页信息 | `3`/`10`/`1`/`1` |

- 说明：权益券与"我的课程"联动——课程包类券核销（`mall_order_virtual_code.status=1` 且对应课程包已开通）后，包内课程归入"我的课程"列表（§3.3.1）；未核销券可前往"权益激活"页输入码开通（PRD §6.5）。

```json
{
  "list": [ { "id": 1001, "code": "882301234567", "status": 0, "goods_id": 300, "goods_name": "超级权益礼包",
             "package_id": 5, "package_name": "抖音运营全能课包", "course_count": 12, "create_time": 1737000000000, "used_time": 0 } ],
  "total": 3, "per_page": 10, "current_page": 1, "last_page": 1
}
```

### 3.3.3 权益券数量

- **GET** `/api/course/voucher/count` ｜ 需登录
- 请求参数：无
- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例 |
  |---|---|---|---|
  | `valid_count` | `int` | 有效券数量（`status=0`） | `3` |
  | `used_count` | `int` | 已使用券数量（`status=1`） | `2` |
  | `invalid_count` | `int` | 已作废券数量（`status=2`） | `0` |
  | `total` | `int` | 券总数（= 三项之和） | `5` |

- 业务规则：数据源同 §3.3.2（表 `mall_order_virtual_code`，经 `order_id` 关联 `mall_order.uid=?` 统计）；用于"我的课程/权益激活"页角标展示用户持有的有效券数量。
- 说明：仅统计当前用户持有的券；无券时各项均为 `0`。

```json
{ "valid_count": 3, "used_count": 2, "invalid_count": 0, "total": 5 }
```

## 3.4 他们也在学（全站动态）

> 口径：**分页**返回全站最近学习记录（**按用户去重，每人只保留最新一条进度**）；**排除开班课（OPEN_CLASS）**——开班课学习动态不对外展示，`total`（全站学习人数去重）同样排除开班课。

- **GET** `/api/course/learn/peers` ｜ 公开（昵称已脱敏）
- 请求参数：

  | 参数 | 类型 | 必填 | 说明 | 示例 |
  |---|---|---|---|---|
  | `page` | `int` | 否 | 页码，默认1 | `1` |
  | `limit` | `int` | 否 | 每页条数，默认10 | `10` |

- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例 |
  |---|---|---|---|
  | `list` | `array` | 动态数组（按学习时间倒序分页；按用户去重，每人仅一条最新记录；无记录为空数组） | — |
  | `list[].uid` | `int` | 用户ID | `23` |
  | `list[].nickname` | `string` | 脱敏昵称（如"张**"） | `"张**"` |
  | `list[].avatar` | `image` | 用户头像 | `{ "path":"...","url":"..." }` |
  | `list[].course_title` | `string` | 正在学习的课程标题 | `"7天玩转抖音电商"` |
  | `list[].time_text` | `string` | 相对时间文案（客户端亦可按 `report_time` 自行计算） | `"5分钟前在学"` |
  | `total` | `int` | 记录总数：全站学习人数去重总数（与列表同为按用户去重口径，**不受分页限制**；用于"99+人"展示与翻页判断） | `128` |

- 规则：按用户去重（每人只保留最新一条学习记录）、按学习时间倒序**分页**返回；`page` 从 1 开始，`limit` 默认 10；无记录返回 `{ "list": [], "total": 0 }`。
- `total` 计算：全站产生学习记录的用户去重总数（**不受分页限制**）；前端展示规则：`total >= 100` 显示 `"99+人"`，否则显示 `"{total}人"`；也可按 `total` 与 `page/limit` 计算是否还有下一页（已返回条数 < `total` 即有下一页）。

```json
{ "list": [ { "uid": 23, "nickname": "张**", "avatar": { "path":"...","url":"..." },
               "course_title": "7天玩转抖音电商", "time_text": "5分钟前在学" } ],
  "total": 128 }
```

## 3.5 学习积分明细

- **GET** `/api/course/points/list` ｜ 需登录
- 请求参数：

  | 参数 | 类型 | 必填 | 说明 | 示例 |
  |---|---|---|---|---|
  | `page` | `int` | 否 | 页码，默认1 | `1` |
  | `limit` | `int` | 否 | 每页条数，默认10，上限50 | `10` |

- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例 |
  |---|---|---|---|
  | `list` | `array` | 积分明细数组（按 `create_time` 倒序） | — |
  | `list[].id` | `int` | 明细ID | `1` |
  | `list[].course_id` | `int` | 课程ID | `2` |
  | `list[].course_title` | `string` | 课程标题 | `"客服话术"` |
  | `list[].points` | `int` | 发放积分数 | `100` |
  | `list[].create_time` | `bigint` | 发放时间（毫秒） | `1738000000000` |
  | `total` | `int` | 总记录数 | `20` |

```json
{ "list": [ { "id": 1, "course_id": 2, "course_title": "客服话术", "points": 100, "create_time": 1738000000000 } ],
  "total": 20 }
```

## 3.6 浏览记录

- **GET** `/api/course/browse/list` ｜ 需登录
- 请求参数：

  | 参数 | 类型 | 必填 | 说明 | 示例 |
  |---|---|---|---|---|
  | `page` | `int` | 否 | 页码，默认1 | `1` |
  | `limit` | `int` | 否 | 每页条数，默认10，上限50 | `10` |

- 业务规则：返回当前用户浏览过的课程（按 `browse_time` 倒序）；同一课程仅保留**最近一次**浏览（表 `user_course_browse` 按 `(uid,course_id)` 唯一）；仅返回在售课程（`status=1 AND del_time IS NULL`），已下架/删除课程不在列表展示。
- 记录时机：用户访问课程详情（§2.3）时由服务端自动写入/更新浏览记录（`browse_time=now`），**无需前端单独上报**；删除浏览记录为软删除，与学习进度、收藏互不影响。
- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例 |
  |---|---|---|---|
  | `list` | `array` | 浏览课程数组 | — |
  | `list[].course_id` | `int` | 课程ID | `1` |
  | `list[].title` | `string` | 课程标题 | `"7天玩转抖音电商"` |
  | `list[].cover_image` | `image` | 课程封面 | `{ "path":"...","url":"..." }` |
  | `list[].type` | `string` | 课程类型 | `free`/`paid`/`open_class` |
  | `list[].type_name` | `string` | 类型中文名 | `"付费"` |
  | `list[].category_name` | `string` | 分类名称 | `"电商运营"` |
  | `list[].lesson_count` | `int` | 课时总数（统计该课程未删除 course_video 数，一个视频即一个课时） | `5` |
  | `list[].learned_lessons` | `int` | 已学课时数（当前用户已完成 course_video 数） | `2` |
  | `list[].is_free` | `bool` | 是否免费 | `0` |
  | `list[].price` | `decimal` | 售价（`type=paid` 时有效） | `"69.00"` |
  | `list[].duration` | `int` | 课程总时长（秒） | `7200` |
  | `list[].learning_status` | `int` | 当前用户学习状态（0/1/2） | `1` |
  | `list[].progress` | `int` | 学习进度百分比（0~100） | `45` |
  | `list[].browse_time` | `bigint` | 最近浏览时间（毫秒） | `1789000000000` |
  | `total` / `per_page` / `current_page` / `last_page` | `int` | 分页信息 | `6`/`10`/`1`/`1` |

- 说明：列表项卡片字段与课程列表（§2.2）口径一致；点击可进入课程详情（§2.3）。

```json
{
  "list": [ { "course_id": 1, "title": "7天玩转抖音电商", "cover_image": { "path":"...","url":"..." },
             "type": "paid", "type_name": "付费", "category_name": "电商运营", "lesson_count": 5, "learned_lessons": 2,
             "is_free": 0, "price": "69.00", "duration": 7200, "learning_status": 1, "progress": 45,
             "browse_time": 1789000000000 } ],
  "total": 6, "per_page": 10, "current_page": 1, "last_page": 1
}
```

---

# 四、课程购买（交易域）

## 4.1 创建课程订单

- **POST** `/api/course/order/create` ｜ 需登录
- 请求参数：

  | 参数 | 类型 | 必填 | 说明 | 示例 |
  |---|---|---|---|---|
  | `course_id` | `int` | 是 | 课程ID（须 `type=paid` 且在售） | `1` |

- 业务规则：
  - 课程在售校验；已购买/已兑换/已开通权益 → `40201`"您已购买该课程"；
  - **防重复购买（同课程仅允许一张进行中订单）**：若已有未过期待支付订单，则**复用该订单**（返回同一 `order_sn`，支付截止时间顺延 30 分钟，`reused=1`）；旧待支付订单已过期时自动关闭后新建；
  - 校验与建单在「用户行锁 + 事务」内执行，并发下单不会产生多张待支付订单；
  - 同课程已有已支付订单（权益被回收等异常态）→ `40201`"您已购买该课程，如未开通权益请联系客服"。
- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例/枚举 |
  |---|---|---|---|
  | `order_sn` | `string` | 订单编号（C+日期+序列，唯一；复用时为原订单号） | `"C20260915121600012345"` |
  | `course_id` | `int` | 课程ID | `1` |
  | `course_title` | `string` | 课程标题快照 | `"7天玩转抖音电商"` |
  | `amount` | `decimal` | 订单金额 | `"69.00"` |
  | `status` | `int` | 订单状态（创建/复用时恒为0待支付） | `0` |
  | `expire_at` | `bigint` | 支付截止时间（毫秒，30 分钟有效；复用时会顺延） | `1789000000000` |
  | `payment_type` | `string` | 支付模块标识，固定 `course` | `"course"` |
  | `reused` | `int` | 是否复用已有待支付订单【1=复用、0=新建】 | `1` |

```json
{ "order_sn": "C20260915121600012345", "course_id": 1, "course_title": "7天玩转抖音电商",
  "amount": "69.00", "status": 0, "expire_at": 1789000000000,
  "payment_type": "course", "reused": 1 }
```

## 4.2 发起支付（复用统一支付）

- **POST** `/api/course/order/pay` ｜ 需登录
- 请求参数：

  | 参数 | 类型 | 必填 | 说明 | 示例 |
  |---|---|---|---|---|
  | `order_sn` | `string` | 是 | 订单编号 | `"C2026..."` |
  | `payment` | `int`/`string` | 是 | 支付方式（复用商城支付参数约定，如 `100`=微信/`101`=支付宝） | `100` |
  | `payment_type` | `string` | 是 | 新模块标识，固定值 `course` | `"course"` |

- 说明：内部走 `PayService.getPayment` + `CourseBusiness`；返回支付参数（与商城支付相同结构，参考 `POST /api/mall/order/payment` 现状）
- **防重复购买（第二道）**：发起支付前校验「订单归属 + 有效权益 + 同课程其他已支付订单」，命中即拦截（`40201`），不会进入扣款；
  统一支付入口 `POST /api/pay/payment`、`POST /api/pay/submit`（`payment_type=course`）同样执行上述校验。
- 响应 `data`：支付拉起参数对象（透传统一支付 SDK，结构同商城支付下单接口，如 `pay_type`/`prepay_id`/`nonce_str`/`sign`/`timestamp` 等，以支付 SDK 为准）；不在此重复定义
- 错误：`40203`（已支付）、`40204`（已关闭/已取消）、`40206`（无权操作该订单）、`40208`（订单已过期，请重新下单）、`40201`（您已购买该课程，请勿重复支付）、`40210`（支付凭据审核中，请等待审核结果）
- **线下扫码/汇款（微信扫码 106、支付宝扫码 107、对公转账 103、银行卡汇款 104）**：`POST /api/pay/submit` 响应 `data.identifier`（识别码）用于「上传支付凭据」`POST /api/pay/voucher`（参数 `order_sn`、`payment_type=course`、`identifier`、`voucher`）；提交后支付记录转「审核中」，课程订单仍为 `status=0`（待支付）并返回 `is_auditing=1`，由后台人工审核通过后自动开通权益；审核期间再次发起支付/取消订单返回 `40210`。
- **审核失败（支付记录 `status=5`）**：订单仍为 `status=0`（可再次支付），接口返回 `display_status=11`、`audit_status=2`、`audit_reason`（后台驳回意见）。
  用户应**重新发起支付**（可再次选择扫码支付，生成**新的支付记录与新的识别码**）；**不支持**同一支付记录重传凭据——
  对已审核失败的记录调用 `POST /api/pay/voucher` 返回「该支付记录已审核失败，请重新发起支付」（与商城口径一致）。
- **已发起线下支付、尚未上传凭据**：`display_status=12`、`continue_upload_voucher=1`，`voucher_paycode` 即 `POST /api/pay/voucher` 的 `identifier`（按此上传即可，不必再发起支付）。
- 后台驳回支付凭据时会顺延订单 `close_time`（30 分钟待支付有效期），保证用户有时间重新支付/重新发起线下支付。
- **识别码稳定性 / 重复提交幂等（重要）**：线下渠道（103/104/106/107）的识别码按 **「订单 + 支付方式」幂等复用**——
  同一订单、同一支付方式重复调用 `POST /api/pay/submit` **不会新增支付记录，也不会更换识别码**（返回同一个 `identifier`），
  用户填进转账备注的识别码在待支付期间始终有效；
  只有**更换支付方式**（如 106 → 107）或**支付金额变化**（组合支付/分期阶段不同）时才生成新识别码，
  此时旧的待支付记录自动置为「取消支付(3)」，避免同一订单同时挂多条有效待支付记录；
  **凭据类线下支付（103/104/106/107）的待支付记录不设自动过期时间**（用户可先转账、稍后再回 App 上传凭据），
  仅因"切换支付方式 / 金额变化"失效；对已失效记录上传凭据返回「该支付记录已取消或已超时关闭，请重新发起支付」重新走一遍即可。
  非凭据类支付方式（线上支付等）的待支付记录按**商城订单倒计时**（`sysConfig(shop.cancel_time)`）由定时任务关闭为 `status=6`。

### 4.2.1 订单状态映射规则（列表与详情完全一致）

课程订单状态机只有 `status` 0/1/2/3，支付凭据的审核状态寄居在 `pay_record.status`。接口分三层返回：

| 层 | 字段 | 说明 |
|---|---|---|
| 原始业务状态 | `status` / `status_name` | 0待支付 / 1已支付 / 2已取消 / 3已关闭，**语义与取值不变**，列表筛选（§4.3 `status` 参数）与业务判断都用这组值 |
| 支付凭据审核态 | `audit_status` | 0=无线下审核记录、1=审核中、2=审核失败 |
| 展示态 | `display_status` / `display_status_name` | 前端**直接按此显示文案与样式**（单一来源，列表与详情共用同一计算逻辑） |

`display_status` 取值与优先级（高→低）：

| `display_status` | `display_status_name` | 判定条件 | 可执行操作 |
|---|---|---|---|
| 1 | 已支付 | `status=1` | 去学习 |
| 2 | 已取消 | `status=2` | 无 |
| 3 | 已关闭（超时未支付） | `status=3` | 无 |
| **11** | **审核失败** | `status=0` 且最新支付记录 `status=5` | 重新支付 + 查看 `audit_reason` |
| **10** | **支付凭据审核中** | `status=0` 且最新支付记录 `status=1` | 无（等待审核） |
| **12** | **待上传支付凭据** | `status=0` 且最新支付记录 `status=0` 且支付方式 ∈ {103,104,106,107} | 上传支付凭据（`continue_upload_voucher=1`） |
| 0 | 待支付 | 其他 | 去支付、取消订单 |

> 判定说明：状态由"最新一条支付记录"推导（`pay_record` 按 `id` 倒序取首条，排除取消支付）；取消/关闭/已支付优先于审核态，审核态优先于"待支付"（与商城 `buildOrderStatus` 同口径）。

## 4.3 课程订单列表

- **GET** `/api/course/order/list` ｜ 需登录
- 请求参数：

  | 参数 | 类型 | 必填 | 说明 | 示例 |
  |---|---|---|---|---|
  | `page` | `int` | 否 | 页码，默认1 | `1` |
  | `limit` | `int` | 否 | 每页条数，默认10，上限50 | `10` |
  | `status` | `int` | 否 | 订单状态筛选（0/1/2/3；不传=全部） | `1` |
  | `kind` | `string` | 否 | 视图类型，默认 `all` | `order`/`redeem`/`all` |

- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例/枚举 |
  |---|---|---|---|
  | `list` | `array` | 订单/兑换记录数组（按时间倒序） | — |
  | `list[].kind` | `string` | 订单类型：`order`=单独购买 / `redeem`=课程包兑换 | `redeem` |
  | `list[].order_sn` | `string` | 订单编号（兑换视图为兑换记录标识） | `"C2026..."` |
  | `list[].uid` | `int` | 用户ID | `10086` |
  | `list[].amount` | `decimal` | 订单金额（兑换视图为0.00） | `"69.00"` |
  | `list[].payment` | `string` | 支付方式文案（兑换视图为 `兑换`；按支付方式配置返回：微信支付/支付宝支付/余额/积分等，未知币种为 `其他支付`） | `"微信支付"` |
  | `list[].pay_time` | `bigint` | 支付/兑换时间（毫秒，0=未支付/兑换无） | `1789000000000` |
  | `list[].status` | `int` | 订单状态（兑换视图恒为1） | `1` |
  | `list[].status_name` | `string` | 原始状态中文名 | `"已支付"` |
  | `list[].display_status` | `int` | **展示状态**（前端按此显示文案与样式）：0待支付/1已支付/2已取消/3已关闭/10审核中/11审核失败/12待上传凭据，规则见 §4.2.1 | `1` |
  | `list[].display_status_name` | `string` | 展示状态文案（如 `审核失败`、`支付凭据审核中`、`待上传支付凭据`） | `"已支付"` |
  | `list[].audit_status` | `int` | 支付凭据审核态：0=无、1=审核中、2=审核失败 | `0` |
  | `list[].audit_status_name` | `string` | 审核态文案（`""` / `支付凭据审核中` / `审核失败`） | `""` |
  | `list[].audit_reason` | `string` | 审核失败原因（后台驳回意见，仅 `audit_status=2` 时非空） | `"打款金额与订单不符"` |
  | `list[].can_pay` | `int` | 是否可发起支付（1=可；审核中为 0） | `1` |
  | `list[].continue_upload_voucher` | `int` | 是否可继续上传支付凭据（1=已发起线下支付未上传凭据） | `0` |
  | `list[].voucher_paycode` | `string` | 待上传凭据的识别码（`continue_upload_voucher=1` 时有效，即 `api/pay/voucher` 的 `identifier`） | `""` |
  | `list[].is_auditing` | `int` | 兼容字段：`audit_status=1` 时为 1 | `0` |
  | `list[].create_time` | `bigint` | 创建时间（毫秒） | `1789000000000` |
  | `list[].course` | `object` / `array` | 课程数据载体（与 §4.4 一致）：`kind=order` 为单课程摘要对象；`kind=redeem` 为课程包内课程数组（字段见 §4.4 `course[].*`） | — |
  | `total` | `int` | 总记录数 | `5` |

```json
{ "list": [
    { "kind": "order", "order_sn": "C2026...", "uid": 10086, "amount": "69.00",
      "payment": "微信支付", "pay_time": 1789000000000, "status": 1, "status_name": "已支付",
      "create_time": 1789000000000,
      "course": { "id": 1, "title": "7天玩转抖音电商", "cover_image": { "path":"...", "url":"..." },
                   "type": "paid", "type_name": "付费", "is_free": 0, "price": "69.00", "duration": 7200,
                   "learning_status": 1, "progress": 45, "expire_at": 0 } },
    { "kind": "redeem", "order_sn": "R2026...882301234567", "uid": 10086, "amount": "0.00",
      "payment": "兑换", "pay_time": 1789000000000, "status": 1, "status_name": "已兑换",
      "create_time": 1789000000000,
      "course": [
        { "id": 1, "title": "7天玩转抖音电商", "cover_image": { "path":"...", "url":"..." },
          "type": "paid", "type_name": "付费", "is_free": 0, "price": "69.00", "duration": 7200,
          "learning_status": 1, "progress": 45, "benefit_status": 1, "expire_at": 0 },
        { "id": 2, "title": "客服话术实战", "cover_image": { "path":"...", "url":"..." },
          "type": "paid", "type_name": "付费", "is_free": 0, "price": "59.00", "duration": 5400,
          "learning_status": 0, "progress": 0, "benefit_status": 1, "expire_at": 0 }
      ] }
  ],
  "total": 5 }
```

## 4.4 课程订单详情

- **GET** `/api/course/order/detail` ｜ 需登录
- 请求参数：

  | 参数 | 类型 | 必填 | 说明 | 示例 |
  |---|---|---|---|---|
  | `order_sn` | `string` | 是 | 订单编号 | `"C2026..."` |

- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例 |
  |---|---|---|---|
  | `kind` | `string` | 订单类型：`order`=单独购买 / `redeem`=课程包兑换（决定下方主体结构） | `redeem` |
  | `order_sn` | `string` | 订单编号（兑换视图为兑换记录标识/兑换码） | `"R2026...882301234567"` |
  | `uid` | `int` | 用户ID | `10086` |
  | `amount` | `decimal` | 订单金额（兑换视图为 `0.00`） | `"0.00"` |
  | `payment` | `string` | 支付方式（兑换视图为 `兑换`；按支付方式配置返回：微信支付/支付宝支付/余额/积分等，未知币种为 `其他支付`） | `"兑换"` |
  | `pay_time` | `bigint` | 支付/兑换时间（毫秒，0=未支付） | `1789000000000` |
  | `status` | `int` | 订单状态（兑换视图恒为1） | `1` |
  | `status_name` | `string` | 原始状态中文名 | `"已兑换"` |
  | `display_status` | `int` | **展示状态**（前端按此显示文案与样式）：0待支付/1已支付/2已取消/3已关闭/10审核中/11审核失败/12待上传凭据，规则见 §4.2.1 | `1` |
  | `display_status_name` | `string` | 展示状态文案 | `"已支付"` |
  | `audit_status` | `int` | 支付凭据审核态：0=无、1=审核中、2=审核失败 | `0` |
  | `audit_status_name` | `string` | 审核态文案（`""` / `支付凭据审核中` / `审核失败`） | `""` |
  | `audit_reason` | `string` | 审核失败原因（后台驳回意见，仅 `audit_status=2` 时非空） | `""` |
  | `can_pay` | `int` | 是否可发起支付（1=可；审核中为 0） | `1` |
  | `continue_upload_voucher` | `int` | 是否可继续上传支付凭据（1=已发起线下支付未上传凭据） | `0` |
  | `voucher_paycode` | `string` | 待上传凭据的识别码（`continue_upload_voucher=1` 时有效） | `""` |
  | `is_auditing` | `int` | 兼容字段：`audit_status=1` 时为 1 | `0` |
  | `pay_info` | `array` | **支付记录明细**（`id` 倒序，最新在前）：每条含 `paycode`（识别码）、`payment`/`payment_name`（支付方式）、`status`/`status_name`（1待审核/2已支付/3取消/4退款中/5审核失败）、`amount`、`about`（审核意见）、`voucher`（已上传凭据图片 URL）、`create_time`。**口径与商城一致：不返回 `status=0`（待支付）的未完成会话记录**（识别码改由 `continue_upload_voucher`/`voucher_paycode` 提供），审核失败的历史记录仍在此留痕 | — |
  | `create_time` | `bigint` | 创建时间（毫秒） | `1789000000000` |
  | `course` | `object` / `array` | **课程数据载体（购买与兑换复用同一字段）**：`kind=order` 时为**单课程摘要对象**（字段同 §2.2：`id`/`title`/`cover_image`/`type`/`type_name`/`is_free`/`price`/`duration`/`learning_status`/`progress`/`expire_at`）；`kind=redeem` 时为**课程包内课程列表（数组）**，每个元素为课程摘要对象（字段同购买订单 `course`，并额外含 `benefit_status` 权益状态）。兑换订单不再返回课程包元信息 | — |
  | `course[].id` | `int` | 课程ID（兑换视图 `course` 为数组，元素同此字段组） | `1` |
  | `course[].title` | `string` | 课程名称 | `"7天玩转抖音电商"` |
  | `course[].cover_image` | `image` | 课程封面 | `{ "path":"...", "url":"..." }` |
  | `course[].type` | `string` | 课程类型 | `free`/`paid`/`open_class` |
  | `course[].type_name` | `string` | 类型中文名 | `"付费"` |
  | `course[].is_free` | `int` | 是否免费 1是/0否 | `0` |
  | `course[].price` | `decimal` | 课程价格（兑换课程为 `0.00`） | `"69.00"` |
  | `course[].duration` | `int` | 课程总时长（秒） | `7200` |
  | `course[].learning_status` | `int` | 学习状态 0未开始/1学习中/2已完成 | `1` |
  | `course[].progress` | `int` | 学习进度百分比（0~100） | `45` |
  | `course[].benefit_status` | `int` | 权益状态 1有效/0失效（仅兑换课程，开班课回收用） | `1` |
  | `course[].expire_at` | `bigint` | 课程有效期到期时间（毫秒，0=永久有效） | `0` |

- 层级关系说明：
  - 当 `kind=order`：响应 `course` 为**单课程摘要对象**（字段同 §2.2），无课程包信息。
  - 当 `kind=redeem`：响应**不再返回课程包元信息（无 `package` 字段）**，仅通过 `course` 数组返回课程包内的课程列表；`course` 为数组，每个元素为课程摘要对象（字段同购买订单 `course`，即 `id`/`title`/`cover_image`/`type`/`type_name`/`is_free`/`price`/`duration`/`learning_status`/`progress`/`expire_at`，兑换课程额外含 `benefit_status`），与购买订单复用同一 `course` 字段，前端无需区分包裹结构。
  - 课程包与课程为一对多关系，故兑换订单用数组承载；章节/视频信息由各课程详情 §2.2 另行获取。
- 说明：**不提供退款入口与退款信息字段**（课程不支持退款）

```json
{
  "kind": "redeem",
  "order_sn": "R2026...882301234567",
  "uid": 10086,
  "amount": "0.00",
  "payment": "兑换",
  "pay_time": 1789000000000,
  "status": 1,
  "status_name": "已兑换",
  "create_time": 1789000000000,
  "course": [
    { "id": 1, "title": "7天玩转抖音电商", "cover_image": { "path":"...", "url":"..." },
      "type": "paid", "type_name": "付费", "is_free": 0, "price": "69.00", "duration": 7200, "learning_status": 1, "progress": 45, "benefit_status": 1, "expire_at": 0 },
    { "id": 2, "title": "客服话术实战", "cover_image": { "path":"...", "url":"..." },
      "type": "paid", "type_name": "付费", "is_free": 0, "price": "59.00", "duration": 5400, "learning_status": 0, "progress": 0, "benefit_status": 1, "expire_at": 0 },
    { "id": 3, "title": "选品与供应链", "cover_image": { "path":"...", "url":"..." },
      "type": "free", "type_name": "免费", "is_free": 1, "price": "0.00", "duration": 3600, "learning_status": 2, "progress": 100, "benefit_status": 1, "expire_at": 0 }
  ]
}
```


## 4.5 取消/关闭订单

- **POST** `/api/course/order/cancel` ｜ 需登录
- 请求参数：

  | 参数 | 类型 | 必填 | 说明 | 示例 |
  |---|---|---|---|---|
  | `order_sn` | `string` | 是 | 订单编号（仅待支付可取消） | `"C2026..."` |

- 规则：仅待支付可取消；超时由服务端定时任务自动关闭（用户端无需处理）
- 例外：`is_auditing=1`（凭据审核中）的订单不可取消（返回 `40210`），且审核中订单不参与超时自动关闭，避免管理员审核时订单已被取消/关闭导致"已收款无法开通权益"
- **审核失败（`audit_status=2` / `display_status=11`）的订单可正常取消**（未被拦截），用户也可选择「重新支付」；后台驳回时会顺延 30 分钟待支付有效期，避免刚驳回就过期
- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例/枚举 |
  |---|---|---|---|
  | `order_sn` | `string` | 订单编号 | `"C2026..."` |
  | `status` | `int` | 取消后状态（恒为2） | `2` |
  | `status_name` | `string` | 状态中文名 | `"已取消"` |

```json
{ "order_sn": "...", "status": 2, "status_name": "已取消" }
```

## 4.6 删除订单

- **POST** `/api/course/order/delete` ｜ 需登录
- 请求参数：

  | 参数 | 类型 | 必填 | 说明 | 示例 |
  |---|---|---|---|---|
  | `order_sn` | `string` | 是 | 订单编号 | `"C2026..."` |

- 业务规则：仅**已取消（`status=2`）/ 已关闭（`status=3`）**的订单可删除（需求"已取消可删除"）；待支付（`status=0`）请先取消（§4.5），已支付（`status=1`）不可删除；删除为**软删除**（记 `del_time`），删除后不再出现在订单列表（§4.3）与详情（§4.4）。
- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例 |
  |---|---|---|---|
  | `order_sn` | `string` | 订单编号 | `"C2026..."` |
  | `deleted` | `bool` | 是否删除成功（恒为1） | `1` |

- 错误：`40202`（订单不存在）、`40205`（订单不可删除：仅已取消/已关闭可删除）

```json
{ "order_sn": "C2026...", "deleted": 1 }
```

---

# 五、权益码兑换课程包（兑换域）

## 5.1 权益激活

- **POST** `/api/course/package/redeem` ｜ 需登录
- 请求参数：

  | 参数 | 类型 | 必填 | 说明 | 示例 |
  |---|---|---|---|---|
  | `code` | `string` | 是 | 权益兑换码（用户输入，对应 `mall_order_virtual_code.code`） | `"XXXX-XXXX"` |

- 业务规则：校验码 → 定位课程包（`action=COURSE_PACKAGE`）→ 校验包上架 → 并发防重 → 批量开通 `user_course_benefit` → 更新码状态 → 生成兑换记录
- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例 |
  |---|---|---|---|
  | `package_id` | `int` | 课程包ID | `1` |
  | `package_name` | `string` | 课程包名称 | `"运营基础课程包"` |
  | `goods_id` | `int`/`null` | 关联商品ID（未关联商品为 `null`，此时不返回 `goods_name`） | `8` |
  | `goods_name` | `string`/`null` | 关联商品名称快照（取自 `mall_goods.title`；`goods_id` 为 null 时不返回） | `"运营基础礼包"` |
  | `unlocked` | `array` | 解锁的课程ID数组 | `[1, 2, 3]` |
  | `unlocked_count` | `int` | 解锁课程数（= `unlocked.length`） | `3` |
  | `redeem_time` | `bigint` | 兑换时间（毫秒） | `1789000000000` |

- 说明：若课程包 `goods_id` 非空（即已关联商品），响应中携带 `goods_id` 与 `goods_name`；若 `goods_id` 为 NULL，则不返回这两个字段。
- 错误：`40301`（码无效）、`40302`（已被使用）、`40303`（已作废）、`40304`（课程包下线）、`40305`（重复兑换，仅成功一次）

```json
{ "package_id": 1, "package_name": "运营基础课程包", "goods_id": 8, "goods_name": "运营基础礼包",
  "unlocked": [ 1, 2, 3 ], "unlocked_count": 3, "redeem_time": 1789000000000 }
```

## 5.2 我的兑换记录

- **GET** `/api/course/package/records` ｜ 需登录
- 请求参数：

  | 参数 | 类型 | 必填 | 说明 | 示例 |
  |---|---|---|---|---|
  | `page` | `int` | 否 | 页码，默认1 | `1` |
  | `limit` | `int` | 否 | 每页条数，默认10，上限50 | `10` |

- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例 |
  |---|---|---|---|
  | `list` | `array` | 兑换记录数组（按 `redeem_time` 倒序） | — |
  | `list[].package_id` | `int` | 课程包ID | `1` |
  | `list[].package_name` | `string` | 课程包名称 | `"运营基础课程包"` |
  | `list[].goods_id` | `int`/`null` | 关联商品ID（未关联为 `null`，此时不返回 `goods_name`） | `8` |
  | `list[].goods_name` | `string`/`null` | 关联商品名称（未关联不返回） | `"运营基础礼包"` |
  | `list[].redeem_time` | `bigint` | 兑换时间（毫秒） | `1789000000000` |
  | `list[].course_count` | `int` | 解锁课程数 | `3` |
  | `total` | `int` | 总记录数 | `2` |

- 说明：若课程包已关联商品，响应中携带 `goods_id` 与 `goods_name`；未关联则不返回。

```json
{ "list": [ { "package_id": 1, "package_name": "运营基础课程包", "goods_id": 8, "goods_name": "运营基础礼包",
               "redeem_time": 1789000000000, "course_count": 3 } ], "total": 2 }
```

---

# 六、我的课程订单/记录（合并视图）

- **GET** `/api/course/order/list`（即本文档 4.3 课程订单列表）支持 `kind=order|redeem|all`：购买订单与兑换记录统一展示（PRD 6.5"无需二次操作，统一归入我的课程订单/记录列表"）。兑换视图通过 `course` 数组返回课程包内课程列表（与 §4.4 订单详情完全一致，复用同一 `course` 字段，不再返回课程包元信息）；购买视图 `course` 为单课程摘要对象。订单详情见 §4.4，兑换记录列表（礼包维度）另见 §5.2。

---

# 七、开班课（分销员培训）

- **GET** `/api/course/class/list` ｜ 需登录（分销员中心调用）
- 请求参数：

  | 参数 | 类型 | 必填 | 说明 | 示例 |
  |---|---|---|---|---|
  | `page` | `int` | 否 | 页码，默认1 | `1` |
  | `limit` | `int` | 否 | 每页条数，默认10，上限50 | `10` |

- 规则：仅返回 `type=open_class` 的启用课程；非分销员返回 `40102`（"请先成为分销员"）；被回收后返回 `40104`（"您当前不是分销员"）
- 响应 `data`：同本文档 2.2 课程列表 `list` 字段（`id`/`title`/`type`/`type_name`/`category_name`/`lesson_count`/`learned_lessons`/`cover_image`/`price`/`is_free`/`view_count`/`comment_count`/`favorite_count`/`duration`/`learning_status`/`progress`），并额外含：

  | 字段 | 类型 | 说明 | 示例 |
  |---|---|---|---|
  | `training_finished` | `bool` | 该班次所有开班课是否全部完成（供前端展示"已完成培训"） | `1` |

---

# 八、课程评论（社交域）

> 已确认纳入本期（决策①，2026-09-15）：按 PRD 6.10 正式实现。核心规则：仅已学习（含试看）用户可评；文字≤500字、图片≤3张、评分1~5星；**先审后发**；敏感词过滤；自己的评论可删。

## 8.1 课程评论列表

- **GET** `/api/course/comment/list` ｜ 公开
- 请求参数：

  | 参数 | 类型 | 必填 | 说明 | 示例 |
  |---|---|---|---|---|
  | `course_id` | `int` | 是 | 课程ID | `1` |
  | `page` | `int` | 否 | 页码，默认1 | `1` |
  | `limit` | `int` | 否 | 每页条数，默认10，上限50 | `10` |

- 说明：
  - 仅返回**审核通过**的评论（先审后发：审核中/未通过的评论对所有人不可见，含发表者本人）
  - 按发表时间倒序；昵称脱敏（如"张**"）
- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例 |
  |---|---|---|---|
  | `list` | `array` | 评论数组（仅 `status=1` 且未删除） | — |
  | `list[].id` | `int` | 评论ID | `1` |
  | `list[].uid` | `int` | 发表用户ID | `23` |
  | `list[].nickname` | `string` | 脱敏昵称 | `"张**"` |
  | `list[].avatar` | `image` | 用户头像 | `{ "path": "...", "url": "https://..." }` |
  | `list[].score` | `int` | 评分（1~5星整数） | `5` |
  | `list[].content` | `string` | 评论内容 | `"课程很实用，案例落地，讲解清晰。"` |
  | `list[].images` | `array` | 评论图片数组（≤3张） | — |
  | `list[].images[].path` | `string` | 图片相对路径 | `"..."` |
  | `list[].images[].url` | `string` | 图片完整URL | `"https://..."` |
  | `list[].create_time` | `bigint` | 发表时间（毫秒） | `1789000000000` |
  | `total` | `int` | 总记录数（审核通过数） | `12` |
  | `per_page` | `int` | 每页条数 | `10` |
  | `current_page` | `int` | 当前页 | `1` |
  | `last_page` | `int` | 最后一页 | `2` |

```json
{
  "list": [ {
    "id": 1, "uid": 23,
    "nickname": "张**", "avatar": { "path": "...", "url": "https://..." },
    "score": 5,
    "content": "课程很实用，案例落地，讲解清晰。",
    "images": [ { "path": "...", "url": "https://..." } ],
    "create_time": 1789000000000
  } ],
  "total": 12, "per_page": 10, "current_page": 1, "last_page": 2
}
```

## 8.2 发表课程评论

- **POST** `/api/course/comment/add` ｜ 需登录
- 请求参数：

  | 参数 | 类型 | 必填 | 说明 | 示例 |
  |---|---|---|---|---|
  | `course_id` | `int` | 是 | 课程ID | `1` |
  | `score` | `int` | 是 | 评分（1~5 星整数） | `5` |
  | `content` | `string` | 是 | 评论内容（≤500字） | `"课程很实用"` |
  | `images` | `array` | 否 | 图片 `path` 数组（≤3张） | `["...","..."]` |

- 业务规则：
  - 仅**已学习（含试看）**该课程的用户可评 → 否则 `40501`
  - 敏感词过滤：命中敏感词/违规内容直接拦截提交 → `40505`
  - **先审后发**：提交成功后进入"审核中"状态（`status=0`），审核通过后才在 8.1 列表与课程详情页公开展示；前端统一提示"评论提交成功，审核通过后展示"
- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例/枚举 |
  |---|---|---|---|
  | `comment_id` | `int` | 评论ID | `1` |
  | `status` | `int` | 审核状态（提交后恒为0审核中） | `0` |
  | `status_name` | `string` | 状态中文名 | `"审核中"` |
  | `tip` | `string` | 前端提示文案 | `"评论提交成功，审核通过后展示"` |

- 错误：`40501`（未学习不可评）、`40502`（内容超500字）、`40503`（图片超3张）、`40504`（评分非法）、`40505`（命中敏感词）

```json
{ "comment_id": 1, "status": 0, "status_name": "审核中", "tip": "评论提交成功，审核通过后展示" }
```

## 8.3 删除课程评论

- **POST** `/api/course/comment/delete` ｜ 需登录
- 请求参数：

  | 参数 | 类型 | 必填 | 说明 | 示例 |
  |---|---|---|---|---|
  | `comment_id` | `int` | 是 | 评论ID | `1` |

- 业务规则：仅可删除**本人**发表的评论；删除为软删除；删除后课程详情页 `comments`（评论数/好评率）实时更新
- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例 |
  |---|---|---|---|
  | `comment_id` | `int` | 评论ID | `1` |
  | `deleted` | `bool` | 是否删除成功（恒为1） | `1` |

- 错误：`40506`（评论不存在或已删除）、`40507`（非本人评论，仅可删除自己的评论）

```json
{ "comment_id": 1, "deleted": 1 }
```

---

# 九、课程收藏（社交域）

> 收藏用于记录用户与课程之间的收藏关系；`course.favorite_count` 由收藏/取消收藏接口实时维护（下限 0）。收藏接口均**需登录**。收藏不影响课程可见性与购买权限；已下架/删除课程的收藏记录保留（软删除隔离），但不在收藏列表展示。

## 9.1 添加收藏

- **POST** `/api/course/favorite/add` ｜ 需登录
- 请求参数：

  | 参数 | 类型 | 必填 | 说明 | 示例 |
  |---|---|---|---|---|
  | `course_id` | `int` | 是 | 课程ID | `1` |

- 业务规则：校验课程存在且在售（`status=1` 且 `del_time IS NULL`，否则 `40103`）；按 `(uid,course_id)` 唯一键写入 `user_course_favorite`（不存在→插入；已软删除→重藏更新 `favorite_time` 与 `del_time`）；**唯一键命中（已收藏）即幂等成功，不重复 +1**；实际由"非收藏→收藏"跳变时 `course.favorite_count +1`。
- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例 |
  |---|---|---|---|
  | `is_favorite` | `bool` | 是否已收藏（恒为 1） | `1` |
  | `favorite_count` | `int` | 该课程最新收藏数 | `90` |

- 错误：`40103`（课程不存在或已下架）
- 说明：重复收藏（已收藏再调）返回成功且 `favorite_count` 不重复增加。

```json
{ "is_favorite": 1, "favorite_count": 90 }
```

## 9.2 取消收藏

- **POST** `/api/course/favorite/cancel` ｜ 需登录
- 请求参数：

  | 参数 | 类型 | 必填 | 说明 | 示例 |
  |---|---|---|---|---|
  | `course_id` | `int` | 是 | 课程ID | `1` |

- 业务规则：校验课程存在（`status=1` 且 `del_time IS NULL`，否则 `40103`）；按 `(uid,course_id)` 软删除（`del_time=now`）；影响行数>0（即由收藏→非收藏跳变）时 `course.favorite_count -1`（下限 0）；**未收藏时调用视为幂等成功，不影响计数**。
- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例 |
  |---|---|---|---|
  | `is_favorite` | `bool` | 是否仍收藏（恒为 0） | `0` |
  | `favorite_count` | `int` | 该课程最新收藏数 | `89` |

- 错误：`40103`（课程不存在或已下架）
- 说明：重复取消（已取消再调）返回成功且 `favorite_count` 不会变为负数。

```json
{ "is_favorite": 0, "favorite_count": 89 }
```

## 9.3 我的收藏列表

- **GET** `/api/course/favorite/list` ｜ 需登录
- 请求参数：

  | 参数 | 类型 | 必填 | 说明 | 示例 |
  |---|---|---|---|---|
  | `page` | `int` | 否 | 页码，默认1 | `1` |
  | `limit` | `int` | 否 | 每页条数，默认10，上限50 | `10` |

- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例/枚举 |
  |---|---|---|---|
  | `list` | `array` | 收藏课程数组（按 `favorite_time` 倒序，仅含在售课程） | — |
  | `list[].id` | `int` | 课程ID | `1` |
  | `list[].title` | `string` | 课程标题 | `"7天玩转抖音电商"` |
  | `list[].type` | `string` | 课程类型 | `free`/`paid`/`open_class` |
  | `list[].type_name` | `string` | 类型中文名 | `"付费"` |
  | `list[].category_name` | `string` | 分类名称 | `"电商运营"` |
  | `list[].lesson_count` | `int` | 课时总数（统计该课程未删除 course_video 数，一个视频即一个课时） | `5` |
  | `list[].learned_lessons` | `int` | 已学课时数（当前用户已完成 course_video 数） | `2` |
  | `list[].cover_image` | `image` | 课程封面 | `{ "path": "...", "url": "https://..." }` |
  | `list[].price` | `decimal` | 售价（`type=paid` 时有效） | `"69.00"` |
  | `list[].is_free` | `bool` | 是否免费 | `0` |
  | `list[].view_count` | `int` | 学习人数（去重） | `1234` |
  | `list[].comment_count` | `int` | 评论数 | `56` |
  | `list[].favorite_count` | `int` | 收藏数 | `89` |
  | `list[].duration` | `int` | 课程总时长（秒） | `7200` |
  | `list[].learning_status` | `int` | 当前用户学习状态（0/1/2） | `1` |
  | `list[].progress` | `int` | 学习进度百分比（0~100） | `45` |
  | `list[].favorite_time` | `bigint` | 收藏时间（毫秒） | `1789000000000` |
  | `total` | `int` | 总记录数 | `20` |
  | `per_page` | `int` | 每页条数 | `10` |
  | `current_page` | `int` | 当前页 | `1` |
  | `last_page` | `int` | 最后一页 | `2` |

- 说明：列表项字段与课程列表（§2.2）一致；`learning_status`/`progress` 取当前用户（来自 `user_course_progress`）；`favorite_time` 为该项收藏时间；已下架/删除课程不进入列表（过滤 `course.status=1 AND del_time IS NULL`）。

```json
{
  "list": [ {
    "id": 1, "title": "7天玩转抖音电商", "type": "paid", "type_name": "付费",
    "category_name": "电商运营", "lesson_count": 5, "learned_lessons": 2,
    "cover_image": { "path": "...", "url": "https://..." },
    "price": "69.00", "is_free": 0,
    "view_count": 1234, "comment_count": 56, "favorite_count": 89, "duration": 7200,
    "learning_status": 1, "progress": 45, "favorite_time": 1789000000000
  } ],
  "total": 20, "per_page": 10, "current_page": 1, "last_page": 2
}
```

## 9.4 收藏状态判定

- **GET** `/api/course/favorite/check` ｜ 需登录
- 请求参数：

  | 参数 | 类型 | 必填 | 说明 | 示例 |
  |---|---|---|---|---|
  | `course_id` | `int` | 是 | 课程ID | `1` |

- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例 |
  |---|---|---|---|
  | `is_favorite` | `bool` | 当前用户是否已收藏该课程 | `1` |

- 说明：查 `user_course_favorite`（`uid+course_id`，过滤 `del_time IS NULL`）是否存在；课程不存在时仍返回 `is_favorite=0`（不报错，避免详情页收藏态判断中断）。课程详情页 `is_favorite` 字段同源。

```json
{ "is_favorite": 1 }
```

## 9.5 清空收藏

- **POST** `/api/course/favorite/clear` ｜ 需登录
- 请求参数：无
- 业务规则：将当前用户**所有有效收藏**（`user_course_favorite` 中 `del_time IS NULL`）批量软删除（置 `del_time=now`）；对每个受影响课程 `favorite_count -1`（下限 0，按课程去重后批量更新，事务内与收藏记录同提交）；无收藏时幂等成功。
- 响应 `data`：

  | 字段 | 类型 | 说明 | 示例 |
  |---|---|---|---|
  | `cleared` | `int` | 本次清空的收藏数量（无收藏为 `0`） | `8` |

- 说明：清空后"我的收藏列表"（§9.3）为空；各课程 `favorite_count` 同步减少；不影响学习进度与购买权限。

```json
{ "cleared": 8 }
```

---

# 十、接口字段与表结构对照速查

> 各接口读写字段与《表结构设计.md》的权威映射见该文档第三章各表"§X.X.4 与接口文档参数对应关系"。关键类型/枚举一致性如下：

| 接口响应字段 | 来源表字段 | 类型/枚举（与表结构一致） |
|---|---|---|
| 课程 `type`/`type_name` | `course.type` | `varchar(20)`：`free`/`paid`/`open_class`/`member_only` |
| 课程 `price` | `course.price` | `decimal(10,2)`，字符串透出 |
| 课程 `view_count` | `course.view_count` | `int(11) unsigned`，学习人数去重（课程排行榜依据） |
| 课程 `points` | `course.points` | `int(11) unsigned`，完课奖励积分 |
| 订单 `status` | `course_order.status` | `tinyint(1)`：0待支付/1已支付/2已取消/3已关闭 |
| 订单 `amount` | `course_order.amount` | `decimal(10,2)`，字符串透出 |
| 学习 `learning_status` | `user_course_progress.status` | `tinyint(1)`：0未开始/1学习中/2已完成 |
| 权益 `source` | `user_course_benefit.source` | `tinyint(1)` 1/2/3/4 ↔ 接口 `buy`/`redeem`/`distributor`/`free` |
| 评论 `score` | `course_comment.score` | `tinyint(1)` 1~5 |
| 评论 `status` | `course_comment.status` | `tinyint(1)` 0审核中/1通过/2未通过 |
| 视频 `is_trial`/`trial_seconds`/`transcode_status`/`audit_status` | `course_video.*` | `trial_seconds` int(11) unsigned（秒，0=继承课程级）；`is_trial` 派生 `tinyint(1)`；转码0~3/审核0~3 |
| 视频 `learned_duration`/`current_video` | `user_video_progress.watched_duration`/`position`/`status` | int(11) unsigned 秒 / bigint(13) 毫秒；`current_video` 由视频级进度推导 |
| 收藏 `is_favorite`/`favorite_count` | `user_course_favorite`（`uid`,`course_id` 唯一，软删除）+ `course.favorite_count` | `is_favorite` 派生 `tinyint(1)`；`favorite_count` int(11) unsigned，由收藏/取消接口实时维护（下限 0） |
| 课程 `category_name` | `course_category.name`（经 `course.category_id` 关联） | `varchar`；派生字段，未分类为空串 |
| 课程 `lesson_count` | `course_video` 未删除计数（按 `course_id` 聚合），一个视频即一个课时 | int，派生字段 |
| 我的课程 `learned_lessons` | `user_video_progress` 已完成计数（按 `uid`+`course_id` 聚合） | int，派生字段（课时总数见上 `lesson_count`） |
| 浏览记录 `browse_time` | `user_course_browse.browse_time`（`uid`+`course_id` 唯一，软删除） | bigint(13) 毫秒；访问课程详情（§2.3）自动 upsert，供 §3.6 浏览记录列表 |
| 试看秒数派生 | `course_video.trial_seconds` + `course.trial_mode`/`trial_value` | 有效试看秒数 = `trial_seconds>0 ? trial_seconds : (trial_mode='second' ? trial_value : 0)` |
| 我的课程 `source=trial` | `user_course_progress`（仅试看流水，无 `user_course_benefit` 权益） + `user_course_benefit.source` | 试看课程以学习流水判定、无正式权益；`buy`/`redeem`/`free` 对应 `source` 1/2/4；`learning_status` 来自 `user_course_progress.status`（0/1/2） |
| 权益券 `code`/`status`/`used_time` | `mall_order_virtual_code`（`uid` 查询，复用表） | `code` varchar(64) 全局唯一；`status` tinyint(1) 0有效/1已使用/2已作废；`used_time` bigint(20)；课程包类券核销后开通课程 |
| 所有 `*_time` | 各表 `*_time` | `bigint(13)` 毫秒时间戳 |
| 图片 `path`/`url` | `cover_image`/`icon`/`oss_path` 等 | OSS 相对路径 + 完整 URL |

---

# 附录、现有接口兼容说明

| 现有接口 | 处置建议 |
|---|---|
| `GET /api/course/list` | **增强**（增 type/price/category_id/sort/view_count/comment_count/favorite_count；新增 keyword 参数与 sort 枚举扩展：latest/learning/click/comment/favorite），变更响应字段为兼容增量 |
| `GET /api/course/detail` | **增强**（chapters/related_goods/permission/comments/rank 字段；chapters[].videos[] 新增 cover_image 视频封面 `{path,url}` 结构），建议与旧客户端灰度 |
| `POST /api/course/syncProgress` | **建议保留并兼容**，新客户端切换 3.2 播放进度上报（含真实时长增量）；若合并则规划迁移期 |
