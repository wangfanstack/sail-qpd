<?php

namespace app\api\service\course;

use app\common\model\course\Course;
use app\common\model\course\CourseCategory;
use app\common\model\course\CourseChapter;
use app\common\model\course\CourseComment;
use app\common\model\course\CourseCommentImage;
use app\common\model\course\CoursePointsLog;
use app\common\model\course\CourseVideo;
use app\common\model\course\SensitiveWord;
use app\common\model\course\UserCourseBrowse;
use app\common\model\course\UserCourseFavorite;
use app\common\model\course\UserCourseProgress;
use app\common\model\course\UserVideoProgress;
use app\common\model\user\UserDistributor;
use app\common\model\Users;
use app\common\service\AliyunVodService;
use app\common\constants\course\CourseErrorCode;
use app\common\model\course\UserCourseBenefit;
use app\common\service\CHttpResponse;
use app\common\utils\DateTime;
use support\Log;
use support\Redis;
use think\facade\Db;

/**
 * 课程模块用户端核心服务（展示域 / 播放与学习域 / 社交域）
 * 覆盖：分类、列表、详情、Banner、排行榜、播放鉴权、进度上报、我的课程、他们也在学、
 *       学习积分、浏览记录、评论、收藏。
 */
class CourseService
{
    /** 学习积分币种（消费积分 coin_id=2，可由后台配置项 course_point_coin_id 覆盖） */
    const POINT_COIN_DEFAULT = 2;
    /** 进度上报单次的真实时长增量上限（秒，防刷） */
    const MAX_DURATION_DELTA = 60;
    /** 进度上报串行化锁：同一 (uid, course) 的并发上报互斥（消除「首报间隙锁死锁」与「完成判定快照互不可见」） */
    const REPORT_LOCK_TTL = 5;    // 锁自动过期时间（秒，兜底）
    const REPORT_LOCK_WAIT = 2.0; // 等待锁最长时间（秒，超时降级放行）
    /** 视频看完判定阈值：观看量 ≥ 时长 × 该比例即视为「学完」（客户端 finish 报文缺失时的服务端兜底） */
    const FINISH_RATIO = 0.95;
    /** 视频看完判定（片尾通道）：播放位置到达片尾（剩余秒数 ≤ 该值）即视为「学完」——应对末次上报丢失、倍速少报 */
    const FINISH_REMAIN_SECONDS = 5;
    /** 播放地址短缓存 key 前缀（videoId 维度） */
    const PLAY_URL_CACHE_PREFIX = 'course:play:url:';

    private $courseModel;
    private $categoryModel;
    private $chapterModel;
    private $videoModel;
    private $progressModel;
    private $videoProgressModel;
    private $favoriteModel;
    private $browseModel;
    private $commentModel;
    private $commentImageModel;
    private $pointsLogModel;
    private $benefitModel;

    public function __construct()
    {
        $this->courseModel        = new Course();
        $this->categoryModel      = new CourseCategory();
        $this->chapterModel       = new CourseChapter();
        $this->videoModel         = new CourseVideo();
        $this->progressModel      = new UserCourseProgress();
        $this->videoProgressModel = new UserVideoProgress();
        $this->favoriteModel      = new UserCourseFavorite();
        $this->browseModel        = new UserCourseBrowse();
        $this->commentModel       = new CourseComment();
        $this->commentImageModel  = new CourseCommentImage();
        $this->pointsLogModel     = new CoursePointsLog();
        $this->benefitModel       = new \app\common\model\course\UserCourseBenefit();
    }

    // ============================================================
    // 公共工具
    // ============================================================

    private function ossHost(): string
    {
        // 对外资源域名统一走 CDN（sysConfig oss.aliyun_cdn_host / .env OSS_CDN_HOST），
        // 未配置时自动回退 OSS 源站域名，行为与改造前一致。
        return ossCdnHost();
    }

    private function toFullUrl($path): string
    {
        // 相对路径拼 CDN 域名；已是完整 URL 且指向 OSS 源站的同样改写为 CDN（签名参数保留）
        return ossFullUrl($path === null ? '' : (string)$path);
    }

    private function imageObj($path): array
    {
        return ['path' => $path ? (string)$path : '', 'url' => $this->toFullUrl($path)];
    }

    private function typeLower(string $type): string
    {
        return strtolower($type);
    }

    private function calcProgress(int $learned, int $duration, int $status): int
    {
        if ($status == UserCourseProgress::STATUS_COMPLETED) {
            return 100;
        }
        if ($duration <= 0) {
            return 0;
        }
        return max(0, min(100, (int)round(min($learned / $duration, 1) * 100)));
    }

    /**
     * 视频观看量是否达到「学完」阈值（默认 95%）——服务端兜底判定。
     *
     * 背景：原实现里视频是否学完完全依赖客户端单次 finish 报文；报文丢失（切页/网络抖动/播放器事件
     * 未触发）时该视频会永远停在「学习中」，导致已学完节数偏少、整课无法完课/积分漏发。
     * 用 ceil 取整避免浮点比较误差（如 38s × 95% = 36.1 → 需 37s）。
     */
    private function reachedFinishRatio(int $watched, int $videoDuration): bool
    {
        if ($videoDuration <= 0) {
            return false;
        }
        return $watched >= (int)ceil($videoDuration * self::FINISH_RATIO);
    }

    /**
     * 播放位置是否已到达片尾（剩余秒数 ≤ FINISH_REMAIN_SECONDS）——服务端兜底判定之二。
     *
     * 背景：95% 比例判定在「末次心跳丢失 / 客户端按墙钟上报 duration_delta / 倍速少报」时会漏判，
     * 而 position 是每次心跳都携带的实时播放位置，作为独立的第三通道兜底。
     * 口径：**只看剩余秒数，不校验已观看时长**（剩余 ≤5s 即视为学完）。
     * 边界：时长未知（≤0）、位置 ≤0 直接 false；片尾带宽随时长自适应 clamp(round(duration×5%), 1, 5)，
     *      避免 10s 短视频被固定 5s 吞掉（否则看一半即完课）。
     */
    private function reachedTail(int $position, int $videoDuration): bool
    {
        if ($videoDuration <= 0 || $position <= 0) {
            return false;
        }
        $band = min(self::FINISH_REMAIN_SECONDS, max(1, (int)round($videoDuration * 0.05)));
        return $position >= $videoDuration - $band;
    }

    /**
     * 进度上报串行化：获取同一 (uid, course) 的互斥锁。
     *
     * 背景：并发上报（如「上一节 exit/finish」与「下一节首帧心跳」同时打进来）会引发两个问题：
     *   ① 视频进度行尚不存在时，`SELECT ... FOR UPDATE` 取到的间隙锁与随后的 INSERT 互斥 → MySQL 死锁，
     *      其中一个请求整体回滚（表现为「操作异常」，且该次进度更新丢失）；
     *   ② 课程完课判定基于各事务自己的快照，互相看不到对方尚未提交的完成 → 先提交的那条必然返回
     *      `learning_status=1 / completed=0`（即使它自己刚完成了一节），客户端据此渲染便会停在「学习中」。
     * 串行化后 ①② 同时消失：后一条必然看见前一条的完成结果，其响应一定正确。
     *
     * 降级策略：Redis 异常或等待超时（REPORT_LOCK_WAIT 秒）一律放行（返回 null），绝不因锁问题阻塞上报。
     */
    private function acquireReportLock(int $uid, int $courseId): ?string
    {
        $key = 'course:report:lock:' . $uid . ':' . $courseId;
        $token = msectime() . ':' . mt_rand(1000, 9999);
        $deadline = microtime(true) + self::REPORT_LOCK_WAIT;
        do {
            try {
                if (Redis::set($key, $token, 'EX', self::REPORT_LOCK_TTL, 'NX')) {
                    return $token;
                }
            } catch (\Throwable $e) {
                Log::warning('[course] 进度上报锁不可用，降级放行：' . $e->getMessage());
                return null;
            }
            usleep(50000); // 50ms 后重试
        } while (microtime(true) < $deadline);

        Log::warning('[course] 进度上报锁等待超时，降级放行 uid=' . $uid . ' course=' . $courseId);
        return null;
    }

    /**
     * 释放进度上报锁（token 匹配才删，避免误删他人锁；锁自带 TTL 兜底）
     */
    private function releaseReportLock(int $uid, int $courseId, ?string $token): void
    {
        if ($token === null) {
            return;
        }
        try {
            $key = 'course:report:lock:' . $uid . ':' . $courseId;
            if ((string)Redis::get($key) === $token) {
                Redis::del($key);
            }
        } catch (\Throwable $e) {
            // 忽略：TTL 会自动释放
        }
    }

    /**
     * 开班课（OPEN_CLASS）课程ID集合——用于按课程维度聚合的用户端查询排除开班课。
     *
     * 开班课不公开：不进课程列表（用 type 过滤）、不进排行榜、不进「我的课程」与「他们也在学」。
     * 按课程维度聚合进度行时（进度表里没有 type 列）用本方法取 ID 集合后 whereNotIn。
     */
    private function openClassCourseIds(): array
    {
        return array_map('intval', $this->courseModel->where('type', Course::TYPE_OPEN_CLASS)
            ->whereNull('del_time')->column('id') ?: []);
    }

    /**
     * 视频有效试看秒数：video.trial_seconds > 0 优先；否则课程级 trial_mode=second 用 trial_value；否则 0
     */
    private function effectiveTrialSeconds(array $video, array $course): int
    {
        $t = (int)($video['trial_seconds'] ?? 0);
        if ($t > 0) {
            return $t;
        }
        if (($course['trial_mode'] ?? '') === Course::TRIAL_MODE_SECOND) {
            return (int)($course['trial_value'] ?? 0);
        }
        return 0;
    }

    private function isDistributor(int $uid): bool
    {
        if ($uid <= 0) {
            return false;
        }
        return $this->benefitOrDistributor($uid);
    }

    /**
     * 开班课准入 —— 统一走 `UserDistributor::isEligible()`（与开班课列表
     * `CourseClassService::isDistributor` 共用，避免多处实现漂移）。
     *
     * 判断顺序：
     *   ① 已成功购买礼包：`user_distributor.status > 0`（1=已购待签署 … 5=已注册）；
     *   ② 后台已设置分销员级别：`users.level_v > 0`；①② 为「或」；
     *   ③ **已签署分销协议**：`hasSignedAgreement()` —— 含存量承诺书（`sign_time > 0`）
     *      + e签宝新协议 + 豁免；待重签者拦截。
     *
     * 边界：未登录（uid≤0）、记录 status=0（未开始）、软删记录、0 元未升级态均不通过。
     * ⚠️ ③ 与邀请资格的 D14 门禁**刻意分开**（开班课是已付费权益，须覆盖存量协议）。
     */
    private function benefitOrDistributor(int $uid): bool
    {
        return UserDistributor::isEligible($uid);
    }

    /**
     * 取用户有效权益（buy/redeem/distributor/free）
     */
    private function getValidBenefit(int $uid, int $courseId)
    {
        if ($uid <= 0) {
            return null;
        }
        return $this->benefitModel->where('uid', $uid)
            ->where('course_id', $courseId)
            ->where('status', \app\common\model\course\UserCourseBenefit::STATUS_VALID)
            ->whereNull('del_time')
            ->find();
    }

    /**
     * 学习动态相对时间文案（如 "5分钟前在学"）
     */
    private function learnTimeText(int $ts): string
    {
        if ($ts <= 0) {
            return '在学';
        }
        $diff = time() - (int)ceil($ts / 1000);
        if ($diff < 60) {
            return '刚刚在学';
        }
        if ($diff < 3600) {
            return ceil($diff / 60) . '分钟前在学';
        }
        if ($diff < 86400) {
            return ceil($diff / 3600) . '小时前在学';
        }
        if ($diff < 30 * 86400) {
            return ceil($diff / 86400) . '天前在学';
        }
        return date('Y-m-d', (int)ceil($ts / 1000)) . '在学';
    }

