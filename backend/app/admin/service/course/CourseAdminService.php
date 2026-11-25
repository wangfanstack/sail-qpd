<?php

namespace app\admin\service\course;

use app\admin\service\BaseService;
use app\common\model\course\Course;
use app\common\model\course\CourseCategory;
use app\common\model\course\CourseChapter;
use app\common\model\course\CourseComment;
use app\common\model\course\CourseCommentImage;
use app\common\model\course\CourseOrder;
use app\common\model\course\CoursePackage;
use app\common\model\course\CoursePackageCourse;
use app\common\model\course\CoursePointsLog;
use app\common\model\course\CourseVideo;
use app\common\model\course\SensitiveWord;
use app\common\model\course\UserCourseBenefit;
use app\common\model\course\UserCourseBrowse;
use app\common\model\course\UserCourseFavorite;
use app\common\model\course\UserCourseProgress;
use app\common\model\course\UserVideoProgress;
use app\common\model\mall\MallGoods;
use app\common\service\AliyunVodService;
use app\common\service\CHttpResponse;
use app\common\service\course\CourseCoverService;
use app\common\service\pay\PaymentService;
use think\facade\Db;
use support\Log;

/**
 * 课程模块后台管理服务
 * 覆盖：分类、课程（含新字段）、章节、视频、课程包、评论审核、敏感词、统计、订单。
 */
class CourseAdminService extends BaseService
{
    public function __construct()
    {
        $this->model = new Course();
    }

    private function ossHost(): string
    {
        // 对外资源域名统一走 CDN（sysConfig oss.aliyun_cdn_host / .env OSS_CDN_HOST），
        // 未配置时自动回退 OSS 源站域名。
        return ossCdnHost();
    }

    private function toFullUrl($path): string
    {
        // 相对路径拼 CDN 域名；完整 URL 指向 OSS 源站的自动改写为 CDN
        return ossFullUrl($path === null ? '' : (string)$path);
    }

    // ===================== 课程 =====================

    public function getList($data)
    {
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        $model = $this->model->where($where)->whereNull('del_time');
        if (!empty($data['title'])) {
            $model->where('title', 'like', '%' . $data['title'] . '%');
        }
        if (!empty($data['type'])) {
            $model->where('type', $data['type']);
        }
        if (!empty($data['category_id'])) {
            $model->where('category_id', (int)$data['category_id']);
        }
        $list = $model->order('sort', 'desc')->order('id', 'desc')
            // 注意：模型 paginate 的签名为 paginate($listRows, $simple, $config)，
            // 传 ($limit,'*','page',$page) 会把 '*' 当成 $simple=true → 进入 simple 分页，
            // 导致响应 total/last_page 为 null（layui 的 count 取 total → 分页条异常）。
            ->paginate(['list_rows' => $limit, 'page' => $page]);
        if ($list && method_exists($list, 'items')) {
            foreach ($list->items() as &$item) {
                $item['cover_image_url'] = $this->toFullUrl($item['cover_image']);
                $item['video_url'] = $this->toFullUrl($item['video']);
                $item['status_name'] = Course::STATUS_MAP[(int)$item['status']] ?? '';
                $item['type_name'] = Course::TYPE_MAP[$item['type']] ?? $item['type'];
            }
        }
        return res()->success($list);
    }

    public function getInfo($id)
    {
        $info = $this->model->whereNull('del_time')->find($id);
        if (empty($info)) {
            return res()->fail('课程不存在');
        }
        $info = $info->toArray();
        $info['cover_image_url'] = $this->toFullUrl($info['cover_image']);
        $info['video_url'] = $this->toFullUrl($info['video']);
        return res()->success(compact('info'));
    }

    private function courseFill(array $data): array
    {
        $fill = [];
        foreach (['title', 'cover_image', 'video', 'intro', 'duration', 'sort', 'status',
                     'type', 'category_id', 'price', 'points', 'trial_mode', 'trial_value',
                     'is_member', 'related_goods_ids', 'vod_video_id'] as $k) {
            // 仅写入「实际提交且非 null」的字段：
            //  - 表单未提交的字段在 postMore 中为 null（如课程表单已移除的 video 字段），
            //    直接写入会把 NOT NULL 列更新成 NULL 报 1048；
            //  - 跳过 null 同时保证"部分提交"不覆盖未提交字段（更新语义）。
            if (array_key_exists($k, $data) && $data[$k] !== null) {
                $fill[$k] = $data[$k];
            }
        }
        if (isset($fill['price'])) {
            $fill['price'] = (float)$fill['price'];
        }
        if (isset($fill['points'])) {
            $fill['points'] = (int)$fill['points'];
        }
        if (isset($fill['trial_value'])) {
            $fill['trial_value'] = (int)$fill['trial_value'];
        }
        if (isset($fill['category_id'])) {
            $fill['category_id'] = (int)$fill['category_id'];
        }
        if (empty($fill['publish_time'])) {
            $fill['publish_time'] = msectime();
        } else {
            $fill['publish_time'] = (int)$fill['publish_time'];
        }
        return $fill;
    }

    public function add($data)
    {
        try {
            if (empty(trim((string)($data['title'] ?? '')))) {
                return res()->fail('课程名称不能为空');
            }
            $fill = $this->courseFill($data);
            $fill['create_time'] = msectime();
            $fill['update_time'] = msectime();
            $id = $this->model->insertAuto($fill);
            if (!$id) {
                return res()->fail('添加失败');
            }
            return res()->success(['id' => $id], '添加成功');
        } catch (\Exception $e) {
            setErrLog($e);
            return res()->fail('添加失败');
        }
    }

    public function save($data)
    {
        try {
            if (empty(trim((string)($data['title'] ?? '')))) {
                return res()->fail('课程名称不能为空');
            }
            $info = $this->model->whereNull('del_time')->find($data['id']);
            if (empty($info)) {
                return res()->fail('课程不存在');
            }
            $fill = $this->courseFill($data);
            $fill['update_time'] = msectime();
            $info->save($fill);
            // 表单未填写 duration（或填 0）时，用章节视频时长之和兜底：课程总时长以视频为准，
            // 既避免表单无该字段时把已有总时长覆盖成 0，也顺带修复历史课程 duration=0 的脏数据
            if (empty($fill['duration'])) {
                Course::syncDuration((int)$data['id']);
            }
            return res()->success(null, '保存成功');
        } catch (\Exception $e) {
            setErrLog($e);
            return res()->fail('保存失败');
        }
    }

    public function modify($data)
    {
        $allowFields = ['status', 'sort', 'type', 'price', 'points', 'trial_mode', 'trial_value', 'category_id', 'is_member'];
        if (!in_array($data['field'], $allowFields, true)) {
            return res()->fail('不允许修改该字段');
        }
        $info = $this->model->whereNull('del_time')->find($data['id']);
        if (empty($info)) {
            return res()->fail('课程不存在');
        }
        $info->save([$data['field'] => $data['value']]);
        return res()->success(null, '操作成功');
    }

    /**
     * 删除课程（软删 + 下架）
     * @param int|string|array $id 单个ID / "1,2,3" / 数组（框架批量删除提交的是 id 数组）
     */
    public function delete($id)
    {
        $idArr = array_values(array_filter(array_map('intval', is_array($id) ? $id : explode(',', (string)$id))));
        if (empty($idArr)) {
            return res()->fail('参数错误');
        }

        // 删除前置拦截：存在「付费类有效权益」或「未完成订单」的课程禁止删除。
        // 原因：删除后 getPlayInfo 会因课程软删而拒绝播放，已购/已开通用户将无法继续学习。
        $blocked = $this->blockedCourseTitles($idArr);
        if (!empty($blocked)) {
            return res()->fail('以下课程存在有效权益或未完成订单，禁止删除：' . implode('、', $blocked) . '；请先回收权益或关闭订单');
        }

        $affected = $this->model->whereIn('id', $idArr)->whereNull('del_time')
            ->save(['del_time' => msectime(), 'status' => Course::STATUS_DISABLED]);
        return $affected ? res()->success(null, '删除成功') : res()->fail('课程不存在');
    }

