import env from '@/config/env';
//#ifdef H5
env.baseUrl = window.location.protocol + "//" + window.location.host;
//#endif
const urls = {
	base: env.baseUrl + `/api`,
	aliyunSts: "/aliyun/sts",//阿里云sts
	sendSms: '/code/sendSms', //发送手机验证码
	getCode: '/captcha/get', //获取图片验证码
	actionCode: '/captcha/check', //验证图片验证码
	mobileReg: '/register', //手机注册
	emailReg: '/user/reg/email', //邮箱注册
	userLogin: '/login', //手机登录
	userOpenLogin: '/user/open/login', //三方登录
	articleText: '/article/text', //获取文本协议F
	bannerList: "/picture", //获取banner
	sendEmail: "/code/sendEmail", //发送邮箱验证码
	dnsLink: "/dns", //获取下载连接 H5分享连接
	aiEntry: "/yyuan/entry", //圆圆AI登录：GET，返回 data.embed_url（AI 助手 H5 地址）
	orderStatusCount: "/mall/order/number", //统计订单状态数量

	//密码修改
	userPwdEdit: '/user/password/login/edit', //修改登录密码
	userPwdForget: '/password/forget', //忘记登录密码
	userSafepwdSet: '/user/password/safe/send', //设置/修改/忘记安全密码

	//商城接口
	mallGoodsList:"/mall/goods/list",//商品列表
	mallGoodsInfo:"/mall/goods/info",//商品详情
	goodscommentlist: "/mall/goods/comment/list",//商品评论列表
	homecategory: '/home/category',//首页商品分类
	mallCategory: '/mall/category',//商品分类
	mallOrderConfirm:"/mall/order/confirm",//提交订单页面
	mallCart:"/mall/cart",//购物车列表
	mallCartAdd:"/mall/cart/add",//添加到购物车
	mallCartDelete: "/mall/cart/delete",//删除购物车
	mallOrderAdd: "/mall/order/add",//订单创建
	orderCancel: "/mall/order/cancel",//取消订单
	orderDel: "/mall/order/delete",//删除订单
	orderConfirm: "/mall/order/take",//确认收货
	orderInfo: "/mall/order/info",//订单详情
	orderEditAddress: "/mall/order/edit_address",//修改收货地址
	mallOrderList: '/mall/order/list',//订单列表
	pay:"/pay/voucher",//汇款支付
	payBankInfo:"/pay/bank_info",//对公账户
	payPayment:"/pay/payment",//支付方式
	paysubmit: "/pay/submit#JSON",//支付提交
	payStatus: "/pay/status", //支付状态查询
	mallExpressList: "/mall/express/list",//物流信息
	expressSync: "/express/sync", // 同步物流
	goodsCommentAdd: "/mall/goods/comment/add",//添加商品评论
	goodsCommentPage: "/mall/goods/comment/page", //评论页面信息
	goodsHistoryList: "/mall/goods/history",//我的足迹列表
    goodsCollect: "/mall/goods/collect",//商品收藏
    goodsCollectList: "/mall/goods/collect/list",//商品收藏列表



	//个人信息
	getUserInfo: "/user/info", //个人信息
	userEdit: '/user/edit', //修改个人信息
	userbindInvitationCode: "/user/bind",//绑定邀请码
	userOut: "/logout",//退出登录

	userTotal: "/user/total",//我的业绩
	userDirect: "/user/direct",//我的推荐
	userLatest: "/user/latest",//最新注册用户（会员动态）

	//收货地址
	regionList: "/region/list", //地区列表
	userAddressList: "/user/address/list", //地址列表
	userAddressInfo: "/user/address/info", //地址详情
	userAddressAdd: "/user/address/add", //添加地址
	userAddressEdit: "/user/address/edit", //编辑地址
	userAddressDelete: "/user/address/delete", //删除地址


	//公告
	articleType:"/article/type",//资讯类型列表
	articleList:"/article/list", //公告列表
	articleDetails:"/article/details",//公告详情
    articleUnread:"/article/unread",//公告未读数量
    setReaded:"/article/set/readed",//公告全部已读

	//充值
	rchList: "/recharge/list",//充值记录
	rchpage: "/recharge/page",//充值页面
	rchsend: "/recharge/add",//充值提交

	// rchvoucher: "/rch/voucher",//非链上充值打款凭证
	// rchVerify: "/rch/verify",//充值二维码支付验证

	//提现
	// withdConfig: '/withd/config',//提现配置
	// withdAdd: "/withd/add",//提现申请
	// withdList: "/withd/list",//提现记录
	// userBankList: "/user/bank/list",//提现方式 列表
	// userBankAdd: '/user/bank/add',//添加提现方式
	// userBankEdit: "/user/bank/edit",//修改提现方式
	// userBankDel: "/user/bank/del",//删除提现方式
	// userBankInfo: "/user/bank/info",//用户提现方式详情

	//提现模块
	userBankList:"/user/bank/list",//提现方式列表
	userBankInfo:"/user/bank/info",//提现信息详情
	userBankAdd:"/user/bank/add",//添加提现信息
	userBankEdit:'/user/bank/edit',//编辑提现信息
	userBankDelete:'/user/bank/delete',//删除提现信息
	userBankType:'/user/bank/type',//获取提现类型
	withAdd:"/with/add",//申请提现
	withList:"/with/list",//提现记录
	//收款信息（接口命名保持中性，页面/常量均不得出现通道名称）
	wdAccountStatus:"/withdraw/account/status",//收款信息状态
	wdAccountBind:"/withdraw/account/bind",//提交收款信息（实名+银行卡）
	wdAccountAudit:"/withdraw/account/audit",//收款信息核对状态（轮询）
	wdAccountRetry:"/withdraw/account/retry",//收款信息未通过后重新提交
	wdChangeCard:"/withdraw/account/change-card",//更换收款银行卡

	//转账
	transferPage: "/trans/info", //转账页面
	transferSend: "/transfer/save", //转账操作
	transferList: "/transfer/list", //转账记录

	//账户
	finAccount: "/user/account", //账户中心
	finTypeList: "/finance/type",//流水类型列表
	finList: "/finance/list",//账户流水
    financeEarningsList: "/finance/earnings/list",//奖金列表
	accountConfig: "/account/config",//充转提兑等配置参数


    //门店
    storeList:"/store/list",//门店列表
    storeAdd:"/store/add",//门店申请
    storeInfo:"/store/info",//门店信息
    storeMembers:"/store/members",//门店会员
    storeMemberOrder:"/store/mOrders",//门店会员订单
    storeMemberOrderInfo:"/store/order/info",//门店会员订单详情
    storeCheckList:"/store/sign/list",//门店会员签到记录
    storeOrderUse:"/store/order/use",//门店订单使用



    //代理模块
    agentAdd:"/agent/add",//添加代理
    agentInfo:"/agent/info",//代理申请信息

    //签到
    checkInPage:"/sign/page",//签到页面
    checkInList:"/sign/list",//签到记录
    checkCode:"/sign/qrcode",//获取签到二维码
    check:"/sign/check",//签到验证

    //售后相关接口
    returnApplyPage: "/mall/return/apply_page", //获取退货申请页面数据
    returnApply: "/mall/return/apply", //提交退货申请
    returnList: "/mall/return/list", //获取退货申请列表
    returnInfo: "/mall/return/info", //获取退货申请详情
    expressSubmit: "/mall/return/fill_express", //提交物流信息

    //分销员入驻接口
    distributorStatus: "/distributor/status", //获取入驻状态
    distributorSign: "/distributor/sign", //【已停用】签署分销承诺书，过渡期仅返回升级提示
    //分销协议 e签宝电子签署（2026-10-09 新增，详见 doc/distributor-api.md §4.2）
    distributorSignCreate: "/distributor/sign/create#JSON", //创建/获取签署链接（首次与重签共用，JSON body）
    distributorSignStatus: "/distributor/sign/status", //查询签署状态（轮询 / 回前台对账，refresh=1 主动核对）
    distributorSignFile: "/distributor/sign/file", //获取已签协议 PDF 的短期签名 URL（有效期 300s）
    distributorExamConfig: "/distributor/exam/config", //获取考试配置
    distributorExamQuestions: "/distributor/exam/questions", //获取考试题目
    distributorExamSubmit: "/distributor/exam/submit#JSON", //提交考试答案
    distributorExamResult: "/distributor/exam/result", //获取考试结果

    //分销员培训（开班课）接口
    //说明：原 courseList/courseDetail/courseSyncProgress 已迁移重命名，避免与商城课程同路径不同契约互相误用
    openClassList: "/course/class/list", //开班课列表（仅分销员，含 training_finished）
    openClassDetail: "/course/detail", //开班课详情（与商城课程同路径，按新契约解析）
    openClassPlayInfo: "/course/play/info", //开班课播放取址
    openClassProgressReport: "/course/progress/report#JSON", //开班课学习进度上报（替代 syncProgress）

    //课程模块（商城课程）接口
    courseList: "/course/list", //课程列表（含搜索/分类/排序）
    courseDetail: "/course/detail", //课程详情（含章节/权限/评论汇总）
    courseCategoryList: "/course/category/list", //课程分类列表
    courseBanner: "/course/banner", //课程首页轮播
    courseRanking: "/course/ranking", //课程排行榜（学习榜）
    coursePlayInfo: "/course/play/info", //获取播放信息（含试看/断点）
    courseProgressReport: "/course/progress/report#JSON", //播放进度上报（JSON 请求体）
    courseLearnOverview: "/course/learn/overview", //我的课程（按状态分桶）
    courseLearnPeers: "/course/learn/peers", //他们也在学（全站动态）
    courseFavoriteAdd: "/course/favorite/add", //添加收藏
    courseFavoriteCancel: "/course/favorite/cancel", //取消收藏
    courseFavoriteList: "/course/favorite/list", //我的收藏列表
    courseFavoriteClear: "/course/favorite/clear", //清空收藏
    courseBrowseList: "/course/browse/list", //浏览记录
    courseCommentList: "/course/comment/list", //课程评论列表
    courseCommentAdd: "/course/comment/add#JSON", //发表评论（images 为数组，需 JSON 请求体）
    courseCommentDelete: "/course/comment/delete", //删除评论
    courseOrderCreate: "/course/order/create", //创建课程订单
    courseOrderList: "/course/order/list", //课程订单列表（含兑换记录）
    courseOrderDetail: "/course/order/detail", //课程订单详情
    courseOrderCancel: "/course/order/cancel", //取消课程订单
    courseOrderDelete: "/course/order/delete", //删除课程订单
    courseVoucherList: "/course/voucher/list", //权益券列表
    courseVoucherCount: "/course/voucher/count", //权益券数量
    coursePackageRedeem: "/course/package/redeem", //权益激活（兑换课程包）

};
export default urls;

