<?php

namespace app\api\controller\course;

use app\api\service\course\CourseService;
use app\api\service\course\CourseOrderService;
use app\api\service\course\CoursePackageService;
use app\api\service\course\CourseClassService;
use app\api\controller\BaseController;
use app\common\basic\Request;
use DI\Attribute\Inject;

/**
 * 课程模块用户端控制器
 * 覆盖：分类/列表/详情/排行榜/Banner/播放/进度/我的课程/他们也在学/学习积分/浏览/评论/收藏/订单/课程包/开班课。
 */
class CourseController extends BaseController
{
    #[Inject]
    protected CourseService $courseService;

    #[Inject]
    protected CourseOrderService $orderService;

    #[Inject]
    protected CoursePackageService $packageService;

    #[Inject]
    protected CourseClassService $classService;

    // ============ 展示域（公开） ============

    /** 2.1 分类列表 */
    public function categoryList(Request $request)
    {
        $this->result($this->courseService->categoryList());
    }

    /** 2.2 课程列表 */
    public function list(Request $request)
    {
        $params = $request->getMore([['page', 1], ['limit', 10], ['category_id', 0], ['keyword', ''], ['sort', 'latest']]);
        $this->result($this->courseService->getList(
            $this->userId, (int)$params['page'], (int)$params['limit'],
            (int)$params['category_id'], (string)$params['keyword'], (string)$params['sort']
        ));
    }

    /** 2.3 课程详情 */
    public function detail(Request $request)
    {
        $params = $request->getMore([['id', 0]]);
        $this->result($this->courseService->getDetail($this->userId, (int)$params['id']));
    }

    /** 2.4 排行榜 */
    public function ranking(Request $request)
    {
        $params = $request->getMore([['limit', 10]]);
        $this->result($this->courseService->getRanking((int)$params['limit']));
    }

    /** 2.5 Banner */
    public function banner(Request $request)
    {
        $this->result($this->courseService->getBanner());
    }

    // ============ 播放与学习域（登录） ============

    /** 3.1 播放信息 */
    public function playInfo(Request $request)
    {
        $params = $request->getMore([['video_id', 0]]);
        $this->result($this->courseService->getPlayInfo($this->userId, (int)$params['video_id']));
    }

    /** 3.2 进度上报 */
    public function progressReport(Request $request)
    {
        $params = $request->postMore([
            ['video_id', 0], ['course_id', 0], ['position', 0],
            ['duration_delta', 0], ['event', 'heartbeat'], ['is_finish', 0],
        ]);
        $this->result($this->courseService->reportProgress(
            $this->userId, (int)$params['video_id'], (int)$params['course_id'],
            (int)$params['position'], (int)$params['duration_delta'],
            (string)$params['event'], (int)$params['is_finish']
        ));
    }

    /** 3.3 我的课程 */
    public function learnOverview(Request $request)
    {
        $params = $request->getMore([['status', -1], ['page', 1], ['limit', 10]]);
        $this->result($this->courseService->learnOverview($this->userId, (int)$params['status'], (int)$params['page'], (int)$params['limit']));
    }

    /** 3.4 他们也在学 */
    public function learnPeers(Request $request)
    {
        $params = $request->getMore([['page', 1], ['limit', 10]]);
        $this->result($this->courseService->learnPeers($params['page'], $params['limit']));
    }

    /** 3.5 学习积分明细 */
    public function pointsList(Request $request)
    {
        $params = $request->getMore([['page', 1], ['limit', 10]]);
        $this->result($this->courseService->pointsList($this->userId, (int)$params['page'], (int)$params['limit']));
    }

    /** 3.6 浏览记录 */
    public function browseList(Request $request)
    {
        $params = $request->getMore([['page', 1], ['limit', 10]]);
        $this->result($this->courseService->browseList($this->userId, (int)$params['page'], (int)$params['limit']));
    }

    /** 3.3.2 我的课程包/权益码 */
    public function voucherList(Request $request)
    {
        $params = $request->getMore([['status', -1], ['page', 1], ['limit', 10]]);
        $this->result($this->packageService->myVouchers($this->userId, (int)$params['status'], (int)$params['page'], (int)$params['limit']));
    }

    /** 3.3.3 权益码数量 */
    public function voucherCount(Request $request)
    {
        $this->result($this->packageService->voucherCount($this->userId));
    }

    // ============ 购买域（登录） ============

    /** 4.1 下单 */
    public function orderCreate(Request $request)
    {
        $params = $request->postMore([['course_id', 0], ['platform', '']]);
        $this->result($this->orderService->create($this->userId, (int)$params['course_id'], (string)$params['platform']));
    }

