<?php

namespace app\common\constants\course;

/**
 * 课程模块错误码常量（401xx~405xx 收敛定义，统一替代散落在各 Service 的裸数字）。
 *
 * 分组：
 *   401xx 权限/鉴权（播放、分销员、课程可见性）
 *   402xx 交易（订单：重复购买、状态流转、删除）
 *   403xx 兑换（课程包权益码）
 *   404xx 积分
 *   405xx 评论（学习校验、长度/图片/评分、敏感词、归属）
 *
 * 注意（与 docs/商城APP课程模块技术设计.md 的偏差说明）：
 *   设计文档 §错误码实现方案 原将 40101 记作 NOT_PURCHASED（未购买该付费课）。
 *   但本模块播放接口 /api/course/play/info 受 ApiTokenCheck 中间件保护，未登录会被中间件
 *   以 10000 拦截；且前端把 40101 统一映射为「请先登录」。为避免「已登录但无购买/无试看」
 *   被误报为「未登录」，项目约定：
 *     - 40101 = NOT_LOGGED_IN（请先登录，auth 守卫专用）
 *     - 40105 = NOT_PURCHASED（您尚未购买该课程，无法播放；即设计文档原 40101 语义）
 *   其余常量名/取值与设计文档保持一致。
 */
final class CourseErrorCode
{
    // ---------------- 401xx 权限/鉴权 ----------------
    public const NOT_LOGGED_IN      = 40101; // 请先登录（auth 守卫专用）
    public const NOT_DISTRIBUTOR    = 40102; // 非分销员 / 请先成为分销员
    public const COURSE_NOT_FOUND   = 40103; // 课程/视频不存在或已下架/暂不可播放
    public const DISTRIBUTOR_REVOKED = 40104; // 分销权益被回收 / 您当前不是分销员 / 开班课不可购买
    public const NOT_PURCHASED      = 40105; // 您尚未购买该课程，无法播放（无试看）—— 设计文档原 40101 语义

    // ---------------- 402xx 交易（订单） ----------------
    public const DUPLICATE_PURCHASE = 40201; // 重复购买 / 已购买 / 课程已下架
    public const ORDER_NOT_FOUND     = 40202; // 订单不存在
    public const ORDER_PAID         = 40203; // 订单已支付
    public const ORDER_CLOSED       = 40204; // 订单已关闭
    public const ORDER_NOT_DELETABLE = 40205; // 订单不可删除（仅已取消/已关闭可删除）
    public const ORDER_FORBID_PAY   = 40206; // 无权操作/查看该订单
    public const ORDER_STATE_INVALID = 40207; // 订单状态不可支付/不可取消
    public const ORDER_EXPIRED      = 40208; // 订单已过期（超时未支付），请重新下单
    public const ORDER_CREATE_FAIL  = 40209; // 下单失败
    public const ORDER_AUDITING     = 40210; // 支付凭据审核中，请等待审核结果

    // ---------------- 403xx 兑换（课程包权益码） ----------------
    public const CODE_INVALID       = 40301; // 兑换码无效 / 不是课程包权益码
    public const CODE_USED          = 40302; // 兑换码已使用
    public const CODE_VOIDED        = 40303; // 兑换码已作废
    public const PACKAGE_OFFLINE    = 40304; // 课程包已下线
    public const REDEEM_CONCURRENT  = 40305; // 重复兑换（并发只成功一次）

    // ---------------- 404xx 积分 ----------------
    public const POINTS_PARAM_ERROR = 40401; // 积分参数错误

    // ---------------- 405xx 评论 ----------------
    public const COMMENT_NOT_LEARNED   = 40501; // 未学习该课程，暂不可评论
    public const COMMENT_TOO_LONG      = 40502; // 评论内容超出 500 字限制
    public const COMMENT_IMAGES_OVERFLOW = 40503; // 评论图片超过 3 张限制
    public const COMMENT_SCORE_INVALID = 40504; // 评分值非法（须为 1~5 星整数）
    public const COMMENT_SENSITIVE     = 40505; // 评论包含敏感词/违规内容
    public const COMMENT_NOT_FOUND     = 40506; // 评论不存在或已删除
    public const COMMENT_NOT_OWNER     = 40507; // 仅可删除本人发表的评论
}
