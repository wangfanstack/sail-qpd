<?php

namespace app\common\model\course;

use app\common\model\BaseModel;

/**
 * course_video 章节视频表
 * @property integer $id (主键)
 * @property integer $chapter_id 章节ID
 * @property integer $course_id 课程ID（冗余）
 * @property string  $vod_video_id VOD 视频ID
 * @property string  $title 视频标题
 * @property integer $duration 视频时长（秒）
 * @property string  $cover_image 封面（自有 OSS 相对路径；兼容完整 URL）
 * @property integer $cover_snapshot_status 封面截帧状态【0=未生成、1=生成中、2=已生成、3=失败】
 * @property integer $cover_snapshot_time 封面截帧提交/完成时间（毫秒）
 * @property string  $play_url 播放地址
 * @property integer $transcode_status 转码状态【0=未转码、1=转码中、2=完成、3=失败】
 * @property string  $definitions 清晰度 JSON
 * @property integer $audit_status 审核状态【0=待审、1=通过、2=未通过】
 * @property integer $trial_seconds 视频级试看秒数（0=继承课程级）
 * @property integer $is_trial 派生标记：是否可试看
 * @property integer $sort 排序
 * @property integer $create_time
 * @property integer $update_time
 * @property integer $del_time
 */
class CourseVideo extends BaseModel
{
    /** 转码状态 */
    const TRANSCODE_NONE = 0;
    const TRANSCODE_DOING = 1;
    const TRANSCODE_DONE = 2;
    const TRANSCODE_FAIL = 3;

    /** 审核状态 */
    const AUDIT_PENDING = 0;
    const AUDIT_PASS = 1;
    const AUDIT_REJECT = 2;

    /** 封面截帧状态（VOD 首帧截图） */
    const COVER_SNAPSHOT_NONE = 0;    // 未生成
    const COVER_SNAPSHOT_DOING = 1;   // 生成中（截图作业已提交）
    const COVER_SNAPSHOT_DONE = 2;    // 已生成（已转存并落库）
    const COVER_SNAPSHOT_FAIL = 3;    // 失败

    protected $connection = 'mysql';
    protected $table = 'course_video';
    protected $pk = 'id';

    /**
     * 清晰度 JSON 反序列化
     */
    public function getDefinitionsAttr($value)
    {
        if (empty($value)) {
            return [];
        }
        $arr = json_decode((string)$value, true);
        return is_array($arr) ? $arr : [];
    }

    /**
     * 视频是否可试看（试看秒数 > 0 即视为可试看）
     */
    public function isTrialAble(): bool
    {
        return (int)$this->trial_seconds > 0;
    }

    /**
     * 视频是否可公开播放（仅转码完成且审核通过）
     */
    public function isPlayable(): bool
    {
        return $this->transcode_status == self::TRANSCODE_DONE
            && $this->audit_status == self::AUDIT_PASS;
    }
}