    private function pointCoinId(): int
    {
        // 按「字段」读取：单参 sysConfig($group) 是整组读取，传字段名只会得到空数组（恒默认）
        $coinId = (int)sysConfig('', 'course_point_coin_id');
        return $coinId > 0 ? $coinId : self::POINT_COIN_DEFAULT;
    }

    /**
     * 从查询结果集（分页 items 为模型对象集合）中提取整型列。
     * 注意：array_column() 无法读取模型对象的数据（内部存储非公有属性），必须逐个读取。
     * @param iterable $rows 模型集合/数组集合
     * @param string   $key  字段名
     * @return int[]
     */
    private function pluckInt($rows, string $key): array
    {
        $result = [];
        if (empty($rows)) {
            return $result;
        }
        foreach ($rows as $row) {
            $result[] = (int)$row[$key];
        }
        return $result;
    }

    // ============================================================
    // 2.1 分类列表
    // ============================================================

    public function categoryList(): CHttpResponse
    {
        $list = $this->categoryModel
            ->where('status', CourseCategory::STATUS_ENABLED)
            ->where('is_show', CourseCategory::SHOW_ON)
            ->whereNull('del_time')
            ->order('sort', 'desc')
            ->order('id', 'desc')
            ->field('id,name,icon,is_show')
            ->select();
        $list = !empty($list) ? $list->toArray() : [];
        foreach ($list as &$item) {
            $item['icon'] = $this->imageObj($item['icon']);
        }
        return res()->success(compact('list'));
    }

    // ============================================================
    // 2.2 课程列表
    // ============================================================

    public function getList(int $uid, int $page = 1, int $limit = 10, int $categoryId = 0, string $keyword = '', string $sort = 'latest'): CHttpResponse
    {
        $limit = min(max($limit, 1), 50);
        $sortField = 'publish_time';
        $sortOrder = 'desc';
        switch ($sort) {
            case 'learning':
            case 'click':
                $sortField = 'view_count';
                break;
            case 'comment':
                $sortField = 'comment_count';
                break;
            case 'favorite':
                $sortField = 'favorite_count';
                break;
            default:
                $sortField = 'publish_time';
        }

        $query = $this->courseModel
            ->where('status', Course::STATUS_ENABLED)
            ->whereNull('del_time')
            ->where('type', '<>', Course::TYPE_OPEN_CLASS); // 开班课不公开

        if ($categoryId > 0) {
            $query->where('category_id', $categoryId);
        }
        if ($keyword !== '') {
            $query->where('title', 'like', '%' . $keyword . '%');
        }

        $paginate = $query->order($sortField, $sortOrder)
            ->order('id', 'desc')
            ->paginate(['list_rows' => $limit, 'page' => $page]);

        /** @var array<int, \think\Model> $courses paginate()->items() 无返回值声明，这里显式标注 */
        $courses = $paginate->items();
        // 注意：paginate()->items() 返回模型对象集合，array_column 对其取值为空，须逐个读取
        $courseIds = [];
        foreach ($courses as $c) {
            $courseIds[] = (int)$c['id'];
        }

        // 分类名称映射
        $categories = $this->categoryModel->whereNull('del_time')->column('name', 'id');
        // 学习状态
        $progressMap = [];
        if ($uid > 0 && !empty($courseIds)) {
            $progressList = $this->progressModel->where('uid', $uid)
                ->whereIn('course_id', $courseIds)
                ->whereNull('del_time')
                ->select();
            foreach (($progressList ? $progressList->toArray() : []) as $p) {
                $progressMap[$p['course_id']] = $p;
            }
        }

        // 循环外一次聚合预载课时总数（course_video，一个视频即一个课时）与已学课时数，避免 N+1
        $lessonCounts = $this->lessonCountMap($courseIds);
        $learnedLessons = $this->learnedLessonMap($uid, $courseIds);
        $list = [];
        foreach ($courses as $course) {
            $cid = (int)$course['id'];
            $p = $progressMap[$cid] ?? null;
            $status = $p ? (int)$p['status'] : UserCourseProgress::STATUS_NOT_STARTED;
            $learned = $p ? (int)$p['learned_duration'] : 0;
            $duration = (int)$course['duration'];
            $list[] = [
                'id'             => $cid,
                'title'          => $course['title'],
                'type'           => $this->typeLower($course['type']),
                'type_name'      => Course::TYPE_MAP[$course['type']] ?? $course['type'],
                'category_id'    => (int)$course['category_id'],
                'category_name'  => $categories[$course['category_id']] ?? '',
                'lesson_count'   => (int)($lessonCounts[$cid] ?? 0),
                'learned_lessons'=> (int)($learnedLessons[$cid] ?? 0),
                'cover_image'    => $this->imageObj($course['cover_image']),
                'price'          => (string)$course['price'],
                'is_free'        => $course['type'] == Course::TYPE_FREE ? 1 : 0,
                'view_count'     => (int)$course['view_count'],
                'comment_count'  => (int)$course['comment_count'],
                'favorite_count' => (int)$course['favorite_count'],
                'duration'       => $duration,
                'learning_status'=> $status,
                'progress'       => $this->calcProgress($learned, $duration, $status),
            ];
        }

        return res()->success([
            'list'         => $list,
            'total'        => $paginate->total(),
            'per_page'     => $paginate->listRows(),
            'current_page' => $paginate->currentPage(),
            'last_page'    => $paginate->lastPage(),
        ]);
    }

    /**
     * 批量统计课时总数（course_video 未删除数，一个视频即一个课时），键为 course_id
     */
    private function lessonCountMap(array $courseIds): array
    {
        $map = [];
        if (empty($courseIds)) {
            return $map;
        }
        $rows = $this->videoModel->whereIn('course_id', $courseIds)->whereNull('del_time')
            ->field('course_id, count(id) as cnt')->group('course_id')->select();
        foreach (($rows ? $rows->toArray() : []) as $r) {
            $map[(int)$r['course_id']] = (int)$r['cnt'];
        }
        return $map;
    }

    /**
     * 批量统计某用户已学课时数（user_video_progress 已完成且未删除），键为 course_id
     */
    private function learnedLessonMap(int $uid, array $courseIds): array
    {
        $map = [];
        if ($uid <= 0 || empty($courseIds)) {
            return $map;
        }
        $rows = $this->videoProgressModel->where('uid', $uid)
            ->whereIn('course_id', $courseIds)
            ->where('status', UserVideoProgress::STATUS_COMPLETED)
            ->whereNull('del_time')
            ->field('course_id, count(id) as cnt')->group('course_id')->select();
        foreach (($rows ? $rows->toArray() : []) as $r) {
            $map[(int)$r['course_id']] = (int)$r['cnt'];
        }
        return $map;
    }

    // ============================================================
    // 2.3 课程详情（含浏览记录自动写入 + 免费课自动授权）
    // ============================================================

    public function getDetail(int $uid, int $courseId): CHttpResponse
    {
        $course = $this->courseModel->where('id', $courseId)
            ->whereNull('del_time')
            ->find();
        if (empty($course)) {
            return res()->fail('课程不存在或已下架', CourseErrorCode::COURSE_NOT_FOUND);
        }
        $course = $course->toArray();

        // 开班课：仅分销员可见。
        // 注意：准入以「是否为分销员」为准（与 CourseClassService::list、canWatchFull 口径一致）；
        // per-course 权益行仅作「分销开通」来源记录，缺失时（成为分销员后才上架新课、后台手动设置、
        // 权益曾被回收后恢复身份）幂等补发，不能用权益行是否存在判断身份——否则分销员会被误报。
        if ($course['type'] == Course::TYPE_OPEN_CLASS) {
            if ($uid <= 0 || !$this->isDistributor($uid)) {
                return res()->fail('请先成为分销员', CourseErrorCode::NOT_DISTRIBUTOR);
            }
            if (empty($this->getValidBenefit($uid, $courseId))) {
                $this->grantDistributorBenefit($uid, $courseId);
            }
        }

        // 免费课：访问即自动授权（source=free）
        if ($course['type'] == Course::TYPE_FREE && $uid > 0) {
            $this->grantFreeBenefit($uid, $courseId);
        }
        // 自动写入浏览记录
        if ($uid > 0) {
            $this->addBrowse($uid, $courseId);
        }

        // 章节树
        $chapters = $this->chapterModel->where('course_id', $courseId)
            ->whereNull('del_time')
            ->order('sort', 'asc')->order('id', 'asc')
            ->field('id,title,is_trial')
            ->select();
        $chapters = !empty($chapters) ? $chapters->toArray() : [];

        // 该用户视频进度
        $videoProgressMap = [];
        if ($uid > 0) {
            $vp = $this->videoProgressModel->where('uid', $uid)
                ->where('course_id', $courseId)
                ->whereNull('del_time')
                ->select();
            foreach (($vp ? $vp->toArray() : []) as $v) {
                $videoProgressMap[$v['video_id']] = $v;
            }
        }

        foreach ($chapters as &$ch) {
            $ch['is_trial'] = 0; // 文档约定：章节试看字段已废弃，恒为 0
            $videos = $this->videoModel->where('chapter_id', $ch['id'])
                ->whereNull('del_time')
                ->order('sort', 'asc')->order('id', 'asc')
                ->field('id,title,cover_image,duration,trial_seconds')
                ->select();
            $videos = !empty($videos) ? $videos->toArray() : [];
            foreach ($videos as &$v) {
                $vpRow = $videoProgressMap[$v['id']] ?? null;
                $trial = $this->effectiveTrialSeconds($v, $course);
                $v['cover_image'] = $this->imageObj($v['cover_image']);
                $v['trial_seconds'] = (int)$v['trial_seconds'];
                $v['is_trial'] = $trial > 0 ? 1 : 0;
                $v['learned'] = $vpRow && (int)$vpRow['status'] == UserVideoProgress::STATUS_COMPLETED ? 1 : 0;
                $v['learned_duration'] = $vpRow ? (int)$vpRow['watched_duration'] : 0;
                $vDuration = (int)$v['duration'];
                $v['progress'] = $vDuration > 0 ? max(0, min(100, (int)round((int)($vpRow['watched_duration'] ?? 0) / $vDuration * 100))) : 0;
            }
            unset($v);
            $ch['videos'] = $videos;
        }
        unset($ch);

        // 当前学习视频（断点续播定位）
        $currentVideo = $this->getCurrentVideo($uid, $courseId);

        // 权限态
        $benefit = $uid > 0 ? $this->getValidBenefit($uid, $courseId) : null;
        $canWatchFull = $course['type'] == Course::TYPE_FREE
            || !empty($benefit)
            || ($course['type'] == Course::TYPE_OPEN_CLASS && $uid > 0 && $this->isDistributor($uid));
        $purchased = !empty($benefit) && $benefit['source'] == \app\common\model\course\UserCourseBenefit::SOURCE_BUY;
        $redeemed = !empty($benefit) && $benefit['source'] == \app\common\model\course\UserCourseBenefit::SOURCE_REDEEM;
        $trialEnabled = $this->courseHasTrial($courseId, $course);

        // 按钮状态机
        $button = $this->buildButton($course, $uid, $benefit);

        // 评论汇总
        $comments = $this->commentSummary($courseId);

        // 排行榜名次
        $rank = $this->courseRank($courseId);

        // 收藏态
        $isFavorite = 0;
        if ($uid > 0) {
            $isFavorite = $this->favoriteModel->where('uid', $uid)
                ->where('course_id', $courseId)
                ->whereNull('del_time')->count() ? 1 : 0;
        }

        // 课程级学习状态
        $progress = $this->progressModel->where('uid', $uid)
            ->where('course_id', $courseId)
            ->whereNull('del_time')->find();
        $learningStatus = $progress ? (int)$progress['status'] : UserCourseProgress::STATUS_NOT_STARTED;
        $learnedDuration = $progress ? (int)$progress['learned_duration'] : 0;

        $permission = [
            'access'        => $canWatchFull ? 1 : 0,
            'access_name'   => $canWatchFull ? '已解锁' : '未解锁',
            'purchased'     => $purchased ? 1 : 0,
            'redeemed'      => $redeemed ? 1 : 0,
            'is_distributor'=> ($uid > 0 && $this->isDistributor($uid)) ? 1 : 0,
            'trial_enabled' => $trialEnabled ? 1 : 0,
            'trial_mode'    => (string)($course['trial_mode'] ?? ''),
            'trial_value'   => (int)($course['trial_value'] ?? 0),
            'button'        => $button,
        ];

        $data = [
            'id'             => $courseId,
            'title'          => $course['title'],
            'type'           => $this->typeLower($course['type']),
            'type_name'      => Course::TYPE_MAP[$course['type']] ?? $course['type'],
            'category_id'    => (int)$course['category_id'],
            'category_name'  => $this->categoryModel->where('id', $course['category_id'])->value('name') ?: '',
            'lesson_count'    => (int)$this->videoModel->where('course_id', $courseId)->whereNull('del_time')->count(),
            'learned_lessons' => $uid > 0 ? (int)$this->videoProgressModel->where('uid', $uid)->where('course_id', $courseId)->where('status', UserVideoProgress::STATUS_COMPLETED)->whereNull('del_time')->count() : 0,
            'cover_image'    => $this->imageObj($course['cover_image']),
            'intro'          => $course['intro'] ?? '',
            'price'          => (string)$course['price'],
            'view_count'     => (int)$course['view_count'],
            'comment_count'  => (int)$course['comment_count'],
            'favorite_count' => (int)$course['favorite_count'],
            'duration'       => (int)$course['duration'],
            'points'         => (int)$course['points'],
            'related_goods'  => $this->relatedGoods($course['related_goods_ids'] ?? []),
            'chapters'       => $chapters,
            'current_video'  => $currentVideo,
            'permission'     => $permission,
            'learning_status'=> $learningStatus,
            'progress'       => $this->calcProgress($learnedDuration, (int)$course['duration'], $learningStatus),
            'comments'       => $comments,
            'rank'           => $rank,
            'is_favorite'    => $isFavorite,
        ];
        return res()->success($data);
    }

