# 完课判定「观看剩余秒数」最小改造清单（开发参照稿）

> 状态：**分析稿，未改动代码**
> 目标：在现有完课规则上，仅新增「播放位置到达片尾（剩余秒数 ≤ 阈值）」这一判定通道
> 影响面结论：**代码改动收敛在 1 个文件**（`CourseService.php`），无 DDL、无接口字段变更、无客户端发版

---

## 一、当前完课规则的具体判定逻辑（精确到行）

### 1.1 判定链（视频级 → 课程级 → 积分）

| 阶段 | 位置 | 逻辑 |
|---|---|---|
| 常量 | `CourseService.php#L35-38` | `MAX_DURATION_DELTA = 60`（单次增量硬上限）、`FINISH_RATIO = 0.95`（比例阈值） |
| 比例判定 | `#L116-122` `reachedFinishRatio()` | `watched >= ceil(duration × 0.95)`；`duration <= 0` → false |
| 增量累加 | `#L1129` | `delta = clamp(duration_delta, 0, 60)`（**只限上限，不校验真实性**） |
| finish 事件 | `#L1139` | `finishByEvent = is_finish == 1 \|\| event == 'finish'` |
| 视频级判定（新行） | `#L1148` | `isCompleted = finishByEvent \|\| reachedFinishRatio(watched, duration)` |
| 视频级判定（已有行） | `#L1167-1169` | `isCompleted = 历史已完成 \|\| finishByEvent \|\| reachedFinishRatio(...)`（单调不回退） |
| finish 置满 | `#L1143-1145`、`#L1161-1163` | `finishByEvent` 时 `watched = max(watched, duration)` |
| 课程级判定 | `#L1183-1207` | `已完成视频数 >= 课程有效视频总数` → 课程 `STATUS_COMPLETED`；`totalVideos = 0` → 永不完成 |
| 完课 + 积分 | `#L1233-1251` | `有权益 且 全部视频完成` → `completed=1` + 发完课积分（幂等）+ 开班课联动 |
| 真实时长明细 | `#L1267-1273` | `course_learn_log.duration_seconds = delta`（客户端上报值） |

### 1.2 关键事实

1. **`position` 已在接口契约中**：`POST /api/course/progress/report` 每次心跳携带 `position`（当前播放位置，秒），控制器 `CourseController.php#L83-84` 已解析并透传（`#L85-89`）→ **新增判定不需要改接口、不需要客户端发版**。
2. **`position` 目前已落库但不参与任何判定**：`#L1153-1154`（新行）、`#L1172-1173`（已有行）仅存 `max` 值。
3. **视频级完成状态的唯一写入方**是 `reportProgress()`。其余引用均为读取：`CourseAdminService.php#L1324/L1331`（统计）、`CourseClassService.php#L92/L101/L108`（开班课进度）、`CourseService` 自身展示方法。
4. **展示口径**：课程级进度 `calcProgress()`（`#L98-107`）在 `status=2` 时直接返回 100%；但**视频级列表进度**（`#L468/L469/L471`）只用 `watched_duration / duration` 计算，**不看 status** —— 这是下面「改动 5」要处理的口径差异。

---

## 二、新条件与现有规则的差异

| 维度 | 现状（比例 / finish） | 新增（剩余秒数） |
|---|---|---|
| 依据字段 | `watched_duration`（服务端累加值）、`is_finish`/`event` | **`position`（客户端每次心跳的实时播放位置）** |
| 触发时机 | 累计观看量达 95%（通常是临近结尾的某次心跳）或客户端主动 finish | **任意一次心跳的 position 落在片尾带内** |
| 对"末次上报丢失" | 依赖 95% 已提前触发；**若客户端按墙钟上报 delta 或临近结尾漏报，则漏判** | 只要片尾区间内**任一次**心跳成功送达即可判定 → **修复漏判** |
| 对时长不敏感问题 | 长视频偏松（差 6 分钟即完课）、短视频偏严（10s 需看满 10s） | 阈值随片长自适应（见 3.2）：长视频收紧、短视频不失控 |
| 对倍速 | 依赖 delta 口径（时间轴秒 vs 墙钟秒），2× 时可能永远难达 95% | **与 delta 口径解耦**（只看位置），2× 到片尾同样能判定 |
| 被绕过的成本 | 单次伪造 `is_finish=1` 即可完课（**现有漏洞，本次不修**） | 单次上报 `position = duration` 即可完课（**是否加护栏见 3.3**） |
| 覆盖的关系 | 独立的 OR 分支 | 独立的 OR 分支（不替换、不收紧现有通道） |

**一句话**：新条件补的是"**位置维度的兜底**"，与"观看量维度"互补；因是 OR 关系，**不会让任何现有已判定完课的用户状态回退**（单调性保留）。

---

## 三、所需修改的文件与位置

