<?php

namespace app\common\model\course;

use app\common\model\BaseModel;

/**
 * course 培训课程表
 * 课时口径：一个课时对应一个 course_video（视频），课时总数 = course_video 未删除计数（运行时统计，不在 course 表冗余存储）。
 * @property integer $id (主键)
 * @property string  $title 课程名称
 * @property string  $cover_image 封面图片（OSS 相对路径）
 * @property string  $video 视频地址（OSS 相对路径，兼容旧单层结构）
 * @property string  $intro 课程介绍（富文本 HTML）
 * @property integer $duration 课程时长（秒）
 * @property string  $type 课程类型【FREE=免费、PAID=付费、OPEN_CLASS=开班课、MEMBER_ONLY=会员专享(预留)】
 * @property integer $category_id 分类ID
 * @property float   $price 价格
 * @property integer $points 完课奖励积分
 * @property string  $trial_mode 试看兜底模式（second=按秒）
 * @property integer $trial_value 课程级试看秒数
 * @property integer $is_member 是否会员专享（预留）
 * @property integer $view_count 学习人数（去重）
 * @property integer $comment_count 评论数
 * @property integer $favorite_count 收藏数
 * @property string  $related_goods_ids 关联商品ID（JSON）
 * @property integer $publish_time 上架时间（毫秒）
 * @property string  $vod_video_id VOD 视频ID
 * @property integer $sort 排序
 * @property integer $status 状态【0=下架、1=上架】
 * @property integer $create_time
 * @property integer $update_time
 * @property integer $del_time
 */
class Course extends BaseModel
{
    /** 免费 */
    const TYPE_FREE = 'FREE';
    /** 付费 */
    const TYPE_PAID = 'PAID';
    /** 开班课 */
    const TYPE_OPEN_CLASS = 'OPEN_CLASS';
    /** 会员专享（预留） */
    const TYPE_MEMBER_ONLY = 'MEMBER_ONLY';

    /** 类型映射 */
    const TYPE_MAP = [
        self::TYPE_FREE        => '免费',
        self::TYPE_PAID        => '付费',
        self::TYPE_OPEN_CLASS  => '开班课',
        self::TYPE_MEMBER_ONLY => '会员专享',
    ];

    /** 下架 */
    const STATUS_DISABLED = 0;
    /** 上架 */
    const STATUS_ENABLED = 1;

    /** 状态映射 */
    const STATUS_MAP = [
        self::STATUS_DISABLED => '下架',
        self::STATUS_ENABLED  => '上架',
    ];

    /** 试看兜底模式：按秒 */
    const TRIAL_MODE_SECOND = 'second';

    protected $connection = 'mysql';
    protected $table = 'course';
    protected $pk = 'id';

    /**
     * 课程介绍为富文本 HTML，原样存取
     */
    public function getIntroAttr($value)
    {
        return $value ?? '';
    }

    /**
     * 关联商品ID JSON 反序列化
     */
    public function getRelatedGoodsIdsAttr($value)
    {
        if (empty($value)) {
            return [];
        }
        $arr = json_decode((string)$value, true);
        return is_array($arr) ? array_map('intval', $arr) : [];
    }

    /**
     * 课程是否允许公开浏览（开班课不公开）
     */
    public function isPublicVisible(): bool
    {
        return $this->type !== self::TYPE_OPEN_CLASS;
    }

    /**
     * 课程级试看秒数（trial_mode=second 时生效）
     */
    public function getCourseTrialSeconds(): int
    {
        if ($this->trial_mode === self::TRIAL_MODE_SECOND) {
            return (int)$this->trial_value;
        }
        return 0;
    }

    /**
     * 课时总数（= 该课程下未删除的 course_video 数量，一个视频即一个课时）。
     * 运行时统计，不在 course 表冗余存储。
     */
    public function lessonCount(): int
    {
        return (new CourseVideo())->where('course_id', $this->id)->whereNull('del_time')->count();
    }

    /**
     * 重算并同步课程总时长（秒）= 该课程下全部有效视频（未删除且 duration>0）时长之和。
     *
     * 必须调用的场景：章节视频的 添加 / 修改 / 删除 / VOD 批量同步 / VOD 转码完成回调回写视频时长。
     * 不调用会导致 course.duration 长期为 0，课程列表、课程详情的 duration 字段以及学习进度百分比全部失真。
     *
     * 默认处理约定：
     *  - 课程下无视频、或视频时长均为 0（如尚未转码完成）→ 写入 0（前端按 0 展示/占位）；
     *  - 课程不存在或已软删除 → 静默返回 0，不做更新；
     *  - 返回重算后的总时长，便于调用方直接使用。
     *
     * @param int $courseId 课程ID
     * @return int 重算后的课程总时长（秒）
     */
    public static function syncDuration(int $courseId): int
    {
        if ($courseId <= 0) {
            return 0;
        }
        $total = (int)(new CourseVideo())->where('course_id', $courseId)
            ->whereNull('del_time')
            ->where('duration', '>', 0)
            ->sum('duration');
        self::where('id', $courseId)->whereNull('del_time')->update([
            'duration'    => $total,
            'update_time' => msectime(),
        ]);
        return $total;
    }
}