    private function grantFreeBenefit(int $uid, int $courseId): void
    {
        try {
            $exists = $this->benefitModel->where('uid', $uid)
                ->where('course_id', $courseId)
                ->whereNull('del_time')->find();
            if (!empty($exists)) {
                if ((int)$exists['status'] != \app\common\model\course\UserCourseBenefit::STATUS_VALID
                    || $exists['source'] != \app\common\model\course\UserCourseBenefit::SOURCE_FREE) {
                    $exists->save([
                        'status' => \app\common\model\course\UserCourseBenefit::STATUS_VALID,
                        'source' => \app\common\model\course\UserCourseBenefit::SOURCE_FREE,
                        'source_sn' => '',
                        'update_time' => msectime(),
                    ]);
                }
                return;
            }
            $now = msectime();
            $this->benefitModel->insertAuto([
                'uid' => $uid, 'course_id' => $courseId,
                'source' => \app\common\model\course\UserCourseBenefit::SOURCE_FREE,
                'source_sn' => '', 'status' => \app\common\model\course\UserCourseBenefit::STATUS_VALID,
                'expire_time' => 0, 'create_time' => $now, 'update_time' => $now,
            ]);
        } catch (\Throwable $e) {
            setErrLog('免费课自动授权失败 uid=' . $uid . ' course=' . $courseId, $e);
        }
    }

    /**
     * 开通/恢复「开班课」学习权益（source=distributor，幂等）。
     *
     * 背景：开班课准入以「是否为分销员」为准（与 CourseClassService::list、canWatchFull 口径一致），
     * per-course 权益行仅作来源记录。但权益行可能因以下原因缺失：成为分销员后才上架开新课、
     * 通过后台手动设置为分销员（未走 DistributorService::grantOpenClassBenefits）、权益曾被回收后恢复身份。
     * 此时应补发而不是拦截，否则分销员会被误报「您当前不是分销员」。
     */
    private function grantDistributorBenefit(int $uid, int $courseId): void
    {
        try {
            $exists = $this->benefitModel->where('uid', $uid)
                ->where('course_id', $courseId)
                ->whereNull('del_time')->find();
            if (!empty($exists)) {
                if ((int)$exists['status'] != \app\common\model\course\UserCourseBenefit::STATUS_VALID
                    || $exists['source'] != \app\common\model\course\UserCourseBenefit::SOURCE_DISTRIBUTOR) {
                    $exists->save([
                        'status' => \app\common\model\course\UserCourseBenefit::STATUS_VALID,
                        'source' => \app\common\model\course\UserCourseBenefit::SOURCE_DISTRIBUTOR,
                        'source_sn' => '',
                        'update_time' => msectime(),
                    ]);
                }
                return;
            }
            $now = msectime();
            $this->benefitModel->insertAuto([
                'uid' => $uid, 'course_id' => $courseId,
                'source' => \app\common\model\course\UserCourseBenefit::SOURCE_DISTRIBUTOR,
                'source_sn' => '', 'status' => \app\common\model\course\UserCourseBenefit::STATUS_VALID,
                'expire_time' => 0, 'create_time' => $now, 'update_time' => $now,
            ]);
        } catch (\Throwable $e) {
            setErrLog('开班课权益自动开通失败 uid=' . $uid . ' course=' . $courseId, $e);
        }
    }

    private function addBrowse(int $uid, int $courseId): void
    {
        try {
            $now = msectime();
            $row = $this->browseModel->where('uid', $uid)
                ->where('course_id', $courseId)
                ->whereNull('del_time')->find();
            if (!empty($row)) {
                // user_course_browse 无 update_time 列，避免写入幽灵字段
                $row->save(['browse_time' => $now]);
            } else {
                // 可能被软删除过，更新 del_time 复位
                $deleted = $this->browseModel->where('uid', $uid)
                    ->where('course_id', $courseId)->whereNotNull('del_time')->find();
                if (!empty($deleted)) {
                    $deleted->save(['del_time' => null, 'browse_time' => $now, 'create_time' => $now]);
                } else {
                    $this->browseModel->insertAuto([
                        'uid' => $uid, 'course_id' => $courseId,
                        'browse_time' => $now, 'create_time' => $now,
                    ]);
                }
            }
        } catch (\Throwable $e) {
            setErrLog('写入课程浏览记录失败', $e);
        }
    }

    private function getCurrentVideo(int $uid, int $courseId): ?array
    {
        if ($uid <= 0) {
            return null;
        }
        // 注意：user_video_progress 表没有 chapter_id 列（见 sql/course_module.sql / feature_2601.sql 建表语句），
        // 章节归属必须从 course_video 反查；把 chapter_id 写进 field() 会报 Unknown column 'chapter_id'。
        // 学习中且 position 最大的视频
        $row = $this->videoProgressModel->where('uid', $uid)
            ->where('course_id', $courseId)
            ->where('status', UserVideoProgress::STATUS_LEARNING)
            ->whereNull('del_time')
            ->order('position', 'desc')->order('update_time', 'desc')
            ->field('video_id,position')->find();
        if (empty($row)) {
            // 首个未完成视频
            $row = $this->videoProgressModel->where('uid', $uid)
                ->where('course_id', $courseId)
                ->where('status', '<>', UserVideoProgress::STATUS_COMPLETED)
                ->whereNull('del_time')
                ->order('id', 'asc')->field('video_id,position')->find();
        }
        if (empty($row)) {
            // 全部完成：取最近学习的一条
            $row = $this->videoProgressModel->where('uid', $uid)
                ->where('course_id', $courseId)
                ->whereNull('del_time')->order('id', 'desc')
                ->field('video_id,position')->find();
        }
        if (empty($row)) {
            return null;
        }

        $videoId = (int)$row['video_id'];
        // 章节归属从 course_video 反查（视频若已被软删，chapter_id 取 0，不影响前端按 video_id 定位）
        $chapterId = (int)$this->videoModel->where('id', $videoId)->value('chapter_id');

        return [
            'video_id'   => $videoId,
            'chapter_id' => $chapterId,
            'position'   => (int)$row['position'],
        ];
    }

    private function courseHasTrial(int $courseId, array $course): bool
    {
        if (($course['trial_mode'] ?? '') === Course::TRIAL_MODE_SECOND && (int)($course['trial_value'] ?? 0) > 0) {
            return true;
        }
        $cnt = $this->videoModel->where('course_id', $courseId)
            ->where('trial_seconds', '>', 0)
            ->whereNull('del_time')->count();
        return $cnt > 0;
    }

    private function buildButton(array $course, int $uid, $benefit): array
    {
        if ((int)$course['status'] != Course::STATUS_ENABLED) {
            return ['type' => 'not_sale', 'text' => '已下架', 'price' => (string)$course['price']];
        }
        if ($course['type'] == Course::TYPE_OPEN_CLASS) {
            if ($uid <= 0 || !$this->isDistributor($uid)) {
                return ['type' => 'open_class', 'text' => '请先成为分销员', 'price' => '0.00'];
            }
            return ['type' => 'learn', 'text' => '继续学习', 'price' => '0.00'];
        }
        if ($course['type'] == Course::TYPE_FREE) {
            return ['type' => 'learn', 'text' => '继续学习', 'price' => '0.00'];
        }
        // PAID
        if (!empty($benefit)) {
            return ['type' => 'learn', 'text' => '继续学习', 'price' => (string)$course['price']];
        }
        return ['type' => 'buy', 'text' => '立即购买', 'price' => (string)$course['price']];
    }

    private function commentSummary(int $courseId): array
    {
        $total = $this->commentModel->where('course_id', $courseId)
            ->where('status', CourseComment::STATUS_PASS)
            ->whereNull('del_time')->count();
        $good = $this->commentModel->where('course_id', $courseId)
            ->where('status', CourseComment::STATUS_PASS)
            ->where('score', '>=', 4)
            ->whereNull('del_time')->count();
        $rate = $total > 0 ? (int)round($good / $total * 100) : 0;
        return ['count' => (int)$total, 'good_rate' => $rate];
    }

    private function courseRank(int $courseId): int
    {
        $course = $this->courseModel->where('id', $courseId)->whereNull('del_time')->field('view_count')->find();
        if (empty($course)) {
            return 0;
        }
        $cnt = $this->courseModel->where('status', Course::STATUS_ENABLED)
            ->where('type', '<>', Course::TYPE_OPEN_CLASS) // 开班课不进排行榜，名次口径与 §2.4 一致
            ->whereNull('del_time')
            ->where('view_count', '>', (int)$course['view_count'])
            ->count();
        return (int)$cnt + 1;
    }

    private function relatedGoods(array $goodsIds): array
    {
        if (empty($goodsIds)) {
            return [];
        }
        try {
            $rows = (new \app\common\model\mall\MallGoods())
                ->whereIn('id', $goodsIds)
                ->where('status', 1)
                ->field('id,title,image,price')
                ->select();
            $rows = !empty($rows) ? $rows->toArray() : [];
            $list = [];
            foreach ($rows as $g) {
                $list[] = [
                    'id'    => (int)$g['id'],
                    'title' => $g['title'],
                    'image' => $this->imageObj($g['image']),
                    'price' => (string)($g['price'] ?? '0.00'),
                ];
            }
            return $list;
        } catch (\Throwable $e) {
            return [];
        }
    }

    // ============================================================
    // 2.4 课程排行榜
    // ============================================================

