<?php

namespace app\api\service\course;

use app\common\model\course\Course;
use app\common\model\course\CourseVideo;
use app\common\model\course\UserCourseBenefit;
use app\common\model\course\UserCourseProgress;
use app\common\model\course\UserVideoProgress;
use app\common\model\user\UserDistributor;
use app\common\service\CHttpResponse;

/**
 * 开班课服务（Phase 5）
 * 仅分销员可见；分销员状态回收后不可再学。
 */
class CourseClassService
{
    private $courseModel;
    private $benefitModel;

    public function __construct()
    {
        $this->courseModel  = new Course();
        $this->benefitModel = new UserCourseBenefit();
    }

    /**
     * 开班课准入：统一走 `UserDistributor::isEligible()`，与
     * `CourseService::benefitOrDistributor` 共用同一判定，避免多处实现漂移。
     *
     * 完整条件（详见 isEligible 注释）：
     *   ① 非 0 元未升级态（`is_zero_distributor=1 且 level_v=0` 前置排除）
     *   ② 已购买礼包（`user_distributor.status > 0`）**或** 后台设级（`level_v > 0`）
     *   ③ **已签署分销协议** → `hasSignedAgreement()`：含**存量承诺书**（`sign_time > 0`）
     *      + e签宝新协议 + 豁免；待重签者拦截。
     *
     * ⚠️ ③ 不是 D14 门禁 —— 开班课是已付费权益，必须覆盖存量协议；
     *    邀请资格仍用严格门禁，两者刻意分开（见 `hasSignedAgreement()` 对照表）。
     */
    private function isDistributor(int $uid): bool
    {
        return UserDistributor::isEligible($uid);
    }

    private function img($path): array
    {
        $path = $path ? (string)$path : '';
        // 统一走 CDN 加速域名（未配置时自动回退 OSS 源站）
        return ['path' => $path, 'url' => ossFullUrl($path)];
    }

    /**
     * 5.1 开班课列表（仅分销员）
     */
    public function list(int $uid, int $page = 1, int $limit = 10): CHttpResponse
    {
        if (!$this->isDistributor($uid)) {
            return res()->fail('请先成为分销员', 40102);
        }
        $limit = min(max($limit, 1), 50);
        $paginate = $this->courseModel
            ->where('type', Course::TYPE_OPEN_CLASS)
            ->where('status', Course::STATUS_ENABLED)
            ->whereNull('del_time')
            ->order('sort', 'desc')->order('publish_time', 'desc')->order('id', 'desc')
            ->paginate(['list_rows' => $limit, 'page' => $page]);

        $courses = $paginate->items();
        // paginate()->items() 为模型对象集合，array_column 取值为空，须逐个读取
        $courseIds = [];
        foreach ($courses as $c) {
            $courseIds[] = (int)$c['id'];
        }
        $progressMap = [];
        if (!empty($courseIds)) {
            $pl = (new UserCourseProgress())->where('uid', $uid)
                ->whereIn('course_id', $courseIds)->whereNull('del_time')->select();
            foreach (($pl ? $pl->toArray() : []) as $p) {
                $progressMap[$p['course_id']] = $p;
            }
        }
        $benefits = !empty($courseIds)
            ? $this->benefitModel->where('uid', $uid)->whereIn('course_id', $courseIds)
                ->where('status', UserCourseBenefit::STATUS_VALID)->whereNull('del_time')
                ->column('course_id')
            : [];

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
                'type'           => 'open_class',
                'type_name'      => Course::TYPE_MAP[Course::TYPE_OPEN_CLASS] ?? '开班课',
                'lesson_count'   => $this->lessonCount($cid),
                'learned_lessons'=> (int)(new UserVideoProgress())->where('uid', $uid)->where('course_id', $cid)
                    ->where('status', UserVideoProgress::STATUS_COMPLETED)->whereNull('del_time')->count(),
                'cover_image'    => $this->img($course['cover_image']),
                'price'          => (string)$course['price'],
                'is_free'        => $course['type'] == Course::TYPE_FREE ? 1 : 0,
                'view_count'     => (int)$course['view_count'],
                'comment_count'  => (int)$course['comment_count'],
                'favorite_count' => (int)$course['favorite_count'],
                'duration'       => $duration,
                'learning_status'=> $status,
                'progress'       => ($status == UserCourseProgress::STATUS_COMPLETED)
                    ? 100 : ($duration > 0 ? (int)round(min($learned / $duration, 1) * 100) : 0),
                'distributor_open' => in_array($cid, $benefits) ? 1 : 0,
            ];
        }
        // 培训完成：仅分销员可见的开班课全部学习完成
        $trainingFinished = !empty($list) && array_reduce($list, function ($carry, $item) {
            return $carry && ((int)$item['learning_status'] == UserCourseProgress::STATUS_COMPLETED);
        }, true);
        return res()->success([
            'list' => $list, 'total' => $paginate->total(),
            'training_finished' => $trainingFinished ? 1 : 0,
            'per_page' => $paginate->listRows(), 'current_page' => $paginate->currentPage(), 'last_page' => $paginate->lastPage(),
        ]);
    }

    private function lessonCount(int $cid): int
    {
        // 课时 = course_video（一个视频即一个课时）
        return (new CourseVideo())->where('course_id', $cid)->whereNull('del_time')->count();
    }
}