    /**
     * 待删除课程中，存在有效权益或未完成订单的课程标题
     *
     * 权益口径：来源为 购买/兑换/分销开通 且 status=1 且未删除（与用户端 getValidBenefit 一致，
     * 保证「当前还能播放」的用户一个都不受影响）；免费课访问即授权的 source=free 不计入，
     * 否则免费课一旦有人看过就永远无法删除。
     * 订单口径：待支付/已支付（未取消、未关闭）。
     *
     * @param array $idArr 待删除课程ID
     * @return array 被拦截的课程标题（去重、截断）
     */
    private function blockedCourseTitles(array $idArr): array
    {
        $paidSources = [
            UserCourseBenefit::SOURCE_BUY,
            UserCourseBenefit::SOURCE_REDEEM,
            UserCourseBenefit::SOURCE_DISTRIBUTOR,
        ];
        $benefitCourseIds = (new UserCourseBenefit())->whereIn('course_id', $idArr)
            ->whereIn('source', $paidSources)
            ->where('status', UserCourseBenefit::STATUS_VALID)
            ->whereNull('del_time')
            ->column('course_id');

        $orderCourseIds = (new CourseOrder())->whereIn('course_id', $idArr)
            ->whereIn('status', [CourseOrder::STATUS_PENDING, CourseOrder::STATUS_PAID])
            ->whereNull('del_time')
            ->column('course_id');

        $hitIds = array_values(array_unique(array_filter(array_map('intval',
            array_merge((array)$benefitCourseIds, (array)$orderCourseIds)))));
        if (empty($hitIds)) {
            return [];
        }

        $titles = $this->model->whereIn('id', $hitIds)->column('title');
        $blocked = [];
        foreach ((array)$titles as $title) {
            $title = trim((string)$title);
            if ($title !== '') {
                $blocked[] = mb_substr($title, 0, 20);
            }
        }
        return array_values(array_unique($blocked));
    }

    // ===================== 分类 =====================

    public function categoryList($data = [])
    {
        $list = (new CourseCategory())->whereNull('del_time')
            ->order('sort', 'desc')->order('id', 'desc')
            ->field('id,name,icon,is_show,status,sort,create_time')
            ->select();
        $list = $list ? $list->toArray() : [];
        foreach ($list as &$item) {
            $item['icon_url'] = $this->toFullUrl($item['icon']);
        }
        return res()->success(['list' => $list]);
    }

    public function categoryAdd($data)
    {
        try {
            if (empty(trim((string)($data['name'] ?? '')))) {
                return res()->fail('分类名称不能为空');
            }
            $now = msectime();
            $id = (new CourseCategory())->insertAuto([
                'name' => $data['name'], 'icon' => $data['icon'] ?? '',
                'sort' => (int)($data['sort'] ?? 0),
                'is_show' => (int)($data['is_show'] ?? 1),
                'status' => (int)($data['status'] ?? 1),
                'create_time' => $now, 'update_time' => $now,
            ]);
            return $id ? res()->success(['id' => $id], '添加成功') : res()->fail('添加失败');
        } catch (\Exception $e) {
            setErrLog($e);
            return res()->fail('添加失败');
        }
    }

    public function categorySave($data)
    {
        try {
            $info = (new CourseCategory())->whereNull('del_time')->find($data['id']);
            if (empty($info)) {
                return res()->fail('分类不存在');
            }
            $info->save([
                'name' => $data['name'], 'icon' => $data['icon'] ?? '',
                'sort' => (int)($data['sort'] ?? 0),
                'is_show' => (int)($data['is_show'] ?? 1),
                'status' => (int)($data['status'] ?? 1),
                'update_time' => msectime(),
            ]);
            return res()->success(null, '保存成功');
        } catch (\Exception $e) {
            setErrLog($e);
            return res()->fail('保存失败');
        }
    }

    public function categoryModify($data)
    {
        $allow = ['status', 'is_show', 'sort'];
        if (!in_array($data['field'], $allow, true)) {
            return res()->fail('不允许修改该字段');
        }
        $info = (new CourseCategory())->whereNull('del_time')->find($data['id']);
        if (empty($info)) {
            return res()->fail('分类不存在');
        }
        $info->save([$data['field'] => $data['value']]);
        return res()->success(null, '操作成功');
    }

    public function categoryDelete($id)
    {
        $info = (new CourseCategory())->whereNull('del_time')->find($id);
        if (empty($info)) {
            return res()->fail('分类不存在');
        }
        $info->save(['del_time' => msectime()]);
        return res()->success(null, '删除成功');
    }

    // ===================== 章节 =====================

    public function chapterList($courseId)
    {
        $list = (new CourseChapter())->where('course_id', $courseId)->whereNull('del_time')
            ->order('sort', 'asc')->order('id', 'asc')
            ->field('id,course_id,title,sort,is_trial')
            ->select();
        return res()->success(['list' => $list ? $list->toArray() : []]);
    }

    public function chapterAdd($data)
    {
        try {
            $id = (new CourseChapter())->insertAuto([
                'course_id' => (int)$data['course_id'],
                'title' => $data['title'],
                'sort' => (int)($data['sort'] ?? 0),
                'is_trial' => (int)($data['is_trial'] ?? 0),
                'create_time' => msectime(), 'update_time' => msectime(),
            ]);
            return $id ? res()->success(['id' => $id], '添加成功') : res()->fail('添加失败');
        } catch (\Exception $e) {
            setErrLog($e);
            return res()->fail('添加失败');
        }
    }

    public function chapterSave($data)
    {
        try {
            $info = (new CourseChapter())->whereNull('del_time')->find($data['id']);
            if (empty($info)) {
                return res()->fail('章节不存在');
            }
            $info->save([
                'title' => $data['title'],
                'sort' => (int)($data['sort'] ?? 0),
                'is_trial' => (int)($data['is_trial'] ?? 0),
                'update_time' => msectime(),
            ]);
            return res()->success(null, '保存成功');
        } catch (\Exception $e) {
            setErrLog($e);
            return res()->fail('保存失败');
        }
    }

    public function chapterDelete($id)
    {
        $info = (new CourseChapter())->whereNull('del_time')->find($id);
        if (empty($info)) {
            return res()->fail('章节不存在');
        }
        // 级联软删视频
        (new CourseVideo())->where('chapter_id', $id)->whereNull('del_time')
            ->save(['del_time' => msectime(), 'update_time' => msectime()]);
        $info->save(['del_time' => msectime(), 'update_time' => msectime()]);
        // 章节删除会级联软删其下视频，课程总时长需重算
        Course::syncDuration((int)$info['course_id']);
        return res()->success(null, '删除成功');
    }

    // ===================== 视频 =====================

    public function videoList($chapterId)
    {
        $list = (new CourseVideo())->where('chapter_id', $chapterId)->whereNull('del_time')
            ->order('sort', 'asc')->order('id', 'asc')
            ->field('id,chapter_id,course_id,title,duration,cover_image,cover_snapshot_status,trial_seconds,is_trial,transcode_status,audit_status,play_url,sort')
            ->select();
        $list = $list ? $list->toArray() : [];
        foreach ($list as &$item) {
            $item['cover_image_url'] = $this->toFullUrl($item['cover_image']);
            $item['play_url'] = $item['play_url'] ? $this->toFullUrl($item['play_url']) : '';
        }
        return res()->success(['list' => $list]);
    }

    public function videoAdd($data)
    {
        try {
            $now = msectime();
            $id = (new CourseVideo())->insertAuto([
                'chapter_id' => (int)$data['chapter_id'],
                'course_id' => (int)$data['course_id'],
                'title' => $data['title'],
                'duration' => (int)($data['duration'] ?? 0),
                'cover_image' => $data['cover_image'] ?? '',
                'play_url' => $data['play_url'] ?? '',
                'vod_video_id' => $data['vod_video_id'] ?? '',
                'trial_seconds' => (int)($data['trial_seconds'] ?? 0),
                'is_trial' => (int)($data['trial_seconds'] ?? 0) > 0 ? 1 : 0,
                'transcode_status' => (int)($data['transcode_status'] ?? 2),
                'audit_status' => (int)($data['audit_status'] ?? 1),
                'sort' => (int)($data['sort'] ?? 0),
                'create_time' => $now, 'update_time' => $now,
            ]);
            if (!$id) {
                return res()->fail('添加失败');
            }
            // 新增视频后同步课程总时长（课程列表/详情 duration 依赖该冗余字段）
            Course::syncDuration((int)$data['course_id']);
            return res()->success(['id' => $id], '添加成功');
        } catch (\Exception $e) {
            setErrLog($e);
            return res()->fail('添加失败');
        }
    }

