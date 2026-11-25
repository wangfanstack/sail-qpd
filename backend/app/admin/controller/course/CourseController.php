<?php

namespace app\admin\controller\course;

use app\admin\controller\BaseController;
use app\admin\service\course\CourseAdminService;
use DI\Attribute\Inject;

class CourseController extends BaseController
{
    #[Inject]
    protected CourseAdminService $service;

    // ===================== 课程 =====================

    public function index()
    {
        if ($this->request->isAjax()) {
            $this->result($this->service->getList($this->request->get()));
        }
        return $this->fetch();
    }

    public function add()
    {
        if ($this->request->isPost()) {
            $data = $this->request->postMore([
                // 表单可能不提交 video（课程表单已移除该字段）：必须给默认空串，
                // 否则 postMore 返回 null，更新时会写入 NOT NULL 列报 1048
                ['title', ''], ['cover_image', ''], ['video', ''], ['intro', ''],
                ['duration', 0], ['sort', 0], ['status', 1],
                ['type', 'FREE'], ['category_id', 0], ['price', 0],
                ['points', 0], ['trial_mode', ''], ['trial_value', 0],
                ['is_member', 0], ['related_goods_ids', ''], ['vod_video_id', ''],
            ]);
            $this->result($this->service->add($data));
        }
        return $this->fetch();
    }

    public function edit()
    {
        $id = $this->request->get('id');
        $result = $this->service->getInfo($id);
        if ($result->isFail()) {
            $this->error($result);
        }
        $this->assign($result->getData());
        return $this->fetch();
    }