    /** 4.2 发起支付 */
    public function orderPay(Request $request)
    {
        $params = $request->postMore([['order_sn', ''], ['platform', '']]);
        $this->result($this->orderService->pay($this->userId, (string)$params['order_sn'], (string)$params['platform']));
    }

    /** 4.3 订单列表 */
    public function orderList(Request $request)
    {
        $params = $request->getMore([['status', -1], ['page', 1], ['limit', 10]]);
        $this->result($this->orderService->list($this->userId, (int)$params['status'], (int)$params['page'], (int)$params['limit']));
    }

    /** 4.4 订单详情 */
    public function orderDetail(Request $request)
    {
        $params = $request->getMore([['order_sn', '']]);
        $this->result($this->orderService->detail($this->userId, (string)$params['order_sn']));
    }

    /** 4.5 取消 */
    public function orderCancel(Request $request)
    {
        $params = $request->postMore([['order_sn', '']]);
        $this->result($this->orderService->cancel($this->userId, (string)$params['order_sn']));
    }

    /** 4.6 删除 */
    public function orderDelete(Request $request)
    {
        $params = $request->postMore([['order_sn', '']]);
        $this->result($this->orderService->delete($this->userId, (string)$params['order_sn']));
    }

    // ============ 课程包兑换（登录） ============

    /** 5.1 核销权益码 */
    public function packageRedeem(Request $request)
    {
        $params = $request->postMore([['code', '']]);
        $this->result($this->packageService->redeem($this->userId, (string)$params['code']));
    }

    /** 5.2 我的课程包 */
    public function packageRecords(Request $request)
    {
        $params = $request->getMore([['status', -1], ['page', 1], ['limit', 10]]);
        $this->result($this->packageService->myVouchers($this->userId, (int)$params['status'], (int)$params['page'], (int)$params['limit']));
    }

    // ============ 开班课（登录） ============

    /** 6.1 开班课列表 */
    public function classList(Request $request)
    {
        $params = $request->getMore([['page', 1], ['limit', 10]]);
        $this->result($this->classService->list($this->userId, (int)$params['page'], (int)$params['limit']));
    }

    // ============ 评论（公开查看/登录操作） ============

    /** 7.1 评论列表 */
    public function commentList(Request $request)
    {
        $params = $request->getMore([['course_id', 0], ['page', 1], ['limit', 10]]);
        $this->result($this->courseService->commentList((int)$params['course_id'], (int)$params['page'], (int)$params['limit']));
    }

    /** 7.2 发表评论 */
    public function commentAdd(Request $request)
    {
        $params = $request->postMore([['course_id', 0], ['score', 5], ['content', ''], ['images', '']]);
        $images = is_array($params['images']) ? $params['images'] : [];
        $this->result($this->courseService->commentAdd(
            $this->userId, (int)$params['course_id'], (int)$params['score'],
            (string)$params['content'], $images
        ));
    }

    /** 7.3 删除评论 */
    public function commentDelete(Request $request)
    {
        $params = $request->postMore([['comment_id', 0]]);
        $this->result($this->courseService->commentDelete($this->userId, (int)$params['comment_id']));
    }

    // ============ 收藏（登录） ============

    /** 8.1 收藏 */
    public function favoriteAdd(Request $request)
    {
        $params = $request->postMore([['course_id', 0]]);
        $this->result($this->courseService->favoriteAdd($this->userId, (int)$params['course_id']));
    }

    /** 8.2 取消收藏 */
    public function favoriteCancel(Request $request)
    {
        $params = $request->postMore([['course_id', 0]]);
        $this->result($this->courseService->favoriteCancel($this->userId, (int)$params['course_id']));
    }

    /** 8.3 收藏列表 */
    public function favoriteList(Request $request)
    {
        $params = $request->getMore([['page', 1], ['limit', 10]]);
        $this->result($this->courseService->favoriteList($this->userId, (int)$params['page'], (int)$params['limit']));
    }

    /** 8.4 收藏校验 */
    public function favoriteCheck(Request $request)
    {
        $params = $request->getMore([['course_id', 0]]);
        $this->result($this->courseService->favoriteCheck($this->userId, (int)$params['course_id']));
    }

    /** 8.5 清空收藏 */
    public function favoriteClear(Request $request)
    {
        $this->result($this->courseService->favoriteClear($this->userId));
    }

    // ============ 进度同步（兼容旧链路） ============

    /** 兼容旧的播放进度同步入口 */
    public function syncProgress(Request $request)
    {
        $params = $request->postMore([['course_id', 0], ['position', 0], ['status', 0], ['finish', 0]]);
        $this->result($this->courseService->syncProgress(
            $this->userId, (int)$params['course_id'], (int)$params['position'],
            (int)$params['status'], (int)$params['finish']
        ));
    }
}