    public function videoSave($data)
    {
        try {
            $info = (new CourseVideo())->whereNull('del_time')->find($data['id']);
            if (empty($info)) {
                return res()->fail('视频不存在');
            }
            $coverImage = (string)($data['cover_image'] ?? '');
            $save = [
                'title' => $data['title'],
                'duration' => (int)($data['duration'] ?? 0),
                'cover_image' => $coverImage,
                'play_url' => $data['play_url'] ?? '',
                'vod_video_id' => $data['vod_video_id'] ?? '',
                'trial_seconds' => (int)($data['trial_seconds'] ?? 0),
                'is_trial' => (int)($data['trial_seconds'] ?? 0) > 0 ? 1 : 0,
                'transcode_status' => (int)($data['transcode_status'] ?? 2),
                'audit_status' => (int)($data['audit_status'] ?? 1),
                'sort' => (int)($data['sort'] ?? 0),
                'update_time' => msectime(),
            ];
            // 封面被人工修改：有值视为人工封面（标记已完成）；清空则等待自动截帧重新生成
            if ($coverImage !== (string)$info['cover_image']) {
                $save['cover_snapshot_status'] = $coverImage !== ''
                    ? CourseVideo::COVER_SNAPSHOT_DONE
                    : CourseVideo::COVER_SNAPSHOT_NONE;
                $save['cover_snapshot_time'] = $coverImage !== '' ? msectime() : 0;
            }
            $info->save($save);
            // 视频时长可能被修改，同步课程总时长
            Course::syncDuration((int)$info['course_id']);
            return res()->success(null, '保存成功');
        } catch (\Exception $e) {
            setErrLog($e);
            return res()->fail('保存失败');
        }
    }

    /**
     * 视频同步（VOD 转码/审核结果回写；或后台手动设置）
     */
    public function videoSync($data)
    {
        $info = (new CourseVideo())->whereNull('del_time')->find($data['id']);
        if (empty($info)) {
            return res()->fail('视频不存在');
        }
        $save = ['update_time' => msectime()];
        if (isset($data['duration'])) {
            $save['duration'] = (int)$data['duration'];
        }
        if (isset($data['transcode_status'])) {
            $save['transcode_status'] = (int)$data['transcode_status'];
        }
        if (isset($data['audit_status'])) {
            $save['audit_status'] = (int)$data['audit_status'];
        }
        if (isset($data['play_url'])) {
            $save['play_url'] = $data['play_url'];
        }
        if (isset($data['definitions'])) {
            $save['definitions'] = is_array($data['definitions']) ? json_encode($data['definitions'], JSON_UNESCAPED_UNICODE) : $data['definitions'];
        }
        if (isset($data['trial_seconds'])) {
            $save['trial_seconds'] = (int)$data['trial_seconds'];
            $save['is_trial'] = (int)$data['trial_seconds'] > 0 ? 1 : 0;
        }
        $info->save($save);
        // duration 可能被同步修改，重算课程总时长
        Course::syncDuration((int)$info['course_id']);
        return res()->success(null, '同步成功');
    }

    /**
     * 批量按 VOD 拉取视频状态并回写 course_video
     *
     * 入参（后台手动触发）：
     *  - ids      : 指定 course_video id 列表（逗号分隔）；优先于 scope
     *  - course_id: 指定课程下的视频
     *  - scope    : 未传 ids/course_id 时生效，'pending'(默认)=未转码/转码中，'failed'=转码失败，'all'=全部有 vod_video_id
     *
     * 逐条调用 VOD GetVideoInfo + GetPlayInfo，回写 transcode_status / duration / cover_image / play_url / definitions。
     * 单条失败不影响其余，最终汇总成功/失败数量与失败明细。
     */
    public function videoSyncVod(array $params = []): \app\common\service\CHttpResponse
    {
        try {
            $vod = new AliyunVodService();
        } catch (\Throwable $e) {
            return res()->fail('VOD 配置缺失：' . $e->getMessage());
        }

        $query = (new CourseVideo())->whereNull('del_time')->where('vod_video_id', '<>', '');

        $ids = $params['ids'] ?? '';
        if (!empty($ids)) {
            $idArr = array_filter(array_map('intval', explode(',', (string)$ids)));
            $query->whereIn('id', $idArr);
        } elseif (!empty($params['course_id'])) {
            $query->where('course_id', (int)$params['course_id']);
        } else {
            $scope = $params['scope'] ?? 'pending';
            if ($scope === 'failed') {
                $query->where('transcode_status', CourseVideo::TRANSCODE_FAIL);
            } elseif ($scope === 'all') {
                // 全部含 vod_video_id 的视频
            } else {
                $query->whereIn('transcode_status', [
                    CourseVideo::TRANSCODE_NONE,
                    CourseVideo::TRANSCODE_DOING,
                ]);
            }
        }

        // 单次上限：VOD 为同步 HTTP 调用且每条节流 80ms，条数过多会让后台请求超时并长时间占用 worker；
        // 未处理完的由前端依据返回的 has_more 提示再次触发（或改造成命令行/队列任务）
        $maxBatch = 50;
        $rows = $query->order('id', 'asc')
            ->field('id,course_id,vod_video_id,cover_image,cover_snapshot_status,transcode_status')
            ->limit($maxBatch)
            ->select();
        $rows = $rows ? $rows->toArray() : [];
        if (empty($rows)) {
            return res()->success([
                'total' => 0, 'success' => 0, 'failed' => 0, 'fail_list' => [], 'has_more' => false,
            ], '无待同步视频');
        }

        $coverService = new CourseCoverService();
        $success = 0;
        $failed = 0;
        $coverSubmitted = 0; // 本次兜底提交/转存封面的视频数
        $failList = [];
        $syncedCourseIds = []; // 本次同步涉及的课程（结束后统一重算课程总时长）
        foreach ($rows as $row) {
            $videoId = (string)$row['vod_video_id'];
            try {
                $info = $vod->getVideoInfo($videoId);
                $play = $vod->getPlayInfo($videoId);
                (new CourseVideo())->where('id', $row['id'])->save([
                    'transcode_status' => $info['transcode_status'],
                    'duration'         => $info['duration'],
                    // 封面不回写：本地封面由 CourseCoverService 维护，
                    // 携带循环前的快照回写会覆盖并发回调刚写入的首帧封面，也避免无意义写库
                    'play_url'         => $play['play_url'],
                    'definitions'      => empty($play['definitions']) ? '' : json_encode($play['definitions'], JSON_UNESCAPED_UNICODE),
                    'update_time'      => msectime(),
                ]);
                $success++;
                $syncedCourseIds[(int)$row['course_id']] = (int)$row['course_id'];

                // 封面兜底：无封面时，复用 VOD 已有截图转存 or 重新提交首帧截图作业（失败不影响主同步）
                if ((string)$row['cover_image'] === '') {
                    try {
                        $videoRow = (new CourseVideo())->whereNull('del_time')->find($row['id']);
                        if (!empty($videoRow)) {
                            $coverRes = $coverService->ensureCover($videoRow);
                            if (!empty($coverRes['ok']) && (empty($coverRes['skipped']))) {
                                $coverSubmitted++;
                            } elseif (empty($coverRes['ok'])) {
                                $failList[] = [
                                    'id'       => $row['id'],
                                    'video_id' => $videoId,
                                    'reason'   => '封面：' . ($coverRes['msg'] ?? '生成失败'),
                                ];
                            }
                        }
                    } catch (\Throwable $e) {
                        Log::warning('VOD 同步封面兜底失败 id=' . $row['id'] . ' : ' . $e->getMessage());
                    }
                }
            } catch (\Throwable $e) {
                $failed++;
                $failList[] = [
                    'id'       => $row['id'],
                    'video_id' => $videoId,
                    'reason'   => mb_substr($e->getMessage(), 0, 120),
                ];
                Log::warning('VOD 批量同步失败 id=' . $row['id'] . ' videoId=' . $videoId . ' : ' . $e->getMessage());
            }
            usleep(80000); // ~80ms 节流，规避 VOD 接口限流
        }

        // 批量同步会改写 video.duration：按涉及课程逐个重算课程总时长（已去重，每课程只算一次）
        foreach ($syncedCourseIds as $cid) {
            if ($cid > 0) {
                Course::syncDuration($cid);
            }
        }

        // 命中上限说明仍有剩余待同步数据，前端据此提示再次触发
        $hasMore = count($rows) >= $maxBatch;
        return res()->success([
            'total'     => count($rows),
            'success'   => $success,
            'failed'    => $failed,
            'cover_submitted' => $coverSubmitted,
            'fail_list' => $failList,
            'limit'     => $maxBatch,
            'has_more'  => $hasMore,
        ], '同步完成：成功 ' . $success . '，失败 ' . $failed
            . ($coverSubmitted > 0 ? ('，封面截帧已提交 ' . $coverSubmitted . ' 条') : '')
            . ($hasMore ? ('；单次最多 ' . $maxBatch . ' 条，仍有剩余请再次点击同步') : ''));
    }