    public function getRanking(int $limit = 10): CHttpResponse
    {
        $limit = min(max($limit, 1), 100);
        $courses = $this->courseModel
            ->where('status', Course::STATUS_ENABLED)
            ->where('type', '<>', Course::TYPE_OPEN_CLASS) // 开班课不公开，不进排行榜（与课程列表口径一致）
            ->whereNull('del_time')
            ->order('view_count', 'desc')
            ->order('publish_time', 'desc')
            ->limit($limit)
            ->field('id,title,type,category_id,cover_image,view_count,comment_count,favorite_count,duration,price')
            ->select();
        $courses = !empty($courses) ? $courses->toArray() : [];
        $categories = $this->categoryModel->whereNull('del_time')->column('name', 'id');
        // 批量预载课时总数（course_video），排行榜 limit 最大 100，避免 N+1
        $rankCourseIds = array_column($courses, 'id');
        $lessonCounts = $this->lessonCountMap($rankCourseIds);
        $list = [];
        foreach ($courses as $i => $course) {
            $cid = (int)$course['id'];
            $list[] = [
                'rank'           => $i + 1,
                'id'             => $cid,
                'title'          => $course['title'],
                'type'           => $this->typeLower($course['type']),
                'type_name'      => Course::TYPE_MAP[$course['type']] ?? $course['type'],
                // 售价（type=paid 生效；免费课为 0.00）：字符串两位小数，与课程列表/详情口径一致
                'price'          => (string)$course['price'],
                'category_name'  => $categories[$course['category_id']] ?? '',
                'lesson_count'   => (int)($lessonCounts[$cid] ?? 0),
                'cover_image'    => $this->imageObj($course['cover_image']),
                'view_count'     => (int)$course['view_count'],
                'comment_count'  => (int)$course['comment_count'],
                'favorite_count' => (int)$course['favorite_count'],
            ];
        }
        return res()->success(['list' => $list, 'total' => count($list)]);
    }

    // ============================================================
    // 2.5 课程 Banner（复用 picture 表，type=4）
    // ============================================================

    public function getBanner(): CHttpResponse
    {
        $type = 4;
        try {
            $list = (new \app\common\model\Picture())
                ->alias('p')
                ->join(['picture_lng' => 'pi'], 'pi.picture_id = p.id', 'left')
                ->where('p.type', $type)
                ->where('pi.status', 1)
                ->whereNull('p.del_time')
                ->order('p.sort', 'desc')->order('pi.create_time', 'desc')
                ->field('p.id, pi.title_img, pi.title, pi.url, pi.to_id, pi.module')
                ->select();
            $list = !empty($list) ? $list->toArray() : [];
            $result = [];
            foreach ($list as $item) {
                $linkType = (string)($item['module'] ?? '');
                if (!in_array($linkType, ['course', 'category', 'url', 'none'])) {
                    $linkType = 'none';
                }
                $linkValue = $linkType == 'url' ? (string)($item['url'] ?? '') : (string)($item['to_id'] ?? '');
                $result[] = [
                    'id'         => (int)$item['id'],
                    'image'      => $this->imageObj($item['title_img']),
                    'title'      => (string)($item['title'] ?? ''),
                    'link_type'  => $linkType,
                    'link_value' => $linkValue,
                    'sort'       => (int)($item['sort'] ?? 0),
                ];
            }
            return res()->success(['list' => $result]);
        } catch (\Throwable $e) {
            Log::error('课程Banner查询失败：' . $e->getMessage());
            return res()->success(['list' => []]);
        }
    }

    // ============================================================
    // 3.1 播放信息（含试看/断点）
    // ============================================================

    public function getPlayInfo(int $uid, int $videoId): CHttpResponse
    {
        if ($uid <= 0) {
            return res()->fail('请先登录', CourseErrorCode::NOT_LOGGED_IN);
        }
        $video = $this->videoModel->where('id', $videoId)->whereNull('del_time')->find();
        if (empty($video)) {
            return res()->fail('视频不存在', CourseErrorCode::COURSE_NOT_FOUND);
        }
        // 保留模型实例：isPlayable() 是 CourseVideo 的模型方法而非数据字段，
        // toArray() 之后不可再写 $video['isPlayable']()（会抛 Undefined array key）。
        $videoModel = $video;
        // 统一补齐流程中会用到的键，避免缺列/漏选字段导致 Undefined array key；
        // 默认值一律取最保守值（0/空串/空数组），保证后续校验 fail-closed，不会误放开播放权限。
        $video = array_merge([
            'id'               => $videoId,
            'course_id'        => 0,
            'chapter_id'       => 0,
            'title'            => '',
            'duration'         => 0,
            'sort'             => 0,
            'trial_seconds'    => 0,
            'transcode_status' => 0,
            'audit_status'     => 0,
            'play_url'         => '',
            'definitions'      => [],
            'vod_video_id'     => '',
        ], $video->toArray());
        $course = $this->courseModel->where('id', $video['course_id'])->whereNull('del_time')->find();
        if (empty($course)) {
            return res()->fail('课程不存在或已下架', CourseErrorCode::COURSE_NOT_FOUND);
        }
        $course = $course->toArray();
        // course.type 是字符串枚举（FREE/PAID/OPEN_CLASS…），缺省用 '' 兜底：
        // 既不匹配任何类型（fail-closed），也不改变正常值的大小写/类型语义。
        $courseType = (string)($course['type'] ?? '');

        // 开班课：仅分销员可播。准入以「是否为分销员」为准（同 getDetail 口径）；
        // 权益行缺失时幂等补发后继续，不拦截——避免分销员被误报「您当前不是分销员」。
        if ($courseType == Course::TYPE_OPEN_CLASS) {
            if (!$this->isDistributor($uid)) {
                return res()->fail('请先成为分销员', CourseErrorCode::NOT_DISTRIBUTOR);
            }
            if (empty($this->getValidBenefit($uid, $course['id']))) {
                $this->grantDistributorBenefit($uid, $course['id']);
            }
        }

        // 视频可播校验：仅「转码完成 + 审核通过」才下发地址（单一事实来源＝模型方法）。
        // 属性缺失时 isPlayable() 返回 false，按「不可播放」处理（fail-closed，不会误放行）。
        if (!$videoModel->isPlayable()) {
            return res()->fail('视频暂不可播放', CourseErrorCode::COURSE_NOT_FOUND);
        }

        $canFull = $courseType == Course::TYPE_FREE
            || !empty($this->getValidBenefit($uid, $course['id']))
            || ($courseType == Course::TYPE_OPEN_CLASS && $this->isDistributor($uid));

        $trial = $canFull ? 0 : $this->effectiveTrialSeconds($video, $course);

        // 无完整权限且无可试看：绝不下发空 play_url
        // 注意：40101 在本模块专指「未登录」（与中间件 10000、前端 40101→请先登录 映射保持一致），
        // 「未购买/无试看」改用独立码 40105，避免前端把已登录用户的权限不足误报为「请先登录」。
        // （技术设计文档曾将 40101 记作 NOT_PURCHASED，此处与 PRD/前端映射对齐，详见诊断说明）
        if (!$canFull && $trial <= 0) {
            return res()->fail('您尚未购买该课程，无法播放', CourseErrorCode::NOT_PURCHASED);
        }

        // 试看额度校验：试看拿到的仍是完整剧集直链（VOD 不按秒截断，trial_limit 仅前端约束），
        // 额度用尽后不再重复下发地址，抬高「一次试看=看全片」的成本。
        // 注：根治需在 VOD 侧配置试看/改用播放器凭证，本校验为服务端兜底。
        if (!$canFull && $trial > 0) {
            $trialWatched = (int)$this->videoProgressModel->where('uid', $uid)
                ->where('video_id', $videoId)->whereNull('del_time')->value('watched_duration');
            if ($trialWatched >= $trial) {
                return res()->fail('试看已结束，购买后可继续观看', CourseErrorCode::NOT_PURCHASED);
            }
        }

        // 有播放资格时才解析地址（避免无权限请求白白调用 VOD 接口）
        $resolved = ($canFull || $trial > 0) ? $this->resolvePlayUrl($video) : ['play_url' => '', 'definitions' => []];
        // 播放地址/清晰度列表统一改写为 CDN 域名（指向 OSS 源站时生效；VOD 自有域名不受影响），
        // 签名参数（auth_key / Expires / OSSAccessKeyId / Signature 等）随 query 原样保留透传。
        $playUrl  = ossUrlToCdn((string)($resolved['play_url'] ?? ''));
        $defList  = (array)($resolved['definitions'] ?? []);
        foreach ($defList as &$defRow) {
            if (isset($defRow['file_url'])) {
                $defRow['file_url'] = ossUrlToCdn((string)$defRow['file_url']);
            }
        }
        unset($defRow);
        $vp = $this->videoProgressModel->where('uid', $uid)
            ->where('video_id', $videoId)->whereNull('del_time')->find();
        $resume = $vp ? (int)($vp['position'] ?? 0) : 0;

        // 下一集
        $next = $this->videoModel->where('course_id', $video['course_id'])
            ->where('sort', '>', $video['sort'])
            ->whereNull('del_time')
            ->order('sort', 'asc')->order('id', 'asc')
            ->field('id,title')->find();
        $nextVideo = !empty($next)
            ? ['id' => (int)($next['id'] ?? 0), 'title' => (string)($next['title'] ?? '')]
            : new \stdClass();

        return res()->success([
            'video_id'        => $videoId,
            'course_id'       => (int)$video['course_id'],
            'chapter_id'      => (int)$video['chapter_id'],
            'title'           => $video['title'],
            'duration'        => (int)$video['duration'],
            // 有权益 或 命中试看配置时下发地址；两者都不满足时已在上面按 NOT_PURCHASED(40105) 拦截，不会走到这里
            'play_url'        => $playUrl,
            // 试看视频同样需要可播源：播放器多从 definition_list 取清晰度列表，
            // 仅 canFull 时填充会导致「已授予试看却无源可播」。这里对 $trial>0 一并填充。
            'definition_list' => ($canFull || $trial > 0)
                ? (!empty($defList)
                    ? $defList
                    : ($playUrl ? [['name' => '原画', 'url' => $playUrl]] : []))
                : [],
            'is_trial'        => $trial > 0 ? 1 : 0,
            'trial_limit'     => $trial,
            'trial_end'       => $trial,
            'resume_position' => $resume,
            'next_video'      => $nextVideo,
        ]);
    }

    // ============================================================
    // 3.1.1 播放地址解析：服务端短缓存 + 临近过期刷新
    // ============================================================

    /**
     * 解析播放地址（短缓存 + 临近过期刷新 + 失败回退）
     *
     * 背景（为什么不能直接用库里的 play_url）：
     *   VOD 下发的播放地址带签名（Expires/OSSAccessKeyId/Signature 或 auth_key），
     *   实测有效期约 1 小时。若把它当作静态数据长期存库复用，用户端会拿到已过期地址而无法播放。
     * 为什么不能每次都实时拉取：
     *   签名参数变化会让 CDN 缓存键（默认含 query string）随之变化 → 缓存未命中 → 回源，
     *   视频体积大、HLS 切片多，回源成本与延迟都会显著上升。
     * 折中（本方案）：
     *   按 videoId 缓存播放地址，TTL 内复用同一地址（地址稳定 → CDN 命中）；
     *   超过 TTL 或临近鉴权过期时再向 VOD 重新获取（地址不过期）。
     * 配合阿里云侧「域名 → 缓存配置 → 过滤参数（忽略/保留参数）」，可让签名变化不影响缓存键，
     * 命中率与地址是否变化彻底解耦。
     *
     * @param array $video course_video 记录（已 toArray）
     * @return array{play_url:string,definitions:array}
     */
    private function resolvePlayUrl(array $video): array
    {
        $dbUrl  = (string)($video['play_url'] ?? '');
        $dbDefs = is_array($video['definitions'] ?? null) ? $video['definitions'] : [];
        $vodId  = (string)($video['vod_video_id'] ?? '');
        $ttl    = $this->playUrlTtl();

        // 无 VOD 视频ID（后台手工录入地址）：无法刷新，直接返回库值
        if ($vodId === '') {
            return ['play_url' => $dbUrl, 'definitions' => $dbDefs];
        }

        $key    = self::PLAY_URL_CACHE_PREFIX . (int)$video['id'];
        $cached = $this->playUrlCache($key);

        // 缓存新鲜：直接复用（保证同一时段内地址稳定，CDN 命中）
        if (!empty($cached['play_url']) && (time() - (int)($cached['ts'] ?? 0)) < $ttl) {
            return [
                'play_url'    => (string)$cached['play_url'],
                'definitions' => (array)($cached['definitions'] ?? []),
            ];
        }

        // 缓存缺失或已过期：向 VOD 重新获取
        try {
            $info = (new AliyunVodService())->getPlayInfo($vodId);
        } catch (\Throwable $e) {
            Log::warning('[course] 播放地址刷新失败，使用兜底地址 video=' . (int)$video['id'] . '：' . $e->getMessage());
            // 兜底：优先用略旧的缓存（VOD 异常时仍能播），其次库值
            return [
                'play_url'    => (string)($cached['play_url'] ?? $dbUrl),
                'definitions' => (array)($cached['definitions'] ?? $dbDefs),
            ];
        }

        if (empty($info['play_url'])) {
            return ['play_url' => $dbUrl, 'definitions' => $dbDefs];
        }

        $this->savePlayUrlCache($key, (string)$info['play_url'], (array)($info['definitions'] ?? []));

        // 回写库：保证后台展示与其它链路一致（仅在地址变化时写，避免无谓更新）
        if ((string)$info['play_url'] !== $dbUrl) {
            try {
                $this->videoModel->where('id', (int)$video['id'])->save([
                    'play_url'    => (string)$info['play_url'],
                    'definitions' => empty($info['definitions'])
                        ? ''
                        : json_encode($info['definitions'], JSON_UNESCAPED_UNICODE),
                    'update_time' => msectime(),
                ]);
            } catch (\Throwable $e) {
                Log::warning('[course] 播放地址回写失败 video=' . (int)$video['id'] . '：' . $e->getMessage());
            }
        }

        return ['play_url' => (string)$info['play_url'], 'definitions' => (array)($info['definitions'] ?? [])];
    }

