/**
 * 课程模块后台枚举映射（唯一集中定义源）
 * 与后端模型常量对齐，需同步维护：
 *   - Course::TYPE_MAP / STATUS_MAP           app/common/model/course/Course.php
 *   - CourseCategory::SHOW_ON/SHOW_OFF        app/common/model/course/CourseCategory.php
 *   - CourseVideo::TRANSCODE_* / AUDIT_*      app/common/model/course/CourseVideo.php
 *   - CourseComment::STATUS_MAP               app/common/model/course/CourseComment.php
 *   - CourseOrder::STATUS_MAP                 app/common/model/course/CourseOrder.php
 *   - CoursePackage::STATUS_ON/STATUS_OFF     app/common/model/course/CoursePackage.php
 *   - SensitiveWord::STATUS_*                 app/common/model/course/SensitiveWord.php
 *
 * 引入方式：页面内以 <script src="/static/admin/js/course/dict.js"> 直接引入（非 AMD 模块），
 * 由各模块读取 window.COURSE_DICT。
 * 说明：不要写成 define(['./dict'])，require.js 对解析为绝对路径的相对模块名不会补 .js，
 * 会直接 404（本项目其余页面 JS 也统一采用「单文件 + 零相对依赖」的约定）。
 */
window.COURSE_DICT = {
    // 课程类型
    courseType: {
        FREE: '免费',
        PAID: '付费',
        OPEN_CLASS: '开班课',
        MEMBER_ONLY: '会员专享'
    },
    // 课程状态（上架/下架）
    courseStatus: {
        0: '下架',
        1: '上架'
    },
    // 分类是否前台展示（is_show）
    showStatus: {
        0: '不展示',
        1: '展示'
    },
    // 分类状态
    categoryStatus: {
        0: '禁用',
        1: '启用'
    },
    // 视频转码状态
    transcodeStatus: {
        0: '未转码',
        1: '转码中',
        2: '已完成',
        3: '转码失败'
    },
    // 视频审核状态（三态，videoAdd/videoSave 默认回写 audit_status=1）
    auditStatus: {
        0: '待审核',
        1: '审核通过',
        2: '审核未通过'
    },
    // 视频封面截帧状态（VOD 首帧自动截图）
    coverSnapshotStatus: {
        0: '未生成',
        1: '生成中',
        2: '已生成',
        3: '失败'
    },
    // 评论审核状态
    commentStatus: {
        0: '审核中',
        1: '审核通过',
        2: '审核未通过'
    },
    // 评论评分（1~5 星）
    commentScore: {
        1: '1 星',
        2: '2 星',
        3: '3 星',
        4: '4 星',
        5: '5 星'
    },
    // 订单状态
    orderStatus: {
        0: '待支付',
        1: '已支付',
        2: '已取消',
        3: '已关闭'
    },
    // 课程包上下架状态
    packageStatus: {
        0: '下架',
        1: '上架'
    },
    // 敏感词启停状态
    wordStatus: {
        0: '停用',
        1: '启用'
    }
};

// 注册到模块注册表：供动态加载器等待「字典就绪」后再执行页面逻辑
(window.COURSE_MODULE = window.COURSE_MODULE || {}).dict = window.COURSE_DICT;

/**
 * 在后台框架中打开一个新页签（跨 iframe 安全调用）
 *
 * 背景：内容页运行在 .layadmin-iframe 中，而 config-admin.js 会在「每个页面」里 use(['index'])，
 * 于是 iframe 内也有一份 layui.index；但 index.js 操作的是 iframe 自身 DOM 中的
 * #LAY_app_tabsheader / #LAY_app_body —— 内容页里根本不存在这些节点，
 * 因此直接调用 layui.index.openTabsPage() 会「静默无反应」（不报错、也不跳转）。
 * 正确做法：调用父框架（承载页签容器的窗口）的 index 模块。
 *
 * @param {string} url 目标地址（可相对后台根路径）
 * @param {string} title 页签标题
 * @return {boolean} 是否走了页签方式打开
 */
window.COURSE_OPEN_TAB = function (url, title) {
    var win = (window.parent && window.parent !== window && window.parent.layui) ? window.parent : window;
    var index = (win.layui && win.layui.index) ? win.layui.index : null;
    if (index && typeof index.openTabsPage === 'function') {
        index.openTabsPage(url, title || '新标签页');
        return true;
    }
    // 兜底：不在框架内（如直接打开内容页）时，退化为当前窗口跳转
    window.location.href = url;
    return false;
};