    /**
     * 单条重截首帧封面（后台「重截首帧」按钮）
     *
     * 说明：force 重截会覆盖已有封面（含人工设置的封面），调用方需二次确认。
     *
     * @param array $params id（course_video 主键）/ offset_ms（可选，截图时刻毫秒）
     */
    public function videoSnapshot(array $params): CHttpResponse
    {
        $id = (int)($params['id'] ?? 0);
        if ($id <= 0) {
            return res()->fail('参数错误：缺少视频ID');
        }
        $video = (new CourseVideo())->whereNull('del_time')->find($id);
        if (empty($video)) {
            return res()->fail('视频不存在');
        }
        if ((string)$video['vod_video_id'] === '') {
            return res()->fail('该视频无 VOD 视频ID（手填播放地址的视频不支持自动截帧）');
        }

        $offset = (isset($params['offset_ms']) && $params['offset_ms'] !== '') ? (int)$params['offset_ms'] : null;
        $result = (new CourseCoverService())->submitSnapshot($video, ['force' => true, 'offset_ms' => $offset]);
        if (empty($result['ok'])) {
            return res()->fail($result['msg'] ?? '提交截图失败');
        }

        return res()->success(['job_id' => $result['job_id'] ?? ''],
            '已提交首帧截图，完成后封面自动更新（可点「VOD同步」查看最新状态）');
    }

    /**
     * 从 VOD 选片：搜索 VOD 媒资列表，并标记是否已被课程视频引用
     */
    public function videoSearchVod(array $params = []): CHttpResponse
    {
        try {
            $vod = new AliyunVodService();
        } catch (\Throwable $e) {
            return res()->fail('VOD 配置缺失：' . $e->getMessage());
        }

        $keyword = trim((string)($params['keyword'] ?? ''));
        $status  = trim((string)($params['status'] ?? ''));
        $page    = max(1, (int)($params['page'] ?? 1));
        $limit   = min(50, max(1, (int)($params['limit'] ?? 10)));

        try {
            $res = $vod->searchMedia($keyword, ['page' => $page, 'size' => $limit, 'status' => $status]);
        } catch (\Throwable $e) {
            setErrLog('VOD 搜索失败：' . $e->getMessage());
            return res()->fail('VOD 搜索失败：' . mb_substr($e->getMessage(), 0, 120));
        }

        $list = $res['list'];
        if (!empty($list)) {
            // 已被课程视频引用的 VOD ID 打标，避免重复引入
            $used = (new CourseVideo())->whereIn('vod_video_id', array_column($list, 'video_id'))
                ->whereNull('del_time')->column('vod_video_id');
            $usedMap = array_flip($used);
            foreach ($list as &$item) {
                $item['imported'] = isset($usedMap[$item['video_id']]) ? 1 : 0;
            }
            unset($item);
        }

        return res()->success([
            'list'  => $list,
            'total' => (int)($res['total'] ?? count($list)),
            'page'  => $page,
            'limit' => $limit,
        ]);
    }

    public function videoDelete($id)
    {
        $info = (new CourseVideo())->whereNull('del_time')->find($id);
        if (empty($info)) {
            return res()->fail('视频不存在');
        }
        $info->save(['del_time' => msectime(), 'update_time' => msectime()]);
        // 删除视频后同步课程总时长（减少的部分需从总时长中扣除）
        Course::syncDuration((int)$info['course_id']);
        return res()->success(null, '删除成功');
    }

    // ===================== 视频上传（VOD 直传） =====================

    /**
     * 签发 VOD 上传凭证，并预建 course_video 行（transcode_status=0 未转码）
     *
     * 说明：服务端不下发文件，仅签发凭证；前端用上传 SDK 直传 VOD，
     * 之后由 VOD 回调回写 transcode_status / duration / play_url / definitions。
     * 若回调不可用，可在章节视频页点「VOD同步」按 ids 手动补偿。
     *
     * @param array $data course_id / chapter_id / title / file_name / trial_seconds / sort
     */
    public function videoUploadAuth(array $data): CHttpResponse
    {
        $courseId  = (int)($data['course_id'] ?? 0);
        $chapterId = (int)($data['chapter_id'] ?? 0);
        $fileName  = trim((string)($data['file_name'] ?? ''));
        $title     = trim((string)($data['title'] ?? ''));

        if ($courseId <= 0 || $chapterId <= 0) {
            return res()->fail('参数错误：请先选择课程与章节');
        }
        if ($fileName === '') {
            return res()->fail('缺少文件名');
        }

        // 父级存在性校验（避免孤儿数据，见验收文档 D5）
        $chapter = (new CourseChapter())->where('id', $chapterId)->whereNull('del_time')->find();
        if (empty($chapter)) {
            return res()->fail('章节不存在或已删除');
        }
        if ((int)$chapter['course_id'] !== $courseId) {
            return res()->fail('章节与课程不匹配');
        }

        try {
            $vod = new AliyunVodService();
        } catch (\Throwable $e) {
            return res()->fail('VOD 配置缺失：' . $e->getMessage());
        }

        try {
            $auth = $vod->createUploadVideo($title !== '' ? $title : $fileName, $fileName);
        } catch (\Throwable $e) {
            setErrLog($e);
            return res()->fail('VOD 凭证获取失败：' . mb_substr($e->getMessage(), 0, 120));
        }
        if (empty($auth['video_id']) || empty($auth['upload_auth'])) {
            return res()->fail('VOD 凭证获取失败');
        }

        $now = msectime();
        $trial = (int)($data['trial_seconds'] ?? 0);
        $id = (new CourseVideo())->insertAuto([
            'chapter_id'       => $chapterId,
            'course_id'        => $courseId,
            'title'            => $title !== '' ? $title : $fileName,
            'vod_video_id'     => $auth['video_id'],
            'duration'         => 0,
            'cover_image'      => '',
            'play_url'         => '',
            'trial_seconds'    => $trial,
            'is_trial'         => $trial > 0 ? 1 : 0,
            // 等待上传与转码：回调到达后置为 2（完成）才可播放
            'transcode_status' => CourseVideo::TRANSCODE_NONE,
            'audit_status'     => CourseVideo::AUDIT_PASS,
            'sort'             => (int)($data['sort'] ?? 0),
            'create_time'      => $now,
            'update_time'      => $now,
        ]);
        if (!$id) {
            // VOD 侧媒资已创建，本地入库失败会形成「孤儿媒资」，记录 VideoId 便于人工回收
            setErrLog('VOD 凭证已签发但 course_video 入库失败：vod_video_id=' . $auth['video_id']
                . ' course_id=' . $courseId . ' chapter_id=' . $chapterId);
            return res()->fail('视频记录创建失败（VOD视频ID：' . $auth['video_id'] . '，请勿重复上传，联系技术回收）');
        }

        // 说明：
        // - 小写字段：本项目前端（chapter.js）使用；
        // - 大驼峰字段：阿里云上传 SDK（aliyun-vod-upload-sdk 2.x）的 getAuth 要求「后端原样透传
        //   OpenAPI 原始字段」，SDK 内部自动 base64 解码 UploadAuth/UploadAddress。
        return res()->success([
            'id'             => (int)$id,
            'video_id'       => $auth['video_id'],
            'upload_address' => $auth['upload_address'],
            'upload_auth'    => $auth['upload_auth'],
            'request_id'     => $auth['request_id'],
            'VideoId'        => $auth['video_id'],
            'UploadAddress'  => $auth['upload_address'],
            'UploadAuth'     => $auth['upload_auth'],
            'RequestId'      => $auth['request_id'],
        ], '凭证已签发，请上传视频');
    }

    /**
     * 刷新上传凭证（凭证过期 / 断点续传时调用），VideoId 不变
     */
    public function videoRefreshAuth($id): CHttpResponse
    {
        // 支持两种定位方式：course_video.id 或 VOD 视频ID（上传 SDK 续传时只有 videoId）
        $videoId = trim((string)($id['video_id'] ?? ''));
        if ($videoId !== '') {
            $info = (new CourseVideo())->where('vod_video_id', $videoId)->whereNull('del_time')->find();
        } else {
            $info = (new CourseVideo())->whereNull('del_time')->find((int)($id['id'] ?? 0));
        }
        if (empty($info)) {
            return res()->fail('视频不存在');
        }
        if ((string)$info['vod_video_id'] === '') {
            return res()->fail('该视频无 VOD 视频ID');
        }

        try {
            $vod  = new AliyunVodService();
            $auth = $vod->refreshUploadVideo((string)$info['vod_video_id']);
        } catch (\Throwable $e) {
            setErrLog($e);
            return res()->fail('VOD 凭证刷新失败：' . mb_substr($e->getMessage(), 0, 120));
        }

        return res()->success([
            'id'             => (int)$info['id'],
            'video_id'       => $auth['video_id'],
            'upload_address' => $auth['upload_address'],
            'upload_auth'    => $auth['upload_auth'],
            'request_id'     => $auth['request_id'],
            'VideoId'        => $auth['video_id'],
            'UploadAddress'  => $auth['upload_address'],
            'UploadAuth'     => $auth['upload_auth'],
            'RequestId'      => $auth['request_id'],
        ], '凭证已刷新');
    }