    /** 播放地址缓存有效期（秒），并受鉴权有效期约束（不超过其一半，避免下发临界过期地址） */
    private function playUrlTtl(): int
    {
        $ttl        = max(60, (int)config('vod.play_url_ttl', 3600));
        $authExpire = max(0, (int)config('vod.auth_expire', 0));
        if ($authExpire > 0) {
            $ttl = min($ttl, (int)floor($authExpire / 2));
        }
        return $ttl;
    }

    private function playUrlCache(string $key): ?array
    {
        try {
            $raw = Redis::get($key);
        } catch (\Throwable $e) {
            Log::warning('[course] 播放地址缓存读取失败：' . $e->getMessage());
            return null;
        }
        if (!$raw) {
            return null;
        }
        $data = json_decode((string)$raw, true);
        return is_array($data) ? $data : null;
    }

    /** Redis 过期时间设为逻辑 TTL 的 2 倍：VOD 异常时仍可短暂复用旧地址降级 */
    private function savePlayUrlCache(string $key, string $playUrl, array $definitions): void
    {
        $payload = [
            'play_url'    => $playUrl,
            'definitions' => $definitions,
            'ts'          => time(),
        ];
        try {
            Redis::setex($key, $this->playUrlTtl() * 2, json_encode($payload, JSON_UNESCAPED_UNICODE));
        } catch (\Throwable $e) {
            Log::warning('[course] 播放地址缓存写入失败：' . $e->getMessage());
        }
    }

    // ============================================================
    // 3.2 播放进度上报
    // ============================================================

    public function reportProgress(int $uid, int $videoId, int $courseId, int $position = 0, int $durationDelta = 0, string $event = 'heartbeat', int $isFinish = 0): CHttpResponse
    {
        if ($uid <= 0) {
            return res()->fail('请先登录');
        }
        $video = $this->videoModel->where('id', $videoId)->whereNull('del_time')->find();
        if (empty($video)) {
            return res()->fail('视频不存在', CourseErrorCode::COURSE_NOT_FOUND);
        }
        $video = $video->toArray();
        if ((int)$video['course_id'] !== $courseId) {
            return res()->fail('视频与课程不匹配', CourseErrorCode::COURSE_NOT_FOUND);
        }
        $course = $this->courseModel->where('id', $courseId)->whereNull('del_time')->find();
        if (empty($course)) {
            return res()->fail('课程不存在或已下架', CourseErrorCode::COURSE_NOT_FOUND);
        }
        $course = $course->toArray();

        // 防刷：真实时长增量限幅
        $delta = max(0, min((int)$durationDelta, self::MAX_DURATION_DELTA));

        $now = msectime();
        $result = null;
        // P0：同一 (uid, course) 的上报串行化（消除首报间隙锁死锁 + 完成判定快照互不可见）；
        // P1 的「提交后回读」也在锁内执行，保证「响应顺序 = 提交顺序」，最后返回的响应一定与库内一致。
        $lockToken = $this->acquireReportLock($uid, $courseId);
        try {
            Db::transaction(function () use ($uid, $videoId, $courseId, $position, $delta, $event, $isFinish, $video, $course, $now, &$result, &$videoStatus, &$isCompleted, &$finishedVideos, &$totalVideos) {
                // 视频级进度
                $vp = $this->videoProgressModel->where('uid', $uid)
                    ->where('video_id', $videoId)->whereNull('del_time')->lock(true)->find();
                $videoDuration = (int)$video['duration'];
                $finishByEvent = $isFinish == 1 || $event == 'finish';

                if (empty($vp)) {
                    $watched = $delta;
                    if ($finishByEvent) {
                        $watched = max($watched, $videoDuration);
                    }
                    // 完成判定：客户端 finish 标志 / 观看量达到阈值 / 播放位置到达片尾（剩余秒数；服务端兜底，
                    // 避免 finish 报文丢失导致该视频永远停在「学习中」而整课无法完课）
                    $tailReached = $this->reachedTail(max($position, 0), $videoDuration);
                    $isCompleted = $finishByEvent
                        || $this->reachedFinishRatio($watched, $videoDuration)
                        || $tailReached;
                    if ($tailReached) {
                        // 片尾判定完成时对齐展示口径（与 finish 分支一致），否则视频进度会停在覆盖率数值
                        $watched = max($watched, $videoDuration);
                    }
                    $videoStatus = $isCompleted ? UserVideoProgress::STATUS_COMPLETED : UserVideoProgress::STATUS_LEARNING;
                    $this->videoProgressModel->insertAuto([
                        'uid' => $uid, 'course_id' => $courseId, 'video_id' => $videoId,
                        'watched_duration' => $watched,
                        'position' => max($position, 0),
                        'last_position' => max($position, 0),
                        'status' => $videoStatus,
                        'finish_time' => $isCompleted ? $now : 0,
                        'create_time' => $now, 'update_time' => $now,
                    ]);
                } else {
                    $watched = (int)$vp['watched_duration'] + $delta;
                    if ($finishByEvent) {
                        $watched = max($watched, $videoDuration);
                    }
                    // 完成状态单调不可回退：历史已完成 / 本次 finish / 观看量达标 / 片尾到达 → 永久保持完成。
                    // 原实现每次心跳都无条件重算 status，导致完成后任何一次续播/回看都会把它打回
                    // 「学习中」，出现「两节都学完却只算一节」。
                    $effectivePosition = max((int)$vp['position'], $position);
                    $tailReached = $this->reachedTail($effectivePosition, $videoDuration);
                    $isCompleted = (int)$vp['status'] === UserVideoProgress::STATUS_COMPLETED
                        || $finishByEvent
                        || $this->reachedFinishRatio($watched, $videoDuration)
                        || $tailReached;
                    if ($tailReached) {
                        // 片尾判定完成时对齐展示口径（与 finish 分支一致），否则视频进度会停在覆盖率数值
                        $watched = max($watched, $videoDuration);
                    }
                    $vp->save([
                        'watched_duration' => $watched,
                        'position' => max((int)$vp['position'], $position),
                        'last_position' => max($position, 0),
                        'status' => $isCompleted ? UserVideoProgress::STATUS_COMPLETED : UserVideoProgress::STATUS_LEARNING,
                        'finish_time' => $isCompleted
                            ? ((int)$vp['finish_time'] > 0 ? (int)$vp['finish_time'] : $now)
                            : (int)$vp['finish_time'],
                        'update_time' => $now,
                    ]);
                }

                // 课程级进度（learned_lessons / status）
                $finishedVideos = $this->videoProgressModel->where('uid', $uid)
                    ->where('course_id', $courseId)
                    ->where('status', UserVideoProgress::STATUS_COMPLETED)
                    ->whereNull('del_time')->count();
                // 课程视频总数 = course_video 有效视频数（原实现误用全站进度行数，导致完课率恒不达标）
                $totalVideos = $this->videoModel->where('course_id', $courseId)
                    ->whereNull('del_time')->count();
                $courseLearned = (int)$this->videoProgressModel->where('uid', $uid)
                    ->where('course_id', $courseId)->whereNull('del_time')
                    ->sum('watched_duration');

                // 已完成状态单调不可回退：防止后续心跳/回看/旧同步把「已完成」打回「学习中」
                $cp = $this->progressModel->where('uid', $uid)
                    ->where('course_id', $courseId)->whereNull('del_time')->find();

                $courseStatus = UserCourseProgress::STATUS_NOT_STARTED;
                if ($totalVideos > 0 && $finishedVideos >= $totalVideos) {
                    $courseStatus = UserCourseProgress::STATUS_COMPLETED;
                } elseif ($finishedVideos > 0 || $courseLearned > 0) {
                    $courseStatus = UserCourseProgress::STATUS_LEARNING;
                }
                if (!empty($cp) && (int)$cp['status'] === UserCourseProgress::STATUS_COMPLETED) {
                    $courseStatus = UserCourseProgress::STATUS_COMPLETED;
                }
                $courseProgressPercent = $totalVideos > 0 ? (int)round(min($finishedVideos / $totalVideos, 1) * 100) : 0;

                if (empty($cp)) {
                    $this->progressModel->insertAuto([
                        'uid' => $uid, 'course_id' => $courseId,
                        'learned_duration' => $courseLearned,
                        'status' => $courseStatus,
                        'finish_time' => $courseStatus == UserCourseProgress::STATUS_COMPLETED ? $now : 0,
                        'create_time' => $now, 'update_time' => $now,
                    ]);
                    // 首次学习该课程：学习人数 +1（去重）
                    $this->courseModel->where('id', $courseId)->inc('view_count')->update();
                } else {
                    $cp->save([
                        'learned_duration' => $courseLearned,
                        'status' => $courseStatus,
                        'finish_time' => $courseStatus == UserCourseProgress::STATUS_COMPLETED ? ($cp['finish_time'] > 0 ? $cp['finish_time'] : $now) : $cp['finish_time'],
                        'update_time' => $now,
                    ]);
                }

                // 学习真实时长明细
                if ($delta > 0) {
                    $this->learnLogInsert($uid, $courseId, $videoId, $delta, $now);
                }

                // 完课判定：必须学完课程内「全部有效视频」才计完课并发积分。
                // 原实现存在短路分支（当前这一节播完即判全课完成），导致只学最后一节也能返积分，已移除；
                // 仅「有有效权益」的用户可计完课，试看用户仅保留进度。
                $completed = false;
                $pointsGranted = 0;
                $trainingDone = false;
                $hasRight = $course['type'] == Course::TYPE_FREE
                    || !empty($this->getValidBenefit($uid, $courseId))
                    || ($course['type'] == Course::TYPE_OPEN_CLASS && $this->isDistributor($uid));
                $allVideosFinished = $totalVideos > 0 && $finishedVideos >= $totalVideos;
                if ($hasRight && $allVideosFinished) {
                    $completed = true;
                    // 学习积分（幂等）
                    $pointsGranted = $this->grantCoursePoints($uid, $courseId, (int)$course['points'], $now);
                    // 开班课联动（口径：学完「全部启用中的开班课」即培训完成 2→3，见 completeTrainingIfAll）
                    $trainingDone = $this->completeTrainingIfAll($uid);
                }

                $result = res()->success([
                    'course_id'        => $courseId,
                    'learning_status'  => $courseStatus,
                    'course_progress'  => $courseProgressPercent,
                    'completed'        => $completed ? 1 : 0,
                    'points_granted'   => $pointsGranted,
                    'training_done'    => $trainingDone ? 1 : 0,
                    // 视频级即时状态（当次事务结果，客户端可直接打勾/自动下一集，不受课程级快照影响）
                    'video_status'     => $videoStatus,
                    'video_completed'  => $isCompleted ? 1 : 0,
                    // 课程当前完成态与已完成课时数（下方「提交后回读」覆盖，幂等、只升不降）
                    'course_completed' => $courseStatus == UserCourseProgress::STATUS_COMPLETED ? 1 : 0,
                    'learned_lessons'  => $finishedVideos,
                ], $completed ? '学习完成' : '进度已更新');
            });

            // P1：提交后回读真实状态（消除「响应与库内不一致」——并发时先提交的那条也能报出课程已完成）。
            // 回读失败不影响本次结果：事务已提交，保留事务内值。
            if ($result !== null) {
                try {
                    $cpAfter = $this->progressModel->where('uid', $uid)
                        ->where('course_id', $courseId)->whereNull('del_time')->find();
                    $doneAfter = (int)$this->videoProgressModel->where('uid', $uid)->where('course_id', $courseId)
                        ->where('status', UserVideoProgress::STATUS_COMPLETED)->whereNull('del_time')->count();
                    $data = $result->getData();
                    $data['learned_lessons'] = $doneAfter;
                    $data['course_completed'] = (!empty($cpAfter) && (int)$cpAfter['status'] === UserCourseProgress::STATUS_COMPLETED) ? 1 : 0;
                    if ($data['course_completed'] === 1) {
                        $data['learning_status'] = UserCourseProgress::STATUS_COMPLETED;
                    }
                    if ((int)$totalVideos > 0) {
                        $data['course_progress'] = (int)round(min($doneAfter / (int)$totalVideos, 1) * 100);
                    }
                    $result->setData($data);
                } catch (\Throwable $e) {
                    Log::warning('[course] 进度上报提交后回读失败：' . $e->getMessage());
                }
            }
        } catch (\Throwable $e) {
            Log::error('课程进度上报失败：' . $e->getMessage());
            return res()->fail('操作异常');
        } finally {
            $this->releaseReportLock($uid, $courseId, $lockToken);
        }
        return $result ?? res()->fail('操作异常');
    }