### 3.1 必改 · `app/api/service/course/CourseService.php`

| # | 位置 | 类型 | 改动内容 |
|---|---|---|---|
| 改动1 | `#L37-38` 常量区（`FINISH_RATIO` 下方） | 新增常量 | `const FINISH_REMAIN_SECONDS = 5;`（片尾阈值，秒） |
| 改动2 | `#L116-122` `reachedFinishRatio()` **之后** | 新增私有方法 | `reachedTail()` 片尾判定（见 3.2 代码） |
| 改动3 | `#L1146-1148`（新行分支） | 修改判定表达式 | 追加 `|| $this->reachedTail(max($position, 0), $videoDuration)`，并同步注释 |
| 改动4 | `#L1164-1169`（已有行分支） | 修改判定表达式 | 先取 `$effectivePosition = max((int)$vp['position'], $position);`，再追加 `|| $this->reachedTail($effectivePosition, $videoDuration)` |
| 改动5（强推荐） | `#L1143-1145`、`#L1161-1163` 相邻 | 口径一致（1 行） | 片尾判定成立时同步 `$watched = max($watched, $videoDuration);`，否则会出现「状态=已学完但视频进度显示 60%」（`#L471` 只看 watched） |

> 改动数量：**1 个常量 + 1 个方法 + 2 处判定表达式（+ 可选 1 处口径对齐）**，全部在同一个文件内。

### 3.2 建议新增代码（可直接参照）

**常量（`#L38` 后）**
```php
    /** 视频看完判定：播放位置到达片尾（剩余秒数 ≤ 该值）即视为「学完」——应对末次上报丢失、倍速少报 */
    const FINISH_REMAIN_SECONDS = 5;
```

**方法（`reachedFinishRatio()` 之后，`#L122` 后）—— 最小版（仅位置）**
```php
    /**
     * 播放位置是否已到达片尾（剩余秒数 ≤ FINISH_REMAIN_SECONDS）。
     *
     * 背景：95% 比例判定在「末次心跳丢失 / 客户端按墙钟上报 delta / 2× 倍速少报」时会漏判，
     * 而 position 是每次心跳都携带的实时播放位置，作为独立兜底通道。
     * 边界：时长未知（≤0）、位置为 0 直接 false；
     *      片尾带宽随时长自适应 clamp(round(duration×5%), 1, 5)，避免 10s 短视频被 5s 吞掉（否则看一半即完课）。
     */
    private function reachedTail(int $position, int $videoDuration): bool
    {
        if ($videoDuration <= 0 || $position <= 0) {
            return false;
        }
        $band = min(self::FINISH_REMAIN_SECONDS, max(1, (int)round($videoDuration * 0.05)));
        return $position >= $videoDuration - $band;
    }
```

**判定表达式（`#L1148` 替换为）**
```php
                    // 完成判定：客户端 finish 标志 / 观看量达阈值 / 播放位置到达片尾（剩余秒数）
                    $isCompleted = $finishByEvent
                        || $this->reachedFinishRatio($watched, $videoDuration)
                        || $this->reachedTail(max($position, 0), $videoDuration);
```

**判定表达式（`#L1167-1169` 替换为）**
```php
                    $effectivePosition = max((int)$vp['position'], $position);
                    $isCompleted = (int)$vp['status'] === UserVideoProgress::STATUS_COMPLETED
                        || $finishByEvent
                        || $this->reachedFinishRatio($watched, $videoDuration)
                        || $this->reachedTail($effectivePosition, $videoDuration);
```

### 3.3 强推荐 · 防「拖到片尾即完课」的一行护栏

`reachedTail()` 改为带覆盖率校验（并把 `$watched` 传入，调用处相应多传一个参数）：

```php
    /** 片尾判定成立时要求的最低有效覆盖率（防「拖到片尾即完课」；若客户端 duration_delta 为墙钟秒，建议放宽到 0.4） */
    const FINISH_MIN_COVERAGE = 0.5;

    private function reachedTail(int $position, int $videoDuration, int $watched = 0): bool
    {
        if ($videoDuration <= 0 || $position <= 0) {
            return false;
        }
        $band = min(self::FINISH_REMAIN_SECONDS, max(1, (int)round($videoDuration * 0.05)));
        if ($position < $videoDuration - $band) {
            return false;
        }
        return $watched >= (int)ceil($videoDuration * self::FINISH_MIN_COVERAGE);
    }
```
> 不加护栏的后果：任意用户/脚本对每个视频发一次 `position = duration` 的心跳，即可让整课完课并领完课积分（可批量脚本化）。**建议务必加**；若本次严格限定"最小"，则必须在验收中明确记录该风险与后续排期。

### 3.4 必改（文档，非代码）