    /**
     * 商品搜索（「关联商品」/「课程包关联商品」选择弹层）
     * 默认仅返回上架、非礼包、未删除商品；ids 非空时按 ID 回显已选项（回显不受筛选条件限制）
     *
     * 可选规则（由调用方按业务下发）：
     *   - virtual_only=1：仅虚拟商品（课程包关联商品：下单后需自动发放权益码，普通商品无法履约）
     *   - all_status=1  ：上架 + 下架均可选（课程包允许先绑定商品，再决定何时上架）
     */
    public function goodsSearch(array $params = []): CHttpResponse
    {
        $keyword = trim((string)($params['keyword'] ?? ''));
        $ids = trim((string)($params['ids'] ?? ''));
        $limit = min(50, max(1, (int)($params['limit'] ?? 20)));
        $virtualOnly = !empty($params['virtual_only']);
        $allStatus = !empty($params['all_status']);

        $query = (new MallGoods())->where('is_gift', 0)->whereNull('del_time');
        if (!$allStatus) {
            $query->where('status', 1);
        }
        if ($virtualOnly) {
            // MallGoods.type：0=普通商品、1=虚拟商品
            $query->where('type', 1);
        }
        if ($ids !== '') {
            // 回显已选：按 ID 精确取（不受关键词影响）
            $idArr = array_slice(array_values(array_filter(array_map('intval', explode(',', $ids)))), 0, 50);
            if (empty($idArr)) {
                return res()->success(['list' => []]);
            }
            $query->whereIn('id', $idArr);
        } elseif ($keyword !== '') {
            if (ctype_digit($keyword)) {
                $query->where(function ($q) use ($keyword) {
                    $q->where('id', (int)$keyword)->whereOr('name', 'like', '%' . $keyword . '%');
                });
            } else {
                $query->where('name', 'like', '%' . $keyword . '%');
            }
        }

        $rows = $query->field('id,name,type,status,image')->order('id', 'desc')->limit($limit)->select();
        $rows = $rows ? $rows->toArray() : [];
        foreach ($rows as &$row) {
            $row['image_url'] = $this->toFullUrl($row['image'] ?? '');
            // 供选择器列表展示：课程包需能看出商品类型与上架/下架状态
            $row['type_name'] = (int)$row['type'] === 1 ? '虚拟' : '普通';
            $row['status_name'] = (int)$row['status'] === 1 ? '上架' : '下架';
        }
        unset($row);

        return res()->success(['list' => $rows]);
    }

    // ===================== 课程包 =====================

    public function packageList($data = [])
    {
        $list = (new CoursePackage())->whereNull('del_time')
            ->order('id', 'desc')
            ->field('id,name,cover_image,price,goods_id,status,course_count,description,create_time')
            ->select();
        $list = $list ? $list->toArray() : [];
        // 关联商品信息（名称 / 上下架）：新规则允许绑定「下架」的虚拟商品，列表需能一眼看出待上架项
        $goodsIds = array_values(array_filter(array_map('intval', array_column($list, 'goods_id'))));
        $goodsMap = [];
        if (!empty($goodsIds)) {
            $goodsRows = (new MallGoods())->whereIn('id', $goodsIds)->whereNull('del_time')
                ->field('id,name,type,status')->select();
            foreach (($goodsRows ? $goodsRows->toArray() : []) as $g) {
                $goodsMap[(int)$g['id']] = $g;
            }
        }
        foreach ($list as &$item) {
            $item['cover_image_url'] = $this->toFullUrl($item['cover_image']);
            $gid = (int)$item['goods_id'];
            $item['goods_name'] = $goodsMap[$gid]['name'] ?? '';
            if ($gid <= 0) {
                // 未关联商品
                $item['goods_status'] = -1;
                $item['goods_status_name'] = '';
            } else {
                // -2 表示关联的商品已删除/不存在
                $item['goods_status'] = isset($goodsMap[$gid]) ? (int)$goodsMap[$gid]['status'] : -2;
                $item['goods_status_name'] = $item['goods_status'] === 1
                    ? '上架'
                    : ($item['goods_status'] === 0 ? '下架' : '已删除');
            }
        }
        unset($item);
        return res()->success(['list' => $list]);
    }

    /**
     * 校验课程包关联商品：仅允许「虚拟商品」（上架 / 下架均可），goods_id=0 表示不关联
     * 规则来源：课程包下单后需自动发放虚拟权益码，普通商品 / 礼包商品无法履约
     *
     * @return CHttpResponse|null 校验失败返回响应，通过返回 null
     */
    private function checkPackageGoodsId(int $goodsId): ?CHttpResponse
    {
        if ($goodsId <= 0) {
            return null;
        }
        $goods = (new MallGoods())->where('id', $goodsId)->whereNull('del_time')->find();
        if (empty($goods)) {
            return res()->fail('关联商品不存在或已删除');
        }
        if ((int)$goods['is_gift'] === 1) {
            return res()->fail('关联商品不能是礼包商品');
        }
        if ((int)$goods['type'] !== 1) {
            return res()->fail('关联商品必须是虚拟商品（当前为普通商品）');
        }
        return null;
    }

    /**
     * 校验「一个商品只能绑定一个课程包」
     *
     * 用于课程包新增/编辑：同一 goods_id 若已被其它未删除的课程包占用（无论上下架）则拒绝。
     * goods_id=0（未关联商品）不参与唯一性校验。
     *
     * @param int $goodsId   关联商品ID
     * @param int $excludeId 编辑时排除自身课程包ID
     * @return CHttpResponse|null 校验失败返回响应，通过返回 null
     */
    private function checkPackageGoodsUnique(int $goodsId, int $excludeId = 0): ?CHttpResponse
    {
        if ($goodsId <= 0) {
            return null;
        }
        $query = (new CoursePackage())->where('goods_id', $goodsId)->whereNull('del_time');
        if ($excludeId > 0) {
            $query->where('id', '<>', $excludeId);
        }
        $exists = $query->field('id,name')->find();
        if (!empty($exists)) {
            return res()->fail('该商品已绑定课程包「' . $exists['name'] . '」，一个商品只能绑定一个课程包');
        }
        return null;
    }

    public function packageAdd($data)
    {
        try {
            $goodsId = (int)($data['goods_id'] ?? 0);
            if ($err = $this->checkPackageGoodsId($goodsId)) {
                return $err;
            }
            if ($err = $this->checkPackageGoodsUnique($goodsId)) {
                return $err;
            }
            $now = msectime();
            $id = (new CoursePackage())->insertAuto([
                'name' => $data['name'],
                'cover_image' => $data['cover_image'] ?? '',
                'price' => (float)($data['price'] ?? 0),
                'goods_id' => $goodsId,
                'status' => (int)($data['status'] ?? 1),
                'course_count' => 0,
                'description' => $data['description'] ?? '',
                'create_time' => $now, 'update_time' => $now,
            ]);
            return $id ? res()->success(['id' => $id], '添加成功') : res()->fail('添加失败');
        } catch (\Exception $e) {
            setErrLog($e);
            return res()->fail('添加失败');
        }
    }

    public function packageSave($data)
    {
        try {
            $info = (new CoursePackage())->whereNull('del_time')->find($data['id']);
            if (empty($info)) {
                return res()->fail('课程包不存在');
            }
            $goodsId = (int)($data['goods_id'] ?? 0);
            if ($err = $this->checkPackageGoodsId($goodsId)) {
                return $err;
            }
            if ($err = $this->checkPackageGoodsUnique($goodsId, (int)$info['id'])) {
                return $err;
            }
            $info->save([
                'name' => $data['name'],
                'cover_image' => $data['cover_image'] ?? '',
                'price' => (float)($data['price'] ?? 0),
                'goods_id' => $goodsId,
                'status' => (int)($data['status'] ?? 1),
                'description' => $data['description'] ?? '',
                'update_time' => msectime(),
            ]);
            return res()->success(null, '保存成功');
        } catch (\Exception $e) {
            setErrLog($e);
            return res()->fail('保存失败');
        }
    }