    private function learnLogInsert(int $uid, int $courseId, int $videoId, int $delta, int $now): void
    {
        (new \app\common\model\course\CourseLearnLog())->insertAuto([
            'uid' => $uid, 'course_id' => $courseId, 'video_id' => $videoId,
            'duration_seconds' => $delta, 'report_time' => $now, 'create_time' => $now,
        ]);
    }

    /**
     * 完课学习积分发放（幂等：唯一键 uid+course_id）
     */
    private function grantCoursePoints(int $uid, int $courseId, int $points, int $now): int
    {
        if ($points <= 0) {
            return 0;
        }
        $exist = $this->pointsLogModel->where('uid', $uid)
            ->where('course_id', $courseId)
            ->whereNull('del_time')->find();
        if (!empty($exist) && (int)$exist['status'] === CoursePointsLog::STATUS_SUCCESS) {
            return 0;
        }
        try {
            // 无缝入账现有积分账户（消费积分 coin_id=2）
            account($uid)
                ->coinId($this->pointCoinId())
                ->typeCode('coursePoint')
                ->fromId($courseId)
                ->fromUid($uid)
                ->about('课程完课奖励')
                ->send($points);
        } catch (\Throwable $e) {
            setErrLog('课程积分发放失败 uid=' . $uid . ' course=' . $courseId, $e);
            // 写失败明细（可补偿）
            try {
                $this->pointsLogModel->insertAuto([
                    'uid' => $uid, 'course_id' => $courseId, 'points' => $points,
                    'coin_id' => $this->pointCoinId(), 'type' => CoursePointsLog::TYPE_COURSE,
                    'status' => CoursePointsLog::STATUS_FAIL, 'create_time' => $now,
                ]);
            } catch (\Throwable $e2) {}
            return 0;
        }
        try {
            $this->pointsLogModel->insertAuto([
                'uid' => $uid, 'course_id' => $courseId, 'points' => $points,
                'coin_id' => $this->pointCoinId(), 'type' => CoursePointsLog::TYPE_COURSE,
                'status' => CoursePointsLog::STATUS_SUCCESS, 'create_time' => $now,
            ]);
        } catch (\Throwable $e) {}
        return $points;
    }

    /**
     * 开班课培训完成判定：学完「全部启用中的开班课（OPEN_CLASS）」即培训完成（2→3）
     *
     * 口径（2026-09-18 产品确认，替代原决策②「全部启用课程完成」）：
     *   普通课程（FREE/PAID/MEMBER_ONLY）完课不计入、也不阻塞本判定。
     * 判定实现收口在 DistributorService::openClassTrainingProgress()（单一事实来源，
     * 与手动/兜底入口 completeTraining 共用），本方法只负责「满足口径 → 推进状态」：
     *   准入不变：user_distributor.status ≥ 2（已签署待培训）即可学习开班课；
     *   完成后 status 2 → 3（已培训待考试），status ≥ 3 时幂等直接返回成功。
     * 无启用中的开班课时 finished=false → 不触发（避免 0/0 造成误判）。
     */
    private function completeTrainingIfAll(int $uid): bool
    {
        try {
            $distributorSvc = new \app\api\service\distributor\DistributorService();
            if (!$distributorSvc->openClassTrainingProgress($uid)['finished']) {
                return false;
            }
            return !$distributorSvc->completeTraining($uid)->isFail();
        } catch (\Throwable $e) {
            setErrLog('开班课培训完成判定失败 uid=' . $uid, $e);
        }
        return false;
    }

    // ============================================================
    // 3.3.1 我的课程（状态分桶）
    // ============================================================

    public function learnOverview(int $uid, int $status = -1, int $page = 1, int $limit = 10): CHttpResponse
    {
        $limit = min(max($limit, 1), 50);
        // 权益（buy/redeem/free）+ 仅试看流水 的并集
        $benefits = $this->benefitModel->where('uid', $uid)
            ->where('status', \app\common\model\course\UserCourseBenefit::STATUS_VALID)
            ->where('source', 'in', [UserCourseBenefit::SOURCE_BUY, UserCourseBenefit::SOURCE_FREE, UserCourseBenefit::SOURCE_REDEEM])
            ->whereNull('del_time')
            ->field('course_id,source,expire_time')->select();
        $benefits = !empty($benefits) ? $benefits->toArray() : [];

        // 开班课（OPEN_CLASS）的获取途径是分销员资格，不属于本列表的「试看/购买/兑换/免费」四种，
        // 故其进度行不得作为「试看」并集混入列表（否则会以 source=trial 出现在「我的课程」）。
        $openClassIds = $this->openClassCourseIds();

        $progressRows = $this->progressModel->where('uid', $uid)
            ->whereNull('del_time');
        if (!empty($openClassIds)) {
            $progressRows = $progressRows->whereNotIn('course_id', $openClassIds);
        }
        $progressRows = $progressRows->field('course_id,status,learned_duration,update_time')->select();
        $progressRows = !empty($progressRows) ? $progressRows->toArray() : [];

        // 合并课程ID
        $courseMap = [];
        foreach ($benefits as $b) {
            $cid = (int)$b['course_id'];
            $courseMap[$cid] = ['source' => $b['source'], 'expire' => (int)$b['expire_time']];
        }
        foreach ($progressRows as $p) {
            $cid = (int)$p['course_id'];
            if (!isset($courseMap[$cid])) {
                $courseMap[$cid] = ['source' => 'trial', 'expire' => 0];
            }
            $courseMap[$cid]['progress'] = $p;
        }

        // 课程信息
        $courseIds = array_keys($courseMap);
        if (empty($courseIds)) {
            return res()->success([
                'stats' => ['pending_count' => 0, 'learning_count' => 0, 'finished_count' => 0, 'total_duration' => 0, 'total_points' => 0],
                'list' => [], 'total' => 0, 'per_page' => $limit, 'current_page' => $page, 'last_page' => 1,
            ]);
        }
        $courses = $this->courseModel->whereIn('id', $courseIds)->whereNull('del_time')
            ->column('*', 'id');

        // 分类名称映射（批量预载，避免 N+1）
        $categories = $this->categoryModel->whereNull('del_time')->column('name', 'id');
        // 批量预载课时总数（course_video）与已学课时数（当前用户已完成视频）
        $lessonCounts = $this->lessonCountMap($courseIds);
        $learnedLessons = $this->learnedLessonMap($uid, $courseIds);

        // 统计（学习时长同样排除开班课，与列表口径一致；积分为账户级统计，仍按全量成功记录汇总）
        $durationQuery = $this->videoProgressModel->where('uid', $uid)->whereNull('del_time');
        if (!empty($openClassIds)) {
            $durationQuery = $durationQuery->whereNotIn('course_id', $openClassIds);
        }
        $totalDuration = (int)$durationQuery->sum('watched_duration');
        $totalPoints = (int)$this->pointsLogModel->where('uid', $uid)
            ->where('status', CoursePointsLog::STATUS_SUCCESS)->whereNull('del_time')->sum('points');

        $items = [];
        $stats = ['pending' => 0, 'learning' => 0, 'finished' => 0];
        foreach ($courseMap as $cid => $meta) {
            if (!isset($courses[$cid])) {
                continue; // 课程已下架/删除
            }
            $course = $courses[$cid];
            $p = $meta['progress'] ?? null;
            $learningStatus = $p ? (int)$p['status'] : UserCourseProgress::STATUS_NOT_STARTED;
            $learned = $p ? (int)$p['learned_duration'] : 0;
            $finishedVideos = (int)($learnedLessons[$cid] ?? 0);
            $totalVideos = (int)($lessonCounts[$cid] ?? 0);
            $duration = (int)$course['duration'];

            if ($learningStatus == UserCourseProgress::STATUS_NOT_STARTED) {
                $stats['pending']++;
            } elseif ($learningStatus == UserCourseProgress::STATUS_LEARNING) {
                $stats['learning']++;
            } else {
                $stats['finished']++;
            }

            if ($status >= 0 && $status != $learningStatus) {
                continue;
            }

            $sourceName = \app\common\model\course\UserCourseBenefit::SOURCE_MAP[$meta['source']] ?? '试看';
            if ($meta['source'] == 'trial') {
                $sourceName = '试看';
            }
            $items[] = [
                'course_id'       => $cid,
                'title'           => $course['title'],
                'category_id'     => (int)$course['category_id'],
                'category_name'   => $categories[(int)$course['category_id']] ?? '',
                'lesson_count'    => $totalVideos,
                'learned_lessons' => $finishedVideos,
                'cover_image'     => $this->imageObj($course['cover_image']),
                'type'            => $this->typeLower($course['type']),
                'type_name'       => Course::TYPE_MAP[$course['type']] ?? $course['type'],
                'is_free'         => $course['type'] == Course::TYPE_FREE ? 1 : 0,
                'price'           => (string)$course['price'],
                'learning_status' => $learningStatus,
                'progress'        => $this->calcProgress($learned, $duration, $learningStatus),
                'duration'        => $duration,
                // 模型读取器会格式化 update_time，直接 (int) 只会得到年份；last_study_time 约定为毫秒时间戳
                'last_study_time' => $p ? DateTime::rawTimestamp($p, 'update_time') : 0,
                'expire'          => (int)($meta['expire'] ?? 0),
                'source'          => $meta['source'],
                'source_name'     => $sourceName,
            ];
        }

        // 分页
        $total = count($items);
        $items = array_slice($items, ($page - 1) * $limit, $limit);

        return res()->success([
            'stats' => [
                'pending_count'  => $stats['pending'],
                'learning_count' => $stats['learning'],
                'finished_count' => $stats['finished'],
                'total_duration' => $totalDuration,
                'total_points'   => $totalPoints,
            ],
            'list' => array_values($items),
            'total' => $total,
            'per_page' => $limit,
            'current_page' => $page,
            'last_page' => max(1, ceil($total / $limit)),
        ]);
    }