// 具名导出（消费方普遍使用 `import { xxx } from "@/api"`）
export const {
  base,
  aliyunSts,
  sendSms,
  getCode,
  actionCode,
  mobileReg,
  emailReg,
  userLogin,
  userOpenLogin,
  articleText,
  bannerList,
  sendEmail,
  dnsLink,
  aiEntry,
  orderStatusCount,
  userPwdEdit,
  userPwdForget,
  userSafepwdSet,
  mallGoodsList,
  mallGoodsInfo,
  goodscommentlist,
  homecategory,
  mallCategory,
  mallOrderConfirm,
  mallCart,
  mallCartAdd,
  mallCartDelete,
  mallOrderAdd,
  orderCancel,
  orderDel,
  orderConfirm,
  orderInfo,
  orderEditAddress,
  mallOrderList,
  pay,
  payBankInfo,
  payPayment,
  paysubmit,
  payStatus,
  mallExpressList,
  expressSync,
  goodsCommentAdd,
  goodsCommentPage,
  goodsHistoryList,
  goodsCollect,
  goodsCollectList,
  getUserInfo,
  userEdit,
  userbindInvitationCode,
  userOut,
  userTotal,
  userDirect,
  userLatest,
  regionList,
  userAddressList,
  userAddressInfo,
  userAddressAdd,
  userAddressEdit,
  userAddressDelete,
  articleType,
  articleList,
  articleDetails,
  articleUnread,
  setReaded,
  rchList,
  rchpage,
  rchsend,
  userBankList,
  userBankInfo,
  userBankAdd,
  userBankEdit,
  userBankDelete,
  userBankType,
  withAdd,
  withList,
  wdAccountStatus,
  wdAccountBind,
  wdAccountAudit,
  wdAccountRetry,
  wdChangeCard,
  transferPage,
  transferSend,
  transferList,
  finAccount,
  finTypeList,
  finList,
  financeEarningsList,
  accountConfig,
  storeList,
  storeAdd,
  storeInfo,
  storeMembers,
  storeMemberOrder,
  storeMemberOrderInfo,
  storeCheckList,
  storeOrderUse,
  agentAdd,
  agentInfo,
  checkInPage,
  checkInList,
  checkCode,
  check,
  returnApplyPage,
  returnApply,
  returnList,
  returnInfo,
  expressSubmit,
  distributorStatus,
  distributorSign,
  distributorSignCreate,
  distributorSignStatus,
  distributorSignFile,
  distributorExamConfig,
  distributorExamQuestions,
  distributorExamSubmit,
  distributorExamResult,
  openClassList,
  openClassDetail,
  openClassPlayInfo,
  openClassProgressReport,
  courseList,
  courseDetail,
  courseCategoryList,
  courseBanner,
  courseRanking,
  coursePlayInfo,
  courseProgressReport,
  courseLearnOverview,
  courseLearnPeers,
  courseFavoriteAdd,
  courseFavoriteCancel,
  courseFavoriteList,
  courseFavoriteClear,
  courseBrowseList,
  courseCommentList,
  courseCommentAdd,
  courseCommentDelete,
  courseOrderCreate,
  courseOrderList,
  courseOrderDetail,
  courseOrderCancel,
  courseOrderDelete,
  courseVoucherList,
  courseVoucherCount,
  coursePackageRedeem
} = urls;