    /**
     * 设置课程包内课程（全量替换），并回写课程数
     */
    public function packageSetCourses($packageId, array $courseIds)
    {
        $packageId = (int)$packageId;
        if ($packageId <= 0) {
            return res()->fail('参数错误');
        }
        $package = (new CoursePackage())->whereNull('del_time')->find($packageId);
        if (empty($package)) {
            return res()->fail('课程包不存在');
        }

        // 归一化：转整型、去重、剔除不存在 / 已删除的课程（顺序按提交顺序保留）
        $want = array_values(array_unique(array_filter(array_map('intval', $courseIds))));
        if (!empty($want)) {
            $exists = (new Course())->whereIn('id', $want)->whereNull('del_time')->column('id');
            $want = array_values(array_intersect($want, array_map('intval', $exists ?: [])));
        }

        try {
            $now = msectime();
            Db::transaction(function () use ($packageId, $want, $now) {
                // 两个前提决定这里必须用 Db::table 直查（含软删行）：
                //  1) 表唯一键为 (package_id, course_id)，不含 del_time —— 「先整包软删再插入同键新行」第二次必撞 1062；
                //  2) 模型走 TimestampModel 的软删全局作用域 —— 用模型查询看不到软删行，会把待恢复的行当成新行重复插入。
                // 处理方式：已存在的行（含软删行）恢复并更新排序，新增行插入，本次未选中的有效行软删。
                $rows = Db::table('course_package_course')->where('package_id', $packageId)
                    ->field('id,course_id,del_time')->select()->toArray();
                $existIdMap = [];
                foreach ($rows as $row) {
                    $existIdMap[(int)$row['course_id']] = (int)$row['id'];
                }

                foreach ($want as $i => $cid) {
                    if (isset($existIdMap[$cid])) {
                        Db::table('course_package_course')->where('id', $existIdMap[$cid])
                            ->update(['del_time' => null, 'sort' => $i]);
                        unset($existIdMap[$cid]);
                    } else {
                        Db::table('course_package_course')->insert([
                            'package_id' => $packageId, 'course_id' => $cid,
                            'sort' => $i, 'create_time' => $now, 'del_time' => null,
                        ]);
                    }
                }

                // 本次未选中且仍有效的旧关联：软删
                if (!empty($existIdMap)) {
                    Db::table('course_package_course')->whereIn('id', array_values($existIdMap))
                        ->whereNull('del_time')
                        ->update(['del_time' => $now]);
                }

                (new CoursePackage())->where('id', $packageId)->save([
                    'course_count' => count($want), 'update_time' => $now,
                ]);
            });
            return res()->success(['course_count' => count($want)], '设置成功');
        } catch (\Throwable $e) {
            setErrLog($e);
            return res()->fail('设置失败：' . mb_substr($e->getMessage(), 0, 120));
        }
    }

    /**
     * 读取课程包内已关联课程ID（供"设置课程"弹层回显，避免全量替换误清空）
     */
    public function packageCourseIds($packageId)
    {
        $packageId = (int)$packageId;
        if ($packageId <= 0) {
            return res()->fail('参数错误');
        }
        $info = (new CoursePackage())->whereNull('del_time')->find($packageId);
        if (empty($info)) {
            return res()->fail('课程包不存在');
        }
        $ids = (new CoursePackageCourse())->where('package_id', $packageId)
            ->whereNull('del_time')->order('sort', 'asc')->column('course_id');
        return res()->success(['course_ids' => array_map('intval', $ids)]);
    }

    public function packageDelete($id)
    {
        $info = (new CoursePackage())->whereNull('del_time')->find($id);
        if (empty($info)) {
            return res()->fail('课程包不存在');
        }
        (new CoursePackageCourse())->where('package_id', $id)->whereNull('del_time')
            ->save(['del_time' => msectime()]);
        $info->save(['del_time' => msectime(), 'status' => CoursePackage::STATUS_OFF, 'update_time' => msectime()]);
        return res()->success(null, '删除成功');
    }

    // ===================== 评论审核 =====================

    public function commentList($data)
    {
        list($page, $limit, $where) = (new CourseComment())->buildTableParames($data);
        // 表格搜索/时间范围经 filter+op 传入，必须并入库条件，否则搜索框点了无反应
        $model = (new CourseComment())->whereNull('del_time')->where($where);
        if (!empty($data['course_id'])) {
            $model->where('course_id', (int)$data['course_id']);
        }
        if (isset($data['status']) && $data['status'] !== '') {
            $model->where('status', (int)$data['status']);
        }
        $list = $model->order('create_time', 'desc')->order('id', 'desc')
            // 注意：模型 paginate 的签名为 paginate($listRows, $simple, $config)，
            // 传 ($limit,'*','page',$page) 会把 '*' 当成 $simple=true → 进入 simple 分页，
            // 导致响应 total/last_page 为 null（layui 的 count 取 total → 分页条异常）。
            ->paginate(['list_rows' => $limit, 'page' => $page]);
        if ($list && method_exists($list, 'items')) {
            // paginate()->items() 为模型对象集合，array_column 取值为空，须逐个读取
            $cids = [];
            $uids = [];
            $commentIds = [];
            foreach ($list->items() as $it) {
                $cids[] = (int)$it['course_id'];
                $uids[] = (int)$it['uid'];
                $commentIds[] = (int)$it['id'];
            }
            $courseTitles = (new Course())->whereIn('id', $cids)->column('title', 'id');
            $users = !empty($uids) ? (new \app\common\model\Users())->whereIn('id', $uids)->column('*', 'id') : [];
            // 审核需看到评论图片：批量聚合 course_comment_image（避免 N+1）
            $imageMap = [];
            if (!empty($commentIds)) {
                $imgRows = (new CourseCommentImage())->whereIn('comment_id', $commentIds)
                    ->order('sort', 'asc')->order('id', 'asc')->field('comment_id,image')->select();
                foreach (($imgRows ? $imgRows->toArray() : []) as $img) {
                    $imageMap[(int)$img['comment_id']][] = $this->toFullUrl($img['image']);
                }
            }
            foreach ($list->items() as &$item) {
                $item['status_name'] = CourseComment::STATUS_MAP[(int)$item['status']] ?? '';
                $item['course_title'] = $courseTitles[$item['course_id']] ?? '';
                $u = $users[$item['uid']] ?? [];
                $item['nickname'] = $u['nickname'] ?? ($u['username'] ?? '');
                $item['avatar_url'] = !empty($u['avatar']) ? $this->toFullUrl($u['avatar']) : '';
                $item['images'] = $imageMap[(int)$item['id']] ?? [];
            }
        }
        return res()->success($list);
    }

    public function commentPass($id)
    {
        $info = (new CourseComment())->whereNull('del_time')->find($id);
        if (empty($info)) {
            return res()->fail('评论不存在');
        }
        $info->save(['status' => CourseComment::STATUS_PASS, 'audit_time' => msectime(), 'update_time' => msectime()]);
        // 课程评论数（仅审核通过）实时维护
        $this->recountCourseComment((int)$info['course_id']);
        return res()->success(null, '审核通过');
    }

    public function commentReject($id)
    {
        $info = (new CourseComment())->whereNull('del_time')->find($id);
        if (empty($info)) {
            return res()->fail('评论不存在');
        }
        $info->save(['status' => CourseComment::STATUS_REJECT, 'audit_time' => msectime(), 'update_time' => msectime()]);
        $this->recountCourseComment((int)$info['course_id']);
        return res()->success(null, '已驳回');
    }

    public function commentDelete($id)
    {
        $info = (new CourseComment())->whereNull('del_time')->find($id);
        if (empty($info)) {
            return res()->fail('评论不存在');
        }
        $info->save(['del_time' => msectime(), 'update_time' => msectime()]);
        $this->recountCourseComment((int)$info['course_id']);
        return res()->success(null, '删除成功');
    }

    private function recountCourseComment(int $courseId): void
    {
        $cnt = (new CourseComment())->where('course_id', $courseId)
            ->where('status', CourseComment::STATUS_PASS)->whereNull('del_time')->count();
        (new Course())->where('id', $courseId)->save(['comment_count' => $cnt, 'update_time' => msectime()]);
    }

    // ===================== 敏感词 =====================

    public function wordList($data = [])
    {
        $list = (new SensitiveWord())->whereNull('del_time')
            ->order('id', 'desc')->field('id,word,status,create_time')->select();
        return res()->success(['list' => $list ? $list->toArray() : []]);
    }

    public function wordAdd($data)
    {
        try {
            if (empty(trim((string)($data['word'] ?? '')))) {
                return res()->fail('敏感词不能为空');
            }
            // word 列为 varchar(64)，严格模式下超长会抛 1406，这里先给出明确提示
            if (mb_strlen(trim((string)$data['word'])) > 64) {
                return res()->fail('敏感词长度不能超过 64 个字符');
            }
            $id = (new SensitiveWord())->insertAuto([
                'word' => $data['word'],
                'status' => (int)($data['status'] ?? 1),
                'create_time' => msectime(),
            ]);
            return $id ? res()->success(['id' => $id], '添加成功') : res()->fail('添加失败');
        } catch (\Exception $e) {
            setErrLog($e);
            return res()->fail('添加失败');
        }
    }