    // ============================================================
    // 3.4 他们也在学
    // ============================================================

    public function learnPeers($page = 1, $limit = 10): CHttpResponse
    {
        // 每个用户取最新一条：关联子查询定位 MAX(update_time)，避免 GROUP BY 非聚合列触发 ONLY_FULL_GROUP_BY；
        // 开班课不进入公开动态——主查询与子查询都排除，避免「最新一条是开班课」的用户整体消失
        $rows = Db::table('user_video_progress')->alias('p')
            ->join(['course' => 'c'], 'c.id = p.course_id')
            ->whereNull('p.del_time')
            ->whereNull('c.del_time')
            ->where('c.type', '<>', Course::TYPE_OPEN_CLASS)
            ->whereRaw(
                'p.update_time = (SELECT MAX(p2.update_time) FROM user_video_progress p2 '
                . 'JOIN course c2 ON c2.id = p2.course_id WHERE p2.uid = p.uid AND p2.del_time IS NULL '
                . 'AND c2.del_time IS NULL AND c2.type <> ?)',
                [Course::TYPE_OPEN_CLASS]
            )
            ->field('p.uid,p.course_id,p.update_time')
            ->order('p.update_time', 'desc')
            ->page($page, $limit)
            ->select();
        $rows = !empty($rows) ? $rows->toArray() : [];

        $uids = array_column($rows, 'uid');
        $courseIds = array_column($rows, 'course_id');
        $users = !empty($uids) ? (new Users())->whereIn('id', $uids)->column('*', 'id') : [];
        $courses = !empty($courseIds) ? $this->courseModel->whereIn('id', $courseIds)->whereNull('del_time')->column('title', 'id') : [];

        $list = [];
        foreach ($rows as $r) {
            $uid = (int)$r['uid'];
            $cid = (int)$r['course_id'];
            $u = $users[$uid] ?? [];
            $nickname = $u['nick_name'] ?? ($u['username'] ?? '');
            $list[] = [
                'uid'         => $uid,
                'nickname'    => hideNickName($nickname), 
                'avatar'      => $this->imageObj($u['head_img'] ?? ''),
                'course_title'=> $courses[$cid] ?? '',
                'time_text'   => $this->learnTimeText(DateTime::rawTimestamp($r, 'update_time')),
            ];
        }
        // 去重用户数：count() 带 group 时 TP 只返回首组数量，故使用 COUNT(DISTINCT uid)；
        // 同样排除开班课（与列表口径一致，进度表无 type 列，用课程ID集合排除）
        $openClassIds = $this->openClassCourseIds();
        $totalQuery = $this->videoProgressModel->whereNull('del_time');
        if (!empty($openClassIds)) {
            $totalQuery->whereNotIn('course_id', $openClassIds);
        }
        $total = (int)$totalQuery->count('DISTINCT uid');
        $setVirTotal = (int)sysConfig('', 'set_virtotal') ?? 0; // 后台配置的在学虚拟总用户数
        $total += $setVirTotal;
        return res()->success(['list' => $list, 'total' => $total]);
    }

    // ============================================================
    // 3.5 学习积分明细
    // ============================================================

    public function pointsList(int $uid, int $page = 1, int $limit = 10): CHttpResponse
    {
        $limit = min(max($limit, 1), 50);
        $paginate = $this->pointsLogModel->where('uid', $uid)
            ->where('status', CoursePointsLog::STATUS_SUCCESS)
            ->whereNull('del_time')
            ->order('create_time', 'desc')->order('id', 'desc')
            ->paginate(['list_rows' => $limit, 'page' => $page]);
        /** @var array<int, \think\Model> $rows */
        $rows = $paginate->items();
        $courseIds = $this->pluckInt($rows, 'course_id');
        $courses = !empty($courseIds) ? $this->courseModel->whereIn('id', $courseIds)->column('title', 'id') : [];
        $list = [];
        foreach ($rows as $row) {
            $list[] = [
                'id' => (int)$row['id'],
                'course_id' => (int)$row['course_id'],
                'course_title' => $courses[$row['course_id']] ?? '',
                'points' => (int)$row['points'],
                'create_time' => DateTime::rawTimestamp($row, 'create_time'),
            ];
        }
        return res()->success([
            'list' => $list, 'total' => $paginate->total(),
            'per_page' => $paginate->listRows(), 'current_page' => $paginate->currentPage(), 'last_page' => $paginate->lastPage(),
        ]);
    }

    // ============================================================
    // 3.6 浏览记录
    // ============================================================

    public function browseList(int $uid, int $page = 1, int $limit = 10): CHttpResponse
    {
        $limit = min(max($limit, 1), 50);
        $paginate = $this->browseModel->alias('b')
            ->join(['course' => 'c'], 'c.id = b.course_id')
            ->where('b.uid', $uid)
            ->whereNull('b.del_time')
            ->where('c.status', Course::STATUS_ENABLED)
            ->whereNull('c.del_time')
            ->order('b.browse_time', 'desc')
            ->field('b.course_id,b.browse_time,c.id,c.title,c.type,c.category_id,c.cover_image,c.price,c.duration')
            ->paginate(['list_rows' => $limit, 'page' => $page]);
        /** @var array<int, \think\Model> $rows */
        $rows = $paginate->items();
        $categories = $this->categoryModel->whereNull('del_time')->column('name', 'id');
        $courseIds = $this->pluckInt($rows, 'course_id');
        // 批量预载课时总数与已学课时数，避免 N+1
        $lessonCounts = $this->lessonCountMap($courseIds);
        $learnedLessons = $this->learnedLessonMap($uid, $courseIds);
        $progressMap = [];
        if (!empty($courseIds)) {
            $pl = $this->progressModel->where('uid', $uid)->whereIn('course_id', $courseIds)->whereNull('del_time')->select();
            foreach (($pl ? $pl->toArray() : []) as $p) {
                $progressMap[$p['course_id']] = $p;
            }
        }
        $list = [];
        foreach ($rows as $row) {
            $cid = (int)$row['course_id'];
            $p = $progressMap[$cid] ?? null;
            $status = $p ? (int)$p['status'] : UserCourseProgress::STATUS_NOT_STARTED;
            $learned = $p ? (int)$p['learned_duration'] : 0;
            $duration = (int)$row['duration'];
            $list[] = [
                'course_id' => $cid,
                'title' => $row['title'],
                'cover_image' => $this->imageObj($row['cover_image']),
                'type' => $this->typeLower($row['type']),
                'type_name' => Course::TYPE_MAP[$row['type']] ?? $row['type'],
                'category_name' => $categories[$row['category_id']] ?? '',
                'lesson_count'  => (int)($lessonCounts[$cid] ?? 0),
                'learned_lessons' => (int)($learnedLessons[$cid] ?? 0),
                'is_free' => $row['type'] == Course::TYPE_FREE ? 1 : 0,
                'price' => (string)$row['price'],
                'duration' => $duration,
                'learning_status' => $status,
                'progress' => $this->calcProgress($learned, $duration, $status),
                'browse_time' => (int)$row['browse_time'],
            ];
        }
        return res()->success([
            'list' => $list, 'total' => $paginate->total(),
            'per_page' => $paginate->listRows(), 'current_page' => $paginate->currentPage(), 'last_page' => $paginate->lastPage(),
        ]);
    }

    // ============================================================
    // 第八章 评论
    // ============================================================

    public function commentList(int $courseId, int $page = 1, int $limit = 10): CHttpResponse
    {
        $limit = min(max($limit, 1), 50);
        $paginate = $this->commentModel->where('course_id', $courseId)
            ->where('status', CourseComment::STATUS_PASS)
            ->whereNull('del_time')
            ->order('create_time', 'desc')->order('id', 'desc')
            ->paginate(['list_rows' => $limit, 'page' => $page]);
        /** @var array<int, \think\Model> $rows */
        $rows = $paginate->items();
        $uids = $this->pluckInt($rows, 'uid');
        $users = !empty($uids) ? (new Users())->whereIn('id', $uids)->column('*', 'id') : [];
        $commentIds = $this->pluckInt($rows, 'id');
        $imagesMap = [];
        if (!empty($commentIds)) {
            $imgs = $this->commentImageModel->whereIn('comment_id', $commentIds)
                ->order('sort', 'asc')->order('id', 'asc')
                ->field('comment_id,image')->select();
            foreach (($imgs ? $imgs->toArray() : []) as $img) {
                $imagesMap[$img['comment_id']][] = $this->imageObj($img['image']);
            }
        }
        $list = [];
        foreach ($rows as $row) {
            $uid = (int)$row['uid'];
            $u = $users[$uid] ?? [];
            $list[] = [
                'id' => (int)$row['id'],
                'uid' => $uid,
                'nickname' => hideNickName($u['nick_name'] ?? ($u['username'] ?? '')),
                'avatar' => $this->imageObj($u['head_img'] ?? ''),
                'score' => (int)$row['score'],
                'content' => $row['content'],
                'images' => $imagesMap[$row['id']] ?? [],
                'create_time' => DateTime::rawTimestamp($row, 'create_time'),
            ];
        }
        return res()->success([
            'list' => $list, 'total' => $paginate->total(),
            'per_page' => $paginate->listRows(), 'current_page' => $paginate->currentPage(), 'last_page' => $paginate->lastPage(),
        ]);
    }

    public function commentAdd(int $uid, int $courseId, int $score, string $content, array $images = []): CHttpResponse
    {
        $course = $this->courseModel->where('id', $courseId)->whereNull('del_time')->find();
        if (empty($course)) {
            return res()->fail('课程不存在或已下架', CourseErrorCode::COURSE_NOT_FOUND);
        }
        // 仅已学习（含试看）可评
        $learned = $this->progressModel->where('uid', $uid)
            ->where('course_id', $courseId)->whereNull('del_time')->find();
        $benefit = $this->getValidBenefit($uid, $courseId);
        if (empty($learned) && empty($benefit)) {
            return res()->fail('未学习该课程，暂不可评论', CourseErrorCode::COMMENT_NOT_LEARNED);
        }
        // 评分校验
        if ($score < CourseComment::SCORE_MIN || $score > CourseComment::SCORE_MAX) {
            return res()->fail('评分值非法（须为1~5星整数）', CourseErrorCode::COMMENT_SCORE_INVALID);
        }
        // 内容长度
        if (mb_strlen($content) > CourseComment::CONTENT_MAX_LEN) {
            return res()->fail('评论内容超出500字限制', CourseErrorCode::COMMENT_TOO_LONG);
        }
        // 图片数量
        if (count($images) > CourseCommentImage::MAX_PER_COMMENT) {
            return res()->fail('评论图片超过3张限制', CourseErrorCode::COMMENT_IMAGES_OVERFLOW);
        }
        // 敏感词过滤
        if ($this->sensitiveHit($content)) {
            return res()->fail('评论包含敏感词/违规内容，无法提交', CourseErrorCode::COMMENT_SENSITIVE);
        }

        $now = msectime();
        $commentId = $this->commentModel->insertAuto([
            'uid' => $uid, 'course_id' => $courseId, 'score' => $score,
            'content' => $content, 'status' => CourseComment::STATUS_PENDING,
            'create_time' => $now, 'update_time' => $now,
        ]);
        if (!$commentId) {
            return res()->fail('评论提交失败');
        }
        foreach (array_slice($images, 0, CourseCommentImage::MAX_PER_COMMENT) as $i => $img) {
            $this->commentImageModel->insertAuto([
                'comment_id' => $commentId, 'image' => (string)$img, 'sort' => $i, 'create_time' => $now,
            ]);
        }
        return res()->success([
            'comment_id' => $commentId,
            'status' => CourseComment::STATUS_PENDING,
            'status_name' => CourseComment::STATUS_MAP[CourseComment::STATUS_PENDING],
            'tip' => '评论提交成功，审核通过后展示',
        ]);
    }