    public function save()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore([
            // 同 add：未提交字段给默认空串，避免 null 写入 NOT NULL 列（video 字段）
            'id',
            ['title', ''], ['cover_image', ''], ['video', ''], ['intro', ''],
            ['duration', 0], ['sort', 0], ['status', 1],
            ['type', 'FREE'], ['category_id', 0], ['price', 0],
            ['points', 0], ['trial_mode', ''], ['trial_value', 0],
            ['is_member', 0], ['related_goods_ids', ''], ['vod_video_id', ''],
        ]);
        $this->result($this->service->save($data));
    }

    public function modify()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore(['id', 'field', 'value']);
        $this->result($this->service->modify($data));
    }

    public function delete()
    {
        $this->checkPostRequest();
        $id = $this->request->input('id');
        $this->result($this->service->delete($id));
    }

    // ===================== 分类 =====================

    public function categoryList()
    {
        $this->result($this->service->categoryList($this->request->get()));
    }

    public function categoryAdd()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore([['name', ''], ['icon', ''], ['sort', 0], ['is_show', 1], ['status', 1]]);
        $this->result($this->service->categoryAdd($data));
    }

    public function categorySave()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore(['id', ['name', ''], ['icon', ''], ['sort', 0], ['is_show', 1], ['status', 1]]);
        $this->result($this->service->categorySave($data));
    }

    public function categoryModify()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore(['id', 'field', 'value']);
        $this->result($this->service->categoryModify($data));
    }

    public function categoryDelete()
    {
        $this->checkPostRequest();
        $this->result($this->service->categoryDelete($this->request->input('id')));
    }

    // ===================== 章节 =====================

    public function chapterList()
    {
        $courseId = $this->request->get('course_id', 0);
        $this->result($this->service->chapterList((int)$courseId));
    }

    public function chapterAdd()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore([['course_id', 0], ['title', ''], ['sort', 0], ['is_trial', 0]]);
        $this->result($this->service->chapterAdd($data));
    }

    public function chapterSave()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore(['id', ['title', ''], ['sort', 0], ['is_trial', 0]]);
        $this->result($this->service->chapterSave($data));
    }

    public function chapterDelete()
    {
        $this->checkPostRequest();
        $this->result($this->service->chapterDelete($this->request->input('id')));
    }

    // ===================== 视频 =====================

    public function videoList()
    {
        $chapterId = $this->request->get('chapter_id', 0);
        $this->result($this->service->videoList((int)$chapterId));
    }

    public function videoAdd()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore([
            ['chapter_id', 0], ['course_id', 0], ['title', ''], ['duration', 0],
            ['cover_image', ''], ['play_url', ''], ['vod_video_id', ''],
            ['trial_seconds', 0], ['transcode_status', 2], ['audit_status', 1], ['sort', 0],
        ]);
        $this->result($this->service->videoAdd($data));
    }

    public function videoSave()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore([
            'id', ['title', ''], ['duration', 0], ['cover_image', ''], ['play_url', ''],
            ['vod_video_id', ''], ['trial_seconds', 0],
            ['transcode_status', 2], ['audit_status', 1], ['sort', 0],
        ]);
        $this->result($this->service->videoSave($data));
    }

    public function videoSync()
    {
        $this->checkPostRequest();
        $this->result($this->service->videoSync($this->request->post()));
    }

    /**
     * 批量按 VOD 拉取视频状态并回写（手动触发）
     * 参数：ids 逗号分隔 / course_id / scope(pending|failed|all)
     */
    public function videoSyncVod()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore([
            ['ids', ''],
            ['course_id', 0],
            ['scope', 'pending'],
        ]);
        $this->result($this->service->videoSyncVod($data));
    }

    /**
     * 单条重截首帧封面（后台「重截首帧」按钮）
     * 参数：id（course_video 主键）、offset_ms（可选，截图时刻毫秒）
     */
    public function videoSnapshot()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore([
            ['id', 0],
            ['offset_ms', ''],
        ]);
        $this->result($this->service->videoSnapshot($data));
    }

    /**
     * 商品搜索（「关联商品」/「课程包关联商品」选择弹层；只读接口）
     */
    public function goodsSearch()
    {
        $this->result($this->service->goodsSearch([
            'keyword' => (string)$this->request->get('keyword', ''),
            'ids'     => (string)$this->request->get('ids', ''),
            'virtual_only' => (int)$this->request->get('virtual_only', 0),
            'all_status' => (int)$this->request->get('all_status', 0),
            'limit'   => (int)$this->request->get('limit', 20),
        ]));
    }

    /**
     * 从 VOD 选片：搜索 VOD 媒资列表（只读接口，无需 checkPostRequest）
     */
    public function videoSearchVod()
    {
        $data = $this->request->postMore([
            ['keyword', ''],
            ['status', ''],
            ['page', 1],
            ['limit', 10],
        ]);
        $this->result($this->service->videoSearchVod($data));
    }

    public function videoDelete()
    {
        $this->checkPostRequest();
        $this->result($this->service->videoDelete($this->request->input('id')));
    }

    /**
     * 签发 VOD 上传凭证（前端直传 VOD），同时预建 course_video 行
     */
    public function videoUploadAuth()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore([
            'course_id', 'chapter_id', 'title', 'file_name',
            ['trial_seconds', 0], ['sort', 0],
        ]);
        $this->result($this->service->videoUploadAuth($data));
    }

    /**
     * 刷新 VOD 上传凭证（凭证过期 / 断点续传）
     * 可用 id（course_video 主键）或 video_id（VOD 视频ID，上传 SDK 续传时携带）定位
     */
    public function videoRefreshAuth()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore([['id', 0], ['video_id', '']]);
        $this->result($this->service->videoRefreshAuth($data));
    }

    // ===================== 课程包 =====================

    public function packageList()
    {
        $this->result($this->service->packageList($this->request->get()));
    }

    public function packageAdd()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore([['name', ''], ['cover_image', ''], ['price', 0], ['goods_id', 0], ['status', 1], ['description', '']]);
        $this->result($this->service->packageAdd($data));
    }

    public function packageSave()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore(['id', ['name', ''], ['cover_image', ''], ['price', 0], ['goods_id', 0], ['status', 1], ['description', '']]);
        $this->result($this->service->packageSave($data));
    }

    public function packageSetCourses()
    {
        $this->checkPostRequest();
        $packageId = $this->request->post('package_id', 0);
        // 注意：webman 的 post() 是纯键取值（isset($this->post[$name])），不支持 ThinkPHP 的 '/a' 类型后缀，
        // 写成 post('course_ids/a') 会永远取到默认值 []，导致「设置课程」提交空数组而不落库
        $courseIds = (array)$this->request->post('course_ids', []);
        $this->result($this->service->packageSetCourses((int)$packageId, $courseIds));
    }

    public function packageDelete()
    {
        $this->checkPostRequest();
        $this->result($this->service->packageDelete($this->request->input('id')));
    }

    /**
     * 读取课程包内已关联课程ID（"设置课程"弹层回显用）
     */
    public function packageCourseIds()
    {
        $this->result($this->service->packageCourseIds((int)$this->request->get('package_id', 0)));
    }

    // ===================== 评论审核 =====================

    public function commentList()
    {
        if ($this->request->isAjax()) {
            $this->result($this->service->commentList($this->request->get()));
        }
        return $this->fetch();
    }

    public function commentPass()
    {
        $this->checkPostRequest();
        $this->result($this->service->commentPass($this->request->input('id')));
    }

    public function commentReject()
    {
        $this->checkPostRequest();
        $this->result($this->service->commentReject($this->request->input('id')));
    }

    public function commentDelete()
    {
        $this->checkPostRequest();
        $this->result($this->service->commentDelete($this->request->input('id')));
    }

    // ===================== 敏感词 =====================

    public function wordList()
    {
        $this->result($this->service->wordList($this->request->get()));
    }

    public function wordAdd()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore(['word', ['status', 1]]);
        $this->result($this->service->wordAdd($data));
    }

    public function wordSave()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore(['id', 'word', ['status', 1]]);
        $this->result($this->service->wordSave($data));
    }

    public function wordModify()
    {
        $this->checkPostRequest();
        $data = $this->request->postMore(['id', 'field', 'value']);
        $this->result($this->service->wordModify($data));
    }

    public function wordDelete()
    {
        $this->checkPostRequest();
        $this->result($this->service->wordDelete($this->request->input('id')));
    }

    // ===================== 订单 =====================

    public function orderList()
    {
        if ($this->request->isAjax()) {
            $this->result($this->service->orderList($this->request->get()));
        }
        return $this->fetch();
    }

    public function orderDetail()
    {
        $id = $this->request->get('id');
        $this->result($this->service->orderDetail($id));
    }

    /**
     * 订单导出（CSV 下载，沿用列表筛选条件：filter/op 由 ?filter={json}&op={json} 传入）
     */
    public function orderExport()
    {
        $rows = $this->service->orderExportList($this->request->get());

        // CSV 公式注入防护：Excel/WPS 会把以 = + - @ 及制表符/回车开头的单元格当公式执行，
        // 对用户可控字段（用户编号/手机号/邮箱）前置单引号使其强制按文本处理
        $esc = static function ($value): string {
            $value = (string)$value;
            if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                $value = "'" . $value;
            }
            return '"' . str_replace('"', '""', $value) . '"';
        };
        $lines = [];
        $lines[] = implode(',', array_map($esc, ['订单号', '用户ID', '用户编号', '手机号', '邮箱', '课程', '课程原价', '实付金额', '支付方式', '状态', '支付时间', '下单时间']));
        foreach ($rows as $row) {
            $lines[] = implode(',', array_map($esc, [
                $row['order_sn'],
                $row['uid'],
                $row['username'] ?? '',
                $row['mobile'] ?? '',
                $row['email'] ?? '',
                $row['course_name'],
                $row['price'],
                $row['pay_amount'],
                $row['pay_type_name'] ?? '',
                $row['status_name'],
                (int)$row['pay_time'] > 0 ? date('Y-m-d H:i:s', (int)substr((string)$row['pay_time'], 0, 10)) : '',
                (int)$row['create_time'] > 0 ? date('Y-m-d H:i:s', (int)substr((string)$row['create_time'], 0, 10)) : '',
            ]));
        }
        // 前置 BOM，避免 Excel 打开中文乱码
        $csv = "\xEF\xBB\xBF" . implode("\r\n", $lines) . "\r\n";
        return response($csv, 200, [
            'Content-Type'        => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="course_orders_' . date('YmdHis') . '.csv"',
        ]);
    }

    // ===================== 统计 =====================

    public function stats()
    {
        $this->result($this->service->stats());
    }

    /**
     * 数据趋势（近 7/30/90 天）
     */
    public function statsTrend()
    {
        $this->result($this->service->statsTrend((int)$this->request->get('days', 7)));
    }

    // ===================== 拖拽排序 =====================

    public function chapterSort()
    {
        $this->checkPostRequest();
        $this->result($this->service->chapterSort($this->request->post('ids')));
    }

    public function videoSort()
    {
        $this->checkPostRequest();
        $this->result($this->service->videoSort($this->request->post('ids')));
    }

    // ===================== 课程选项 =====================

    public function options()
    {
        $this->result($this->service->options([
            'keyword' => (string)$this->request->get('keyword', ''),
            'ids'     => (string)$this->request->get('ids', ''),
            'limit'   => (int)$this->request->get('limit', 50),
        ]));
    }

    // ===================== 独立页面（P3） =====================

    /** 分类管理页 */
    public function categoryPage()
    {
        return $this->fetch();
    }

    /** 课程包管理页 */
    public function packagePage()
    {
        return $this->fetch();
    }

    /** 敏感词管理页 */
    public function wordPage()
    {
        return $this->fetch();
    }

    /** 章节视频管理页（?course_id=） */
    public function chapterPage()
    {
        return $this->fetch();
    }

    /** 数据统计页 */
    public function statsPage()
    {
        return $this->fetch();
    }

    /** VOD 选片页（?chapter_id= 可选） */
    public function vodPage()
    {
        return $this->fetch();
    }
}