| 文件 | 位置 | 改动 |
|---|---|---|
| `docs/商城APP课程模块用户端接口文档.md` | `#L420` | `duration_delta` 限幅描述与代码不一致（文档写 ≤10 秒/次，代码是 60）→ 修正为 ≤60 秒/次 |
| 同上 | `#L431` | `completed` 说明：`（≥95%）` → `（≥95% 或 播放位置到达片尾：剩余 ≤5s 且覆盖率达标）` |
| 同上 | `#L435` | 服务端规则补充第三通道，并说明"position 参与完成判定，客户端须持续上报" |
| 同上 | `#L436` | 写入说明补充 `finish_time` 可能由片尾通道写入（无 finish 事件时） |
| `docs/商城APP课程模块表结构设计.md` | `#L370`、`#L414`、`#L785` | 三处"完课判定 ≥95%"的表述同步（**建议顺带**，避免文档与实现漂移） |
| 同上 | `#L966` | `position` 用途补一句"参与片尾完课判定"（**建议顺带**） |

### 3.5 明确**不需要**改动的文件（已核查）

| 文件 | 结论 |
|---|---|
| `app/api/controller/course/CourseController.php`（`#L80-92`） | `position` 已在 `postMore` 参数表中并已透传 → 控制器零改动 |
| `app/api/route/course.php`（`#L54`） | 路由签名不变 |
| `app/common/model/course/UserVideoProgress.php` / `UserCourseProgress.php` | 常量与字段复用，无需改动 |
| `sql/course_module.sql`（`user_video_progress` DDL） | **无 DDL**：`position` / `last_position` / `status` / `finish_time` 均已存在 |
| `app/admin/**`（后台列表、统计、权限） | 均为读取方，零改动；仅统计**数值**会随完课量上升而变化 |
| `app/api/service/course/CourseClassService.php`（`#L92/L101/L108`） | 读取 `STATUS_COMPLETED`，零改动（开班课进度会随完课人数上升） |
| 客户端（APP / 小程序） | 无需发版（复用已上报的 `position`） |

---

## 四、影响分析

### 4.1 业务逻辑
- 视频级完课由「2 通道」变「3 通道」（OR），**只会增加完成、不会减少**；单调不回退特性保留（`#L1167`）。
- 课程级口径**不变**（仍需"全部有效视频完成"，`#L1199`）→ 单视频变完成不等于整课完课。
- 权益门槛**不变**：试看/无权益用户仍不触发完课与积分（`#L1239-1245` 的 `hasRight`）。
- **成本影响**：完课积分发放量会上升（积分是真资产）。上线前建议用"新增完成量 ≈ 片尾命中但 `watched < 95%` 的用户数"预估预算。
- 已完课用户、已发积分不受影响（幂等键 `uid + course_id` 保留，`#L1283-1288`）。
- 历史"学习中"用户**无需数据迁移**：下次心跳按新规则自然补判。

### 4.2 数据字段与存储结构
| 项 | 影响 |
|---|---|
| `user_video_progress.status` / `finish_time` | 写入口径扩展（片尾通道也会写入）；`finish_time` 语义 = "判定完成时刻"（可能无 finish 事件） |
| `user_video_progress.watched_duration` | 若不采纳 3.1 改动5，取值不变（仍为累计上报增量）；采纳则片尾完成时抬到 `duration`（与现有 finish 分支一致 `#L1144/#L1162`） |
| `user_video_progress.position` / `last_position` | 逻辑不变（仍取 max） |
| `user_course_progress.*` | 字段不变；`status`/`finish_time`/`learned_duration` 触发时机可能提前 |
| `course_learn_log` | **不受影响**（仍记录每次上报的 `delta` 真实明细，`#L1267-1273`） |
| DDL / 索引 / 唯一键 | **零变更** |

### 4.3 接口返回
- 字段**无增删改**；`completed`(0/1)、`points_granted`、`training_done`、`course_progress` 语义不变。
- 仅有**时序变化**：`completed=1` 可能提前到"片尾心跳"那一次返回（原先需等比例累计）。
- 客户端兼容：不依赖新字段、无需发版；若客户端有基于 `completed` 的弹窗，触发时点略提前（通常更符合预期）。

### 4.4 性能与并发
- 新增判定为纯计算（O(1)，无额外查询），事务范围与行锁（`#L1136-1137` `lock(true)`）不变。
- 无新增写入次数（仅在既有 `save()` 中多算一个字段）。

### 4.5 回归风险清单
1. 10 秒短视频：若用固定 5s 带宽 → 看 5 秒即完课（用 3.2 的自适应 `clamp(round(5%),1,5)` 后为 1s，需看 9s）。
2. `duration = 0`（未转码）：`reachedTail` 直接 false，行为与现状一致（仍无法完课，属**已知遗留项**，本次不修）。
3. 客户端心跳不携带 `position`（按契约应携带，实际需抽样验证真实流量）：新通道不触发，**退化为现状**，无副作用。
4. 拖到片尾（未加护栏）：可刷完课 + 刷积分（见 3.3）。
5. 完课后回看/倒回：状态不回退（`#L1167` 首项短路）。