    public function commentDelete(int $uid, int $commentId): CHttpResponse
    {
        $comment = $this->commentModel->where('id', $commentId)->whereNull('del_time')->find();
        if (empty($comment)) {
            return res()->fail('评论不存在或已删除', CourseErrorCode::COMMENT_NOT_FOUND);
        }
        if ((int)$comment['uid'] !== $uid) {
            return res()->fail('仅可删除本人发表的评论', CourseErrorCode::COMMENT_NOT_OWNER);
        }
        $comment->save(['del_time' => msectime(), 'update_time' => msectime()]);
        // 课程评论数（审核通过）实时回减
        $this->recountCourseComment((int)$comment['course_id']);
        return res()->success(['comment_id' => $commentId, 'deleted' => 1]);
    }

    private function recountCourseComment(int $courseId): void
    {
        $count = $this->commentModel->where('course_id', $courseId)
            ->where('status', CourseComment::STATUS_PASS)->whereNull('del_time')->count();
        $this->courseModel->where('id', $courseId)->save(['comment_count' => $count, 'update_time' => msectime()]);
    }

    /**
     * 审核通过评论后调用（后台审核时同步评论数）
     */
    public function onCommentAudited(int $courseId): void
    {
        $this->recountCourseComment($courseId);
    }

    private function sensitiveHit(string $content): bool
    {
        $words = (new SensitiveWord())->where('status', SensitiveWord::STATUS_ENABLED)
            ->whereNull('del_time')->column('word');
        if (empty($words)) {
            return false;
        }
        foreach ($words as $w) {
            if ($w !== '' && mb_stripos($content, $w) !== false) {
                return true;
            }
        }
        return false;
    }

    // ============================================================
    // 第九章 收藏
    // ============================================================

    public function favoriteAdd(int $uid, int $courseId): CHttpResponse
    {
        $course = $this->courseModel->where('id', $courseId)
            ->where('status', Course::STATUS_ENABLED)->whereNull('del_time')->find();
        if (empty($course)) {
            return res()->fail('课程不存在或已下架', CourseErrorCode::COURSE_NOT_FOUND);
        }
        $now = msectime();
        $row = $this->favoriteModel->where('uid', $uid)->where('course_id', $courseId)->whereNull('del_time')->find();
        if (!empty($row)) {
            // 已收藏，幂等
            return res()->success(['is_favorite' => 1, 'favorite_count' => (int)$course['favorite_count']]);
        }
        // 曾被软删除则复位（user_course_favorite 无 update_time 列，避免写入幽灵字段）
        $deleted = $this->favoriteModel->where('uid', $uid)->where('course_id', $courseId)->whereNotNull('del_time')->find();
        if (!empty($deleted)) {
            $deleted->save(['del_time' => null, 'favorite_time' => $now, 'create_time' => $now]);
        } else {
            try {
                $this->favoriteModel->insertAuto([
                    'uid' => $uid, 'course_id' => $courseId, 'favorite_time' => $now,
                    'create_time' => $now,
                ]);
            } catch (\Throwable $e) {
                // 并发重复收藏：由唯一键 uniq_uid_course 拦截，按已收藏幂等返回
                $favCount = (int)$this->courseModel->where('id', $courseId)->value('favorite_count');
                return res()->success(['is_favorite' => 1, 'favorite_count' => $favCount]);
            }
        }
        // favorite_count +1（仅在非收藏→收藏跳变时）
        $this->courseModel->where('id', $courseId)->inc('favorite_count')->update();
        $favCount = (int)$this->courseModel->where('id', $courseId)->value('favorite_count');
        return res()->success(['is_favorite' => 1, 'favorite_count' => $favCount]);
    }

    public function favoriteCancel(int $uid, int $courseId): CHttpResponse
    {
        $course = $this->courseModel->where('id', $courseId)
            ->where('status', Course::STATUS_ENABLED)->whereNull('del_time')->find();
        if (empty($course)) {
            return res()->fail('课程不存在或已下架', CourseErrorCode::COURSE_NOT_FOUND);
        }
        $row = $this->favoriteModel->where('uid', $uid)->where('course_id', $courseId)->whereNull('del_time')->find();
        if (!empty($row)) {
            $row->save(['del_time' => msectime()]);
            // favorite_count -1（下限0）
            $this->courseModel->where('id', $courseId)->where('favorite_count', '>', 0)
                ->dec('favorite_count')->update();
        }
        $favCount = (int)$this->courseModel->where('id', $courseId)->value('favorite_count');
        return res()->success(['is_favorite' => 0, 'favorite_count' => $favCount]);
    }

    public function favoriteList(int $uid, int $page = 1, int $limit = 10): CHttpResponse
    {
        $limit = min(max($limit, 1), 50);
        $paginate = $this->favoriteModel->alias('f')
            ->join(['course' => 'c'], 'c.id = f.course_id')
            ->where('f.uid', $uid)
            ->whereNull('f.del_time')
            ->where('c.status', Course::STATUS_ENABLED)
            ->whereNull('c.del_time')
            ->order('f.favorite_time', 'desc')
            ->field('f.course_id,f.favorite_time,c.id,c.title,c.type,c.category_id,c.cover_image,c.price,c.duration')
            ->paginate(['list_rows' => $limit, 'page' => $page]);
        /** @var array<int, \think\Model> $rows */
        $rows = $paginate->items();
        $categories = $this->categoryModel->whereNull('del_time')->column('name', 'id');
        $courseIds = $this->pluckInt($rows, 'course_id');
        // 批量预载课时总数与已学课时数，避免 N+1
        $lessonCounts = $this->lessonCountMap($courseIds);
        $learnedLessons = $this->learnedLessonMap($uid, $courseIds);
        $progressMap = [];
        if (!empty($courseIds)) {
            $pl = $this->progressModel->where('uid', $uid)->whereIn('course_id', $courseIds)->whereNull('del_time')->select();
            foreach (($pl ? $pl->toArray() : []) as $p) {
                $progressMap[$p['course_id']] = $p;
            }
        }
        $list = [];
        foreach ($rows as $row) {
            $cid = (int)$row['course_id'];
            $p = $progressMap[$cid] ?? null;
            $status = $p ? (int)$p['status'] : UserCourseProgress::STATUS_NOT_STARTED;
            $learned = $p ? (int)$p['learned_duration'] : 0;
            $duration = (int)$row['duration'];
            $list[] = [
                'id' => $cid,
                'title' => $row['title'],
                'type' => $this->typeLower($row['type']),
                'type_name' => Course::TYPE_MAP[$row['type']] ?? $row['type'],
                'category_name' => $categories[$row['category_id']] ?? '',
                'lesson_count'  => (int)($lessonCounts[$cid] ?? 0),
                'learned_lessons' => (int)($learnedLessons[$cid] ?? 0),
                'cover_image' => $this->imageObj($row['cover_image']),
                'price' => (string)$row['price'],
                'is_free' => $row['type'] == Course::TYPE_FREE ? 1 : 0,
                'view_count' => (int)$row['view_count'] ?? 0,
                'comment_count' => (int)$row['comment_count'] ?? 0,
                'favorite_count' => (int)$row['favorite_count'] ?? 0,
                'duration' => $duration,
                'learning_status' => $status,
                'progress' => $this->calcProgress($learned, $duration, $status),
                'favorite_time' => (int)$row['favorite_time'],
            ];
        }
        return res()->success([
            'list' => $list, 'total' => $paginate->total(),
            'per_page' => $paginate->listRows(), 'current_page' => $paginate->currentPage(), 'last_page' => $paginate->lastPage(),
        ]);
    }

    public function favoriteCheck(int $uid, int $courseId): CHttpResponse
    {
        $isFav = $this->favoriteModel->where('uid', $uid)
            ->where('course_id', $courseId)->whereNull('del_time')->count() ? 1 : 0;
        return res()->success(['is_favorite' => $isFav]);
    }

    public function favoriteClear(int $uid): CHttpResponse
    {
        $now = msectime();
        $rows = $this->favoriteModel->where('uid', $uid)
            ->whereNull('del_time')->field('course_id')->select();
        $rows = !empty($rows) ? $rows->toArray() : [];
        $cleared = 0;
        if (!empty($rows)) {
            $courseIds = array_values(array_unique(array_column($rows, 'course_id')));
            // 按课程去重后批量回减（事务）
            Db::transaction(function () use ($uid, $courseIds, $now, &$cleared) {
                $this->favoriteModel->where('uid', $uid)
                    ->whereIn('course_id', $courseIds)
                    ->whereNull('del_time')
                    ->save(['del_time' => $now]);
                foreach ($courseIds as $cid) {
                    $this->courseModel->where('id', $cid)->where('favorite_count', '>', 0)
                        ->dec('favorite_count')->update();
                }
                $cleared = count($courseIds);
            });
        }
        return res()->success(['cleared' => $cleared]);
    }

    /**
     * 兼容旧链路：播放进度同步（更新课程级 user_course_progress）
     */
    public function syncProgress(int $uid, int $courseId, int $position = 0, int $status = 0, int $finish = 0): CHttpResponse
    {
        if ($uid <= 0 || $courseId <= 0) {
            return res()->success();
        }
        $course = $this->courseModel->where('id', $courseId)->whereNull('del_time')->find();
        if (empty($course)) {
            return res()->success();
        }
        $course = $course->toArray();
        $now = msectime();
        // P0：与 reportProgress 共用同一把 (uid, course) 锁，避免旧同步与新上报并发时互踩（死锁 / 快照不可见）
        $lockToken = $this->acquireReportLock($uid, $courseId);
        // 完课口径与 reportProgress 对齐：必须学完课程内「全部有效视频」；
        // 客户端 finish 标志仅表示学习意图，不再单独触发完课/发积分。
        $totalVideos = (int)$this->videoModel->where('course_id', $courseId)->whereNull('del_time')->count();
        $finishedVideos = (int)$this->videoProgressModel->where('uid', $uid)
            ->where('course_id', $courseId)
            ->where('status', UserVideoProgress::STATUS_COMPLETED)
            ->whereNull('del_time')->count();
        $allVideosFinished = $totalVideos > 0 && $finishedVideos >= $totalVideos;

        $cp = $this->progressModel->where('uid', $uid)->where('course_id', $courseId)->whereNull('del_time')->find();

        $courseStatus = UserCourseProgress::STATUS_NOT_STARTED;
        if ($allVideosFinished) {
            $courseStatus = UserCourseProgress::STATUS_COMPLETED;
        } elseif ($position > 0 || $status > 0 || $finish == 1) {
            $courseStatus = UserCourseProgress::STATUS_LEARNING;
        }
        // 已完成状态单调不可回退：不带 finish 的旧同步不能把「已完成」打回「学习中」
        if (!empty($cp) && (int)$cp['status'] === UserCourseProgress::STATUS_COMPLETED) {
            $courseStatus = UserCourseProgress::STATUS_COMPLETED;
        }

        if (empty($cp)) {
            $this->progressModel->insertAuto([
                'uid' => $uid, 'course_id' => $courseId,
                'learned_duration' => $position, 'status' => $courseStatus,
                'finish_time' => $courseStatus == UserCourseProgress::STATUS_COMPLETED ? $now : 0,
                'create_time' => $now, 'update_time' => $now,
            ]);
            $this->courseModel->where('id', $courseId)->inc('view_count')->update();
        } else {
            $cp->save([
                'learned_duration' => $position,
                'status' => $courseStatus,
                'finish_time' => $courseStatus == UserCourseProgress::STATUS_COMPLETED ? ($cp['finish_time'] > 0 ? $cp['finish_time'] : $now) : $cp['finish_time'],
                'update_time' => $now,
            ]);
        }
        if ($allVideosFinished) {
            $this->grantCoursePoints($uid, $courseId, (int)$course['points'], $now);
            $this->completeTrainingIfAll($uid);
        }
        $this->releaseReportLock($uid, $courseId, $lockToken);
        return res()->success();
    }
}