    public function wordSave($data)
    {
        try {
            $info = (new SensitiveWord())->whereNull('del_time')->find($data['id']);
            if (empty($info)) {
                return res()->fail('敏感词不存在');
            }
            if (empty(trim((string)($data['word'] ?? '')))) {
                return res()->fail('敏感词不能为空');
            }
            if (mb_strlen(trim((string)$data['word'])) > 64) {
                return res()->fail('敏感词长度不能超过 64 个字符');
            }
            // course_sensitive_word 无 update_time 列，避免写入幽灵字段
            $info->save([
                'word' => $data['word'],
                'status' => (int)($data['status'] ?? 1),
            ]);
            return res()->success(null, '保存成功');
        } catch (\Exception $e) {
            setErrLog($e);
            return res()->fail('保存失败');
        }
    }

    public function wordModify($data)
    {
        // 字段白名单 + 参数兜底（与 modify/categoryModify 保持一致）
        $allow = ['status'];
        if (!isset($data['id'], $data['field']) || !in_array($data['field'], $allow, true)) {
            return res()->fail('不允许修改该字段');
        }
        $info = (new SensitiveWord())->whereNull('del_time')->find($data['id']);
        if (empty($info)) {
            return res()->fail('敏感词不存在');
        }
        $info->save([$data['field'] => $data['value']]);
        return res()->success(null, '操作成功');
    }

    public function wordDelete($id)
    {
        $info = (new SensitiveWord())->whereNull('del_time')->find($id);
        if (empty($info)) {
            return res()->fail('敏感词不存在');
        }
        $info->save(['del_time' => msectime()]);
        return res()->success(null, '删除成功');
    }

    // ===================== 订单（后台查看） =====================

    /**
     * 课程订单列表搜索条件白名单（与 course.js orderList 中声明 search 的列保持一致）。
     * user.* 为关联 users 表字段（用户编号/手机号/邮箱），列表 join users 后可直接作为筛选条件。
     */
    private const ORDER_FILTER_FIELDS = [
        'id', 'order_sn', 'uid', 'course_id', 'course_name', 'pay_amount', 'pay_type',
        'status', 'create_time', 'pay_time',
        'user.username', 'user.mobile', 'user.email',
    ];

    /** 订单列表搜索运算符白名单（与 SearchBuild::buildTableParames 支持的一致） */
    private const ORDER_FILTER_OPS = ['=', '>', '>=', '<', '<=', '%*%', '*%', '%*', 'range', 'in'];

    /**
     * 过滤订单列表搜索条件：剔除未声明字段与非法运算符，避免通过 filter/op 注入任意字段查询。
     */
    private function sanitizeOrderFilters(array $data): array
    {
        $filters = json_decode($data['filter'] ?? '', true);
        if (!is_array($filters) || empty($filters)) {
            // 解析失败/为空统一归一化为空条件（fail-closed），不依赖下游对非法入参的容错行为
            $data['filter'] = '{}';
            $data['op'] = '{}';
            return $data;
        }
        $ops = json_decode($data['op'] ?? '', true);
        $ops = is_array($ops) ? $ops : [];

        $validFilters = [];
        $validOps = [];
        foreach ($filters as $field => $val) {
            if (!in_array($field, self::ORDER_FILTER_FIELDS, true)) {
                continue;
            }
            // 只处理标量值，拒绝数组/对象等结构化注入
            if (is_array($val) || is_object($val)) {
                continue;
            }
            $op = (string)($ops[$field] ?? '%*%');
            if (!in_array($op, self::ORDER_FILTER_OPS, true)) {
                $op = '%*%';
            }
            $validFilters[$field] = $val;
            $validOps[$field] = $op;
        }
        $data['filter'] = json_encode($validFilters, JSON_UNESCAPED_UNICODE);
        $data['op'] = json_encode($validOps, JSON_UNESCAPED_UNICODE);
        return $data;
    }

    /**
     * 构建订单列表查询（白名单筛选 + LEFT JOIN users + 排序），列表与导出共用。
     *
     * relationSearch=true：单段筛选字段自动补 course_order. 前缀，
     * 避免 join 后与 users 同名字段（id/status/create_time 等）产生歧义。
     * LEFT JOIN 保证 users 记录缺失（历史脏数据）的订单仍可见。
     *
     * @return array{0: mixed, 1: int, 2: int} [查询对象, 页码, 每页条数]
     */
    private function buildOrderQuery(array $data): array
    {
        $data = $this->sanitizeOrderFilters($data);

        $orderModel = new CourseOrder();
        $orderModel->relationSearch = true;
        list($page, $limit, $where) = $orderModel->buildTableParames($data);

        // 关联字段裁剪：仅取展示/筛选用到的 4 列，避免 users 敏感列（password/safe_password/orange_key/card_no 等）进入结果集
        $query = (new CourseOrder())->withJoin(['user' => ['id', 'username', 'mobile', 'email']], 'LEFT')
            ->where($where)
            ->whereNull('course_order.del_time');
        if (!empty($data['order_sn'])) {
            $query->where('course_order.order_sn', $data['order_sn']);
        }
        if (!empty($data['uid'])) {
            $query->where('course_order.uid', (int)$data['uid']);
        }
        if (isset($data['status']) && $data['status'] !== '') {
            $query->where('course_order.status', (int)$data['status']);
        }
        $query->order('course_order.create_time', 'desc')->order('course_order.id', 'desc');

        return [$query, (int)$page, (int)$limit];
    }

    /**
     * 用户信息白名单（用户编号/手机号/邮箱）。
     * 关联查询会把 users 整行带出，这里只保留展示所需字段，避免密码等敏感字段透出到前端与导出。
     */
    private function orderUserFields($user): array
    {
        if (is_object($user)) {
            $user = method_exists($user, 'toArray') ? $user->toArray() : (array)$user;
        }
        $user = is_array($user) ? $user : [];
        return [
            'id'       => (int)($user['id'] ?? 0),
            'username' => (string)($user['username'] ?? ''),
            'mobile'   => (string)($user['mobile'] ?? ''),
            'email'    => (string)($user['email'] ?? ''),
        ];
    }

    public function orderList($data)
    {
        list($query, $page, $limit) = $this->buildOrderQuery($data);

        // 注意：模型 paginate 的签名为 paginate($listRows, $simple, $config)，
        // 传 ($limit,'*','page',$page) 会把 '*' 当成 $simple=true → 进入 simple 分页，
        // 导致响应 total/last_page 为 null（layui 的 count 取 total → 分页条异常）。
        $list = $query->paginate(['list_rows' => $limit, 'page' => $page]);
        if ($list && method_exists($list, 'items')) {
            $payNames = (new PaymentService())->paymentNameMap();
            foreach ($list->items() as &$item) {
                $item['status_name'] = CourseOrder::STATUS_MAP[(int)$item['status']] ?? '';
                // pay_type 存的是支付币种 coin_id（1=余额、2=积分、3=复销账户、100/101=外部渠道…），按配置取名称
                $item['pay_type_name'] = $payNames[(int)$item['pay_type']] ?? '';
                // 用户编号/手机号/邮箱（前端列展示与筛选均基于这组字段）
                $user = $this->orderUserFields($item['user'] ?? []);
                $item['user']     = $user;
                $item['username'] = $user['username'];
                $item['mobile']   = $user['mobile'];
                $item['email']    = $user['email'];
            }
            unset($item);
        }
        return res()->success($list);
    }

    public function orderDetail($id)
    {
        // join users 后 id 字段歧义，主键条件须显式带表名；关联字段裁剪同列表（避免 users 敏感列进入结果集）
        $info = (new CourseOrder())->withJoin(['user' => ['id', 'username', 'mobile', 'email']], 'LEFT')
            ->where('course_order.id', $id)
            ->whereNull('course_order.del_time')
            ->find();
        if (empty($info)) {
            return res()->fail('订单不存在');
        }
        $info = $info->toArray();
        $info['status_name'] = CourseOrder::STATUS_MAP[$info['status']] ?? '';
        $info['pay_type_name'] = (new PaymentService())->paymentName((int)$info['pay_type']);
        $user = $this->orderUserFields($info['user'] ?? []);
        $info['user']     = $user;
        $info['username'] = $user['username'];
        $info['mobile']   = $user['mobile'];
        $info['email']    = $user['email'];
        return res()->success($info);
    }

    /**
     * 订单导出数据（沿用列表的筛选条件，最多 5000 条）
     */
    public function orderExportList($data): array
    {
        list($query) = $this->buildOrderQuery($data);
        $rows = $query->limit(5000)->select();
        $rows = $rows ? $rows->toArray() : [];
        $payNames = (new PaymentService())->paymentNameMap();
        foreach ($rows as &$row) {
            $row['status_name'] = CourseOrder::STATUS_MAP[(int)$row['status']] ?? '';
            $row['pay_type_name'] = $payNames[(int)$row['pay_type']] ?? '';
            $user = $this->orderUserFields($row['user'] ?? []);
            $row['user']     = $user;
            $row['username'] = $user['username'];
            $row['mobile']   = $user['mobile'];
            $row['email']    = $user['email'];
        }
        unset($row);
        return $rows;
    }