---

## 五、最小改造的边界与不涉及的内容

**本次做**：只新增「片尾（剩余秒数）」这一个 OR 判定通道 + 必要文档同步。

**本次不做（需明确记录为遗留项）**：
1. **不修 `finish` 报文置满漏洞**（`#L1143-1145`/`#L1161-1163`）：伪造 `is_finish=1` 一次即可完课的问题依旧存在。属独立改造项。
2. **不做增量可信化**（`#L1129` 仍为 `min(delta, 60)`，不校验上报间隔），"12× 虚报"空间仍在。
3. **不改课程级完课口径**：`totalVideos = 0`（无视频课程）仍永不完成；完课后新增视频仍不回退、也不要求补看。
4. **不改后台/统计口径**：完课率、完课人数、开班课进度的**算法**不变，仅数值随完课量上升。
5. **不做影子灰度、不做历史数据回填、不做积分补偿**。
6. **不引入配置项**：阈值以常量落在 `CourseService`（若要热调参，另开 `config/course.php`，不在最小范围内）。
7. **不新增字段**（如 `finish_source` 完成来源稽核），故上线后无法直接从库内区分"哪条是片尾判定完成"。

**能力边界**：
- 新条件只在**客户端心跳成功送达且携带片尾位置**时生效；完全离线/退出后再无心跳的场景仍依赖"下次进入播放页的心跳"补齐。
- 对"快速拖拽经过片尾但未停留"的上报，与"正常看完"在数据上无法区分（除加护栏外无解），这是 OR 设计的固有代价。

---

## 六、结构化修改清单（开发直用）

| 序 | 文件 | 位置（函数/行） | 改动 | 必选性 | 验证点 |
|---|---|---|---|---|---|
| 1 | `app/api/service/course/CourseService.php` | `#L37-38` 常量区 | 新增 `FINISH_REMAIN_SECONDS = 5` | 必改 | — |
| 2 | 同上 | `#L122` 后（`reachedFinishRatio` 之后） | 新增 `reachedTail()`（3.2 代码；含自适应带宽） | 必改 | 10s/60s/600s 视频边界：9/57/570 秒位置判定 |
| 3 | 同上 | `#L1146-1148` | 判定追加 `|| reachedTail(max($position,0), $videoDuration)` | 必改 | 首次心跳即片尾 → `completed=1` |
| 4 | 同上 | `#L1164-1169` | 取 `$effectivePosition` 并追加 `|| reachedTail(...)` | 必改 | 续播至片尾（历史 position 大于本次）→ 完成 |
| 5 | 同上 | `#L1143-1145`、`#L1161-1163` | 片尾完成时 `watched = max($watched, $videoDuration)` | 强推荐 | 完成后视频进度显示 100%（`#L471`） |
| 6 | 同上 | `#L38` 后 + `#L122` 后 + 调用处 | 覆盖率护栏 `FINISH_MIN_COVERAGE = 0.5` 与第三参数 | 强推荐（防刷） | `position=duration` 且 `watched=0` → **不**完成 |
| 7 | `docs/商城APP课程模块用户端接口文档.md` | `#L420`、`#L431`、`#L435`、`#L436` | 契约与规则说明同步（含 10→60 修正） | 必改（文档） | 文档评审 |
| 8 | `docs/商城APP课程模块表结构设计.md` | `#L370`、`#L414`、`#L785`、`#L966` | "≥95%"表述同步 | 建议 | 文档评审 |
| 9 | 其它（控制器/路由/模型/SQL/后台/客户端） | — | **无改动** | — | 回归确认无 diff |

**验收用例（8 条）**
| # | 场景 | 期望 |
|---|---|---|
| 1 | 正常 1× 播到片尾并上报 | `completed=1`，`status=2` |
| 2 | 播到 99% 后停止上报（末次丢失） | 由 95% 通道或片尾通道完成（不回归） |
| 3 | 2× 倍速播到片尾（delta 少报） | 片尾通道完成（现状会漏判 → 本次修复） |
| 4 | 直接上报 `position=duration`、`watched=0` | 有护栏：**不**完成；无护栏：完成（风险项） |
| 5 | 10 秒视频播到第 9 秒 | 完成（带宽 1s）；播到第 5 秒 → 不完成 |
| 6 | `duration=0` 视频上报片尾 | 不完成（保持现状，遗留项） |
| 7 | 完课后倒回中间再上报 | 状态不回退 |
| 8 | 课程仅部分视频到片尾 | 课程 `learning_status` 不变为 2（课程级需全部完成） |