    // ===================== 统计 =====================

    /**
     * 课程数据趋势（近 N 天）：订单量/营收、学习人数、完课视频数、完课课程数
     * 时间列均为毫秒 bigint，按天分组使用 FROM_UNIXTIME(col / 1000)
     */
    public function statsTrend(int $days = 7): CHttpResponse
    {
        $days = in_array($days, [7, 30, 90], true) ? $days : 7;
        $todayStart = strtotime(date('Y-m-d')) * 1000;
        $start = $todayStart - ($days - 1) * 86400000;
        $end = $todayStart + 86400000;

        // 日期轴：从 N 天前到今天（与数据区间 [start, end) 对齐）
        $dates = [];
        for ($i = 0; $i < $days; $i++) {
            $dates[] = date('m-d', (int)(($start + $i * 86400000) / 1000));
        }

        // 订单量 + 营收（按支付时间）
        $orderRows = (new CourseOrder())->where('status', CourseOrder::STATUS_PAID)
            ->where('pay_time', '>=', $start)->where('pay_time', '<', $end)->whereNull('del_time')
            ->field("FROM_UNIXTIME(pay_time / 1000, '%m-%d') as day, count(id) as cnt, sum(pay_amount) as amount")
            ->group('day')->select();
        $orderCnt = $this->mapByDay($orderRows, 'cnt');
        $orderAmount = $this->mapByDay($orderRows, 'amount', true);

        // 每日学习人数（视频进度更新去重用户）
        $learnRows = (new UserVideoProgress())->where('update_time', '>=', $start)->where('update_time', '<', $end)
            ->whereNull('del_time')
            ->field("FROM_UNIXTIME(update_time / 1000, '%m-%d') as day, count(distinct uid) as cnt")
            ->group('day')->select();
        $learnUsers = $this->mapByDay($learnRows, 'cnt');

        // 每日完课视频数
        $videoFinishRows = (new UserVideoProgress())->where('status', UserVideoProgress::STATUS_COMPLETED)
            ->where('finish_time', '>=', $start)->where('finish_time', '<', $end)->whereNull('del_time')
            ->field("FROM_UNIXTIME(finish_time / 1000, '%m-%d') as day, count(id) as cnt")
            ->group('day')->select();
        $videoFinishes = $this->mapByDay($videoFinishRows, 'cnt');

        // 每日完课课程数（去重用户）
        $courseFinishRows = (new UserCourseProgress())->where('status', UserCourseProgress::STATUS_COMPLETED)
            ->where('finish_time', '>=', $start)->where('finish_time', '<', $end)->whereNull('del_time')
            ->field("FROM_UNIXTIME(finish_time / 1000, '%m-%d') as day, count(distinct uid) as cnt")
            ->group('day')->select();
        $courseFinishes = $this->mapByDay($courseFinishRows, 'cnt');

        // 按日期轴补齐（缺失日期补 0）
        $fill = function (array $map) use ($dates) {
            $out = [];
            foreach ($dates as $d) {
                $out[] = round((float)($map[$d] ?? 0), 2);
            }
            return $out;
        };

        return res()->success([
            'days'            => $days,
            'dates'           => $dates,
            'order_counts'    => $fill($orderCnt),
            'order_amounts'   => $fill($orderAmount),
            'learn_users'     => $fill($learnUsers),
            'video_finishes'  => $fill($videoFinishes),
            'course_finishes' => $fill($courseFinishes),
        ]);
    }

    /**
     * 分组结果转 [day => value]
     */
    private function mapByDay($rows, string $field, bool $float = false): array
    {
        $map = [];
        foreach (($rows ? $rows->toArray() : []) as $row) {
            $map[(string)$row['day']] = $float ? (float)$row[$field] : (int)$row[$field];
        }
        return $map;
    }

    // ===================== 拖拽排序 =====================

    /**
     * 章节拖拽排序（按传入顺序重排 sort，列表按 sort asc 展示）
     */
    public function chapterSort($ids): CHttpResponse
    {
        return $this->sortNodes(new CourseChapter(), $ids, '章节');
    }

    /**
     * 视频拖拽排序（同一章节内）
     */
    public function videoSort($ids): CHttpResponse
    {
        return $this->sortNodes(new CourseVideo(), $ids, '视频');
    }

    /**
     * 拖拽排序通用实现：顶部行 sort 最小（章节/视频列表按 sort asc，越小越前），
     * 与用户端「下一集」取 sort 升序的语义保持一致；单条 CASE UPDATE 保证原子性
     */
    private function sortNodes($model, $ids, string $label): CHttpResponse
    {
        $idArr = is_array($ids) ? $ids : explode(',', (string)$ids);
        $idArr = array_values(array_unique(array_filter(array_map('intval', $idArr))));
        if (empty($idArr)) {
            return res()->fail('参数错误');
        }
        $exist = $model->whereIn('id', $idArr)->whereNull('del_time')->column('id');
        if (count($exist) !== count($idArr)) {
            return res()->fail($label . '不存在或已删除，请刷新后重试');
        }

        $case = 'CASE id ';
        foreach ($idArr as $index => $id) {
            // 传入顺序为页面自上而下（顶部在前），列表 sort asc ⇒ 顶部行取最小值
            $case .= 'WHEN ' . (int)$id . ' THEN ' . (($index + 1) * 10) . ' ';
        }
        $case .= 'END';

        try {
            $model->whereIn('id', $idArr)->whereNull('del_time')->update(['sort' => Db::raw($case)]);
        } catch (\Throwable $e) {
            setErrLog($e);
            return res()->fail('保存排序失败');
        }

        return res()->success(null, '排序已保存');
    }

    /**
     * 课程下拉选项（章节视频页 / VOD 选片页的课程选择器）
     */
    public function options(array $params = []): CHttpResponse
    {
        $keyword = trim((string)($params['keyword'] ?? ''));
        $ids = trim((string)($params['ids'] ?? ''));
        $limit = min(200, max(1, (int)($params['limit'] ?? 50)));

        $query = (new Course())->whereNull('del_time');
        if ($ids !== '') {
            $idArr = array_slice(array_values(array_filter(array_map('intval', explode(',', $ids)))), 0, 200);
            if (empty($idArr)) {
                return res()->success(['list' => []]);
            }
            $query->whereIn('id', $idArr);
        } elseif ($keyword !== '') {
            $query->where('title', 'like', '%' . $keyword . '%');
        }

        $rows = $query->field('id,title,type,status')->order('id', 'desc')->limit($limit)->select();
        $rows = $rows ? $rows->toArray() : [];
        foreach ($rows as &$row) {
            $row['type_name'] = Course::TYPE_MAP[$row['type']] ?? $row['type'];
        }
        unset($row);

        return res()->success(['list' => $rows]);
    }

    public function stats()
    {
        $courseTotal = (new Course())->whereNull('del_time')->count();
        $openClassTotal = (new Course())->where('type', Course::TYPE_OPEN_CLASS)->whereNull('del_time')->count();
        $categoryTotal = (new CourseCategory())->whereNull('del_time')->count();
        $packageTotal = (new CoursePackage())->whereNull('del_time')->count();
        $commentTotal = (new CourseComment())->whereNull('del_time')->count();
        $commentPending = (new CourseComment())->where('status', CourseComment::STATUS_PENDING)->whereNull('del_time')->count();
        $learnTotal = (new UserCourseProgress())->whereNull('del_time')->count();
        $videoProgressTotal = (new UserVideoProgress())->whereNull('del_time')->count();
        $favoriteTotal = (new UserCourseFavorite())->whereNull('del_time')->count();
        $browseTotal = (new UserCourseBrowse())->whereNull('del_time')->count();
        $orderTotal = (new CourseOrder())->whereNull('del_time')->count();
        $orderPaid = (new CourseOrder())->where('status', CourseOrder::STATUS_PAID)->whereNull('del_time')->count();
        $pointsTotal = (new CoursePointsLog())->where('status', CoursePointsLog::STATUS_SUCCESS)->whereNull('del_time')->sum('points');
        return res()->success([
            'course_total' => (int)$courseTotal,
            'open_class_total' => (int)$openClassTotal,
            'category_total' => (int)$categoryTotal,
            'package_total' => (int)$packageTotal,
            'comment_total' => (int)$commentTotal,
            'comment_pending' => (int)$commentPending,
            'learn_total' => (int)$learnTotal,
            'video_progress_total' => (int)$videoProgressTotal,
            'favorite_total' => (int)$favoriteTotal,
            'browse_total' => (int)$browseTotal,
            'order_total' => (int)$orderTotal,
            'order_paid' => (int)$orderPaid,
            'points_total' => (int)$pointsTotal,
        ]);
    }
}
