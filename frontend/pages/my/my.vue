<template>
	<view class="mypage">
		<!-- 顶部背景区（覆盖图标栏 + 用户信息 + 账户卡 + 订单 + 分销中心） -->
		<view class="topBox" :class="{ 'no-dist': !showDistCenter }" :style="{ 'padding-top': statusBarHeight + 'px' }">
			<!-- 顶部头部（用户信息 + 右侧图标，同一行平行排列） -->
			<view class="top-header">
				<!-- 用户信息 -->
				<view class="user-info">
					<view class="avatar-wrap" @click="modifyAvatar">
						<image class="avatar" mode="aspectFill"
							:src="mydata.head_img && mydata.head_img.url ? mydata.head_img.url : '/static/my/head.png'">
						</image>
					</view>
					<view class="user-detail">
						<view class="nickname-row">
							<text class="nickname" @click="changeNickName">{{ mydata.nick_name || mydata.username
							}}</text>
							<view class="level-tag" v-if="showLevelTag">
								{{ levelTagText }}</view>
							<!-- <view class="level-tag" v-if="mydata.is_store>0">门店</view>
							<view class="level-tag" v-if="mydata.is_agent>0">{{mydata.agent_name}}</view> -->
						</view>
						<view class="uid-row" @click="copy(mydata.username)">
							<text class="uid-text">UID：{{ mydata.username || '' }}</text>
							<image src="/static/image/copy1.png" class="copy-icon" />
						</view>
					</view>
				</view>
				<!-- 顶部图标栏 -->
				<view class="top-icons">
					<view class="icon-item" v-for="(itm, idx) in imgList" :key="idx" @click="go(itm.url)">
						<image class="icon-img" :src="itm.img" mode="aspectFit"></image>
						<view class="icon-badge" v-if="itm.num && itm.num > 0">{{ itm.num }}</view>
					</view>
				</view>
			</view>

			<!-- 内容卡片区域（悬浮在背景图上） -->
			<view class="bbody">
				<!-- 账户卡（余额 + 积分 + 权益券，屏蔽优惠券）+ 右上角帮助中心标签 -->
				<view v-if="accountArr.length > 0" class="account-wrap">
					<view class="account-card">
						<view class="account-decor decor1"></view>
						<view class="account-decor decor2"></view>
						<view class="account-decor decor3"></view>
						<view class="account-row" :class="{ 'is-four': showAccountArr.length >= 4 }">
							<view v-for="(item, index) in showAccountArr" :key="item.coin_id || index"
								@click="onAccountClick(item)" class="account-item">
								<view class="account-num">{{ item.is_rights ? (rightsCount || 0) :
									($formatNumberMath(item.amount) || 0) }}</view>
								<view class="account-name">{{ item.name_cn || "" }}</view>
							</view>
						</view>
					</view>
					<!-- 帮助中心：深色标签搭在资产卡右上角上沿（位置/样式对齐设计图） -->
					<view class="asset-help" @click.stop="go('/pages/my/help')">
						<image class="ah-bg" src="/static/my/help/help_tab.svg" mode="scaleToFill"></image>
						<!-- <text class="ah-text">帮助中心</text> -->
					</view>
				</view>

				<!-- 我的订单 -->
				<view class="m_body">
					<view class="top">
						<view class="tit">我的订单</view>
						<view class="txt u-flex u-col-center" @click="go('/pages/order/order?type=0')">
							<text class="u-p-r-10">全部</text>
							<text class="arrow-a"></text>
						</view>
					</view>

					<view class="bottom">
						<view class="part" v-for="(itm, index) in orderList" :key="index" @click="go(itm.url)">
							<view class="img" :style="`background-image: url(${itm.img})`">
								<view class="num" v-if="itm.num > 0">{{ itm.num }}</view>
							</view>
							<view class="tit">{{ itm.tit }}</view>
						</view>
					</view>
				</view>
			</view>
		</view>


		<!-- 分销中心（搭在背景图上，顶部1/3重叠） -->
		<view class="dist-section" v-if="showDistCenter" @click="goTeam">
			<view class="dist-card">
				<view class="dist-header">
					<view class="dist-title">分销中心</view>
					<text class="arrow-a"></text>
				</view>

				<!-- 已解锁：显示佣金 / 团队（正式分销员 或 0元已签署） -->
				<template v-if="distUnlocked">
					<view class="dist-info">
						<view class="info-item">
							<view class="info-num">{{ $formatNumberMath(teamData.income) || 0 }}</view>
							<view class="info-label">佣金</view>
						</view>
						<view class="info-line"></view>
						<view class="info-item">
							<view class="info-num">{{ $formatNumberMath(teamData.wait_income) || 0 }}</view>
							<view class="info-label">待入账</view>
						</view>
					</view>
				</template>

				<!-- 0元分销员未签署：仅展示一个签署按钮（不可进入分销中心） -->
				<template v-else-if="isZeroDistributor">
					<view class="dist-subtitle">成为平台分销员，需解锁以下步骤！</view>
					<view class="sign-wrap">
						<view class="sign-btn" @click.stop="openPromisePopup">
							<image class="sign-btn-icon" src="/static/my/edit.png" mode="aspectFit"></image>
							<text class="sign-btn-text">签署承诺书</text>
						</view>
					</view>
				</template>

				<!-- 未解锁：显示任务流程 -->
				<template v-else>
					<view class="dist-subtitle">成为平台分销员，需解锁以下步骤！</view>
					<view class="task-flow">
						<view class="task-line"></view>
						<view class="task-node" v-for="(task, ti) in taskList" :key="ti"
							:class="{ active: distributorStep > ti, current: distributorStep === ti }">
							<view class="task-dot"></view>
							<view class="task-name">{{ task.name }}</view>
							<view class="task-btn" v-if="distributorStep === ti" @click="onTaskClick">
								<image class="task-btn-icon" src="/static/my/edit.png" mode="aspectFit"></image>
								<text class="task-btn-text">{{ task.btn }}</text>
							</view>
						</view>
					</view>
				</template>
			</view>
		</view>

		<!-- 课程中心（新增，固定显示不依赖 level；标题行整体点击进「课程订单」，无「>」箭头 — 已拍板 B9） -->
		<view class="course-center-section">
			<view class="course-center-card">
				<view class="cc-header" @click="go('/pages/course/order')">
					<view class="cc-title">课程中心</view>
				</view>
				<view class="cc-grid">
					<view class="cc-item" v-for="(itm, idx) in courseCenterList" :key="idx"
						@click="onCourseCenterClick(itm)">
						<view class="cc-icon">
							<image class="cc-img" :src="itm.img" mode="aspectFit"></image>
						</view>
						<text class="cc-text">{{ itm.tit }}</text>
					</view>
				</view>
			</view>
		</view>

		<!-- 我的工具（四宫格，与课程中心对齐） -->
		<view class="tool-section">
			<view class="tool-card">
				<view class="tool-title">常用工具</view>
				<view class="tool-grid">
					<template v-for="(itm, idx) in toolList" :key="idx">
     	<view class="tool-item" @click="go(itm.url)" v-if="itm.show">
						<view class="tool-icon-wrap">
							<image class="tool-icon" :src="itm.img" mode="aspectFit"></image>
						</view>
						<text class="tool-text">{{ itm.tit }}</text>
					</view>
     </template>
				</view>
			</view>
		</view>
		<!--客服弹窗-->
		<uni-popup ref="kfPopup" :type="'center'" :mask="true" :mask-click="true">
			<view class="tipPup" style="border-radius: 10rpx;">
				<view class="tipPup-top-nl">联系客服</view>
				<view class="tipPup-center u-text-center">
					<view @click="callPhone('18033580999')">邮箱：282822116@qq.com</view>
					<view>服务时间：9:00-18:00</view>
				</view>
				<view class="tipPup-btn">
					<view class="tipPup-btn tipPup-cancel" @tap="closeKfPopup">关闭</view>
				</view>
			</view>
		</uni-popup>
		<!--权益兑换弹窗（课程中心）-->
		<uni-popup ref="rightsPopup" :type="'center'" :mask="true" :mask-click="true">
			<view class="redeem-pop">
				<!-- 标题 -->
				<view class="redeem-title">权益兑换</view>
				<!-- 头部：兑换规则说明 -->
				<view class="redeem-rule">
					<view class="redeem-rule-info">
						<view class="redeem-rule-title">权益券兑换规则</view>
						<view class="redeem-rule-desc">兑换规则说明，连续兑换失败，请稍后重试！</view>
					</view>
					<image class="redeem-rule-icon" src="/static/rights/coupon-active.svg" mode="aspectFit" />
				</view>
				<!-- 中部：券码输入 -->
				<view class="redeem-body">
					<view class="redeem-label">输入权益券码兑换</view>
					<input class="redeem-input" v-model="rightsCode" :maxlength="32" :placeholder="'输入权益券码'"
						placeholder-class="redeem-input-ph" confirm-type="done" @confirm="submitRightsRedeem" />
				</view>
				<!-- 底部：取消 / 立即兑换 -->
				<view class="redeem-actions">
					<view class="redeem-btn redeem-btn-cancel" @click="closeRightsPopup">取消</view>
					<view class="redeem-btn redeem-btn-confirm" :class="{ disabled: rightsSubmitting }"
						@click="submitRightsRedeem">立即兑换</view>
				</view>
			</view>
		</uni-popup>

		<!--修改昵称弹窗-->
		<uni-popup ref="nickNamePopup" :type="'center'" :mask="true" :mask-click="true">
			<view class="tipPup" style="border-radius: 10rpx;">
				<view class="tipPup-top-nl">修改昵称</view>
				<view class="tipPup-center">
					<view class="tipPup-input ag-ct u-text-center u-m-l-40 u-m-r-40 u-p-b-20 u-p-t-10">
						<input :placeholder="'请输入昵称'" class="flex-1" v-model="nickName" maxlength="8" />
					</view>
				</view>
				<view class="tipPup-btn">
					<view class="tipPup-btn tipPup-cancel" @click="cancelNickName">取消</view>
					<view class="tipPup-btn tipPup-confirm" @click="confirmNickName">确定</view>
				</view>
			</view>
		</uni-popup>
		<view style="height: 156rpx;" />
		<tabbar currentPage="/pages/my/my" />
		<update-panel />

		<!--合规承诺书 / 分销协议签署弹窗（e签宝两步签署，详见 doc/分销协议e签宝接入前端方案.md §5）-->
		<esign-sign-popup ref="signPopup" :prefill-name="signerName" :account="signerAccount" @signed="onSignDone" />

		<!--任务提醒弹窗（0元已签署 + 已购礼包：待培训 / 待考试）-->
		<uni-popup ref="taskRemindPopup" :type="'center'" :mask="true" :mask-click="true">
			<view class="remind-pop">
				<view class="remind-title">温馨提示</view>
				<view class="remind-desc" v-if="remindType === 'training'">
					您已购买甄选礼包，需「开班课」学习及「合规考试」后，即可解锁更多分销员权益
				</view>
				<view class="remind-desc" v-else>
					您已购买甄选礼包，需「合规考试」后，才能解锁更多分销员权益
				</view>
				<view class="remind-btn remind-btn-main" @click="goTaskRemind">
					{{ remindType === 'training' ? '去学习' : '去考试' }}
				</view>
				<view class="remind-btn remind-btn-sub" @click="closeTaskRemind">稍后再说</view>
			</view>
		</uni-popup>
	</view>

</template>

<script>import { getRequest, postRequest } from '@/utils/net'
import { checkPrivacy, showToast } from '@/utils/utils'
import { uploadFile } from '@/utils/uploadFile'


import {
	articleUnread,
	finAccount,
	getUserInfo,
	orderStatusCount,
	accountConfig,
	userTotal,
	distributorStatus,
	userEdit,
	courseVoucherCount,
	coursePackageRedeem
} from "../../api";
// e签宝两步签署弹窗（步骤①协议阅读 + 步骤②签署信息）
import EsignSignPopup from '@/components/esign/sign-popup.vue'
import { resolveSignerAccount, resolveSignerName } from '@/utils/esign'
import {
	goCustomer
} from "../../utils/customer";

export default {
	name: "home",
	components: {
		'esign-sign-popup': EsignSignPopup
	},
	data() {
		return {
			screenWidth: 380, //屏幕宽度
			statusBarHeight: uni.getSystemInfoSync().statusBarHeight,
			mydata: {
				head_img: {
					url: null
				},
				user_agent_active: '',
				agent_level: '',
				agent_name: '',
				nft_level: 0,
				nft_level_v: 0,
			},
			teamData: {},
			nickName: '', // 昵称（修改弹窗）
			accountArr: [],
			rightsCount: 0, // 权益券有效数量（资产卡最后一格）
			rightsCode: '', // 权益兑换弹窗输入
			rightsSubmitting: false, // 权益兑换提交中（防重复点击）
			// 课程中心四宫格（课程订单 / 我的课程 / 课程收藏 / 权益兑换）
			courseCenterList: [{
				tit: '课程订单',
				img: '/static/my/course/jg_all.svg',
				bg: '#E4F0FA',
				type: 'order'
			}, {
				tit: '我的课程',
				img: '/static/my/course/jg_my.svg',
				bg: '#FFEFEA',
				type: 'my'
			}, {
				tit: '课程收藏',
				img: '/static/my/course/jg_collect.svg',
				bg: '#FFEED4',
				type: 'collect'
			}, {
				tit: '权益兑换',
				img: '/static/my/course/jg_history.svg',
				bg: '#EFE8FF',
				type: 'redeem'
			}],
			// 分销任务进度：0=未开始(待签署), 1=已签署待学习, 2=已学习待考试, 3=已完成
			distributorStep: 0,
			// 分销员入驻状态信息（来自 /api/distributor/status）
			distributorInfo: null,
			// 任务提醒弹窗：同一次 App 会话内只弹一次
			remindedThisSession: false,
			remindType: '', // training=去学习 / exam=去考试
			taskList: [
				{ name: '合规承诺书', btn: '阅读并签署' },
				{ name: '圆康开班课', btn: '去学习' },
				{ name: '参与考试', btn: '去考试' },
			],
			orderList: [{
				tit: "待付款",
				img: "/static/my/order/dfk.png",
				url: "/pages/order/order?type=1",
				num: 0,
			},
			{
				tit: "待发货",
				img: "/static/my/order/dfh.png",
				url: "/pages/order/order?type=2",
				num: 0,
			},
			{
				tit: "待收货",
				img: "/static/my/order/dsh.png",
				url: "/pages/order/order?type=3",
				num: 0,
			},
			{
				tit: "待评价",
				img: "/static/my/order/dpj.png",
				url: "/pages/order/order?type=4",
				num: 0,
			},
			{
				tit: "售后",
				img: "/static/my/order/sh.png",
				url: "/pages/postsale/list",
				num: 0,
			},
			],
			imgList: [
				{
					img: "/static/my/icon-service.svg",
					url: "/pages/kf/kf53"
				}, {
					img: "/static/my/icon-message.svg",
					url: "/pages/message/index",
					num: 0
				}, {
					img: "/static/my/icon-setting.svg",
					url: "/pages/my/setting"
				},
			],
			toolList: [
				{
					img: "/static/my/tab/zz.svg",
					tit: "转账",
					url: "/pages/transfer/index",
					show: true
				},
				{
					img: "/static/my/tab/tx.svg",
					tit: "提现",
					url: "/pages/withdrawal/index?coin_id=1",
					show: true
				},
				{
					img: "/static/my/tab/sc.svg",
					tit: "商品收藏",
					url: "/pages/my/goodsCollect",
					show: true
				},
				{
					img: "/static/my/tab/history.svg",
					tit: "我的足迹",
					url: "/pages/my/myHistory",
					show: true
				}
			],
		}
	},
	computed: {
		// 仅显示余额和积分（屏蔽优惠券），并在最后一位追加「权益券」
		showAccountArr() {
			const list = this.accountArr.filter(item => {
				let name = (item.name_cn || '').trim();
				// 屏蔽优惠券
				if (name.indexOf('优惠券') > -1) return false;
				return true;
			});
			// 已拍板 B7：数量为 0 也始终显示在最后一位
			return list.concat([{
				coin_id: 'rights',
				name_cn: '权益券',
				amount: this.rightsCount,
				is_rights: true
			}]);
		},
		isAppMount() {
			return this.$store.state.isAppMount;
		},
		// 签署姓名（预填）：来源 /distributor/status 的 true_name（已留存真实姓名）
		signerName() {
			return resolveSignerName(this.distributorInfo);
		},
		// 签署账号（只读展示，手机号优先、其次邮箱，D9）：来源 /user/info
		signerAccount() {
			return resolveSignerAccount(this.mydata);
		},
		// ========== 0元分销员判定 ==========
		// 是否 0元分销员（含「升级中」：已购礼包未完成入驻注册）
		isZeroDistributor() {
			return this.mydata.is_zero_distributor == 1;
		},
		// 0元协议是否已签署
		zeroSigned() {
			return this.mydata.zero_signed == 1;
		},
		// 是否已购买分销礼包（未购买恒为 0）
		hasGiftPack() {
			return this.mydata.level >= 1;
		},
		// 分销中心卡是否出现：0元未购礼包时 level=0，需补 0元身份
		showDistCenter() {
			return this.hasGiftPack || this.isZeroDistributor;
		},
		// 是否可进入分销中心：正式分销员 或 0元已签署（等价接口 can_promote）
		distUnlocked() {
			return this.mydata.is_distributor == 1 || (this.isZeroDistributor && this.zeroSigned);
		},
		// 分销员入驻状态：优先取 /distributor/status，兜底 user/info 的 distributor_status
		// 说明：0元阶段 status 恒为 1，故 status>=2 已隐含「已购礼包」
		distStatus() {
			let s = this.distributorInfo && this.distributorInfo.status;
			if (s !== undefined && s !== null && s !== '') return parseInt(s) || 0;
			return parseInt(this.mydata.distributor_status) || 0;
		},
		// 0元已签署 + 已购礼包 + 待培训/待考试 → 弹任务提醒
		showTaskRemind() {
			return this.isZeroDistributor && this.zeroSigned
				&& (this.distStatus == 2 || this.distStatus == 3);
		},
		// 昵称行等级标签：0元已签署 / 正式分销员 / 已完成考试（待注册、已注册）
		showLevelTag() {
			return (this.isZeroDistributor && this.zeroSigned)
				|| this.mydata.is_distributor == 1
				|| this.distStatus >= 4;
		},
		// 等级标签文案：接口为空时兜底「分销员」
		levelTagText() {
			return this.mydata.level_name || '分销员';
		},
	},
	onReady() {
		// #ifdef APP-PLUS
		// iOS：隐藏 WebView 滚动条（scrollIndicator:'none'）并禁用回弹（bounces:false）
		// 页面/scroll-view 的滚动条与橡皮筋是 WKWebView 原生 UIScrollView 行为，CSS 无法隐藏
		plus.webview.currentWebview().setStyle({
			scrollIndicator: 'none',
			bounces: false
		});
		// #endif
	},
	mounted() {

	},
	onLoad(e) {
	},
	onShow() {
		this.getAccount()
		this.getRightsCount()
		this.getordercount()
		this.getData();
		this.getStatus(); //获取按钮开关状态
		this.getUnread();
		// 用户信息与入驻状态都就绪后再判断「任务提醒」弹窗，避免状态未回填时误判
		Promise.all([this.getUserHome(), this.getDistributorStatus()]).then(() => {
			this.maybeShowTaskRemind();
		}).catch(() => { });
		// 从系统浏览器签署返回 App：主动对账一次（详见前端方案 §10）
		this.$nextTick(() => {
			if (this.$refs.signPopup) this.$refs.signPopup.onPageShow();
		});

		//#ifdef H5
		//#endif
		// 获取当前屏幕宽度
		this.screenWidth = uni.getSystemInfoSync().screenWidth;
	},
	methods: {
		// 正式分销员 或 0元已签署 才可进入分销中心
		goTeam() {
			if (!this.distUnlocked) return;
			this.go('/pages/my/team/team');
		},
		callPhone(phone) {
			uni.makePhoneCall({
				phoneNumber: phone
			});
		},
		// ========== 更换头像 ==========
		modifyAvatar() {
			const photograph = "拍照";
			const photoalbum = "相册";
			let photoList = [photograph, photoalbum];
			//#ifdef H5
			photoList = [photoalbum];
			//#endif
			uni.showActionSheet({
				itemList: photoList,
				success: res => {
					switch (res.tapIndex) {
						case 0:
							this.gochooseImage("camera");
							break;
						case 1:
							this.gochooseImage("album");
							break;
					}
				},
				fail: function (res) {
				}
			});
		},
		async gochooseImage(sourceType) {
			//敏感权限，需要先判断隐私同意
			const agree = await checkPrivacy();
			if (agree) {
				uni.chooseImage({
					count: 1, //默认9
					sizeType: ["original"], //可以指定是原图还是压缩图，默认二者都有
					sourceType: [sourceType], //从相册选择
					success: (res) => {
						const path = res.tempFilePaths[0];
						uni.navigateTo({
							url: "../tool/crop?path=" + path,
							success: (nav) => {
								// 监听裁剪组件回传的裁剪结果（事件通道）
								if (nav && nav.eventChannel && nav.eventChannel.on) {
									nav.eventChannel.on('cropped', ({ tempFilePath }) => {
										this.onAvatarCropped(tempFilePath);
									});
								}
							}
						});
					}
				});
			}
		},
		// 头像：裁剪结果回调 → 走商城 OSS 上传（hd 区域）→ 更新个人头像
		onAvatarCropped(tempFilePath) {
			if (!tempFilePath) return;
			uni.showLoading({ title: '上传中', mask: true });
			uploadFile(tempFilePath, 'hd', 0,
				(allpath, path) => {
					// 先取个人信息（用作 userEdit 的 username），再更新头像
					getRequest(getUserInfo).then((res) => {
						if (res.data && res.data.code === 0) {
							const username = res.data.data.info.nick_name;
							postRequest(userEdit, { username, head_img: path }).then((r) => {
								uni.hideLoading();
								if (r.data && r.data.code === 0) {
									showToast('上传成功');
									this.mydata.head_img = { url: allpath };
									this.getUserHome();
								} else {
									uni.showToast({ title: '修改失败', icon: 'none' });
								}
							}).catch(() => {
								uni.hideLoading();
								uni.showToast({ title: '修改失败', icon: 'none' });
							});
						} else {
							uni.hideLoading();
						}
					}).catch(() => {
						uni.hideLoading();
						uni.showToast({ title: '获取信息失败', icon: 'none' });
					});
				},
				() => {
					uni.hideLoading();
					uni.showToast({ title: '上传失败', icon: 'none' });
				}
			);
		},
		// ========== 修改昵称 ==========
		changeNickName() {
			this.nickName = this.mydata.nick_name || '';
			this.$refs.nickNamePopup.open();
		},
		cancelNickName() {
			this.$refs.nickNamePopup.close();
			this.nickName = '';
		},
		confirmNickName() {
			if (!this.nickName || this.nickName == '') {
				uni.showToast({ title: '昵称不能为空', icon: 'none' });
				return;
			}
			postRequest(userEdit, {
				nick_name: this.nickName,
			}, true).then(res => {
				if (res.data.code == 0) {
					uni.showToast({ title: '修改成功', icon: 'success' });
					this.$refs.nickNamePopup.close();
					this.nickName = '';
					this.getUserHome();
				} else {
					uni.showToast({ title: res.data.msg, icon: 'none' });
				}
			});
		},
		goCustomer,
		getData() {
			getRequest(userTotal).then(res => {
				if (res.data.code == 0) {
					this.teamData = res.data.data;
				}
			})
		},
		copy(mgs) {
			uni.setClipboardData({
				data: mgs,
				success: function () {
					uni.showToast({
						title: "复制成功"
					});
				},
				fail: function () {
					uni.showToast({
						title: "复制失败",
						icon: "none"
					});
				}
			});
		},
		getordercount() {
			let params = {

			}
			getRequest(orderStatusCount, params).then(res => {
				if (res.data.code == 0) {
					this.orderList[0].num = res.data.data.wait_pay
					this.orderList[1].num = res.data.data.wait_send
					this.orderList[2].num = res.data.data.wait_take
					this.orderList[3].num = res.data.data.wait_comment
					this.orderList[4].num = res.data.data.wait_refund || 0
				}
			})
		},
		getUserHome() {
			return getRequest(getUserInfo).then(res => {
				if (res.data.code == 0) {
					let data = res.data.data.info;
					this.mydata = data
					uni.setStorageSync('vuex_user', res.data.data.info)
					// 同步 IM 访问权限（im_status：0 关闭 / 1 开启）
					this.$store.commit('setImStatus', res.data.data.info.im_status)
				}
			})
		},

		getAccount() {
			// 账户ID【不传或传0返回所有账户】
			getRequest(finAccount, {
				coin_id: 0
			}).then(res => {
				if (res.data.code == 0) {
					this.accountArr = res.data.data || [];
				}
			})
		},
		// 权益券数量（资产卡最后一格，与权益券列表页角标同源）
		getRightsCount() {
			getRequest(courseVoucherCount).then(res => {
				if (res.data.code == 0) {
					this.rightsCount = parseInt(res.data.data && res.data.data.valid_count) || 0;
				}
			}).catch(() => { });
		},
		// 资产卡点击分流：权益券 → 权益券列表；其余 → 原账户明细
		onAccountClick(item) {
			if (item && item.is_rights) {
				this.go('/pages/my/rights');
				return;
			}
			this.go('/pages/my/account/account?&coin_id=' + (item ? item.coin_id : ''));
		},
		// 课程中心四宫格点击
		onCourseCenterClick(itm) {
			if (!itm) return;
			if (itm.type === 'redeem') {
				uni.showToast({ title: '权益兑换暂未开放', icon: 'none' });
				// this.openRightsPopup();
				return;
			}
			const urlMap = {
				order: '/pages/course/order',
				my: '/pages/course/my',
				collect: '/pages/course/collect'
			};
			this.go(urlMap[itm.type]);
		},
		// 打开权益兑换弹窗（进入时清空上次输入）
		openRightsPopup() {
			this.rightsCode = '';
			uni.hideKeyboard();
			this.$refs.rightsPopup.open();
		},
		closeRightsPopup() {
			this.rightsCode = '';
			uni.hideKeyboard();
			this.$refs.rightsPopup.close();
		},
		// 权益兑换：输入权益码提交（POST /api/course/package/redeem）
		submitRightsRedeem() {
			if (this.rightsSubmitting) return;
			const code = (this.rightsCode || '').trim();
			if (!code) {
				uni.showToast({ title: '请输入权益券码', icon: 'none' });
				return;
			}
			uni.hideKeyboard();
			this.rightsSubmitting = true;
			postRequest(coursePackageRedeem, { code: code }, true).then(res => {
				this.rightsSubmitting = false;
				if (!res) return;
				if (res.data.code != 0) {
					// 40301~40305：直接展示后端 msg
					uni.showToast({ title: res.data.msg, icon: 'none' });
					return;
				}
				const data = res.data.data || {};
				uni.showToast({ title: `已解锁 ${data.unlocked_count || 0} 门课程`, icon: 'none' });
				this.closeRightsPopup();
				this.getRightsCount();
			}).catch(() => {
				this.rightsSubmitting = false;
			});
		},
		// 获取按钮开关状态（控制转账/提现显示）
		getStatus() {
			getRequest(accountConfig, {
				type: 0,
				coin_id: 0
			}).then(res => {
				if (res.data.code == 0) {
					let transStatus = 0;
					let withStatus = 0;
					res.data.data.transfer.list.forEach(element => {
						if (element.status == 1) {
							transStatus = 1;
						}
					});
					res.data.data.withdraw.list.forEach(element => {
						if (element.status == 1) {
							withStatus = 1;
						}
					});
					// 找到对应工具项并设置显示状态
					this.toolList.forEach(item => {
						if (item.tit === '提现') item.show = withStatus == 1;
						if (item.tit === '转账') item.show = transStatus == 1;
					});
				}
			})
		},
		// 读取分销任务进度（本地存储，待接入接口）
		// 获取未读消息数量
		getUnread() {
			getRequest(articleUnread).then(res => {
				if (res.data.code == 0) {
					this.imgList[1].num = res.data.data.un_read_num || 0;
				}
			});
		},
		// 获取分销员入驻状态
		// 携带 true_name（签署姓名预填）/ has_card_no / sign_path / need_resign / resign_status
		getDistributorStatus() {
			return getRequest(distributorStatus).then(res => {
				if (res && res.data && res.data.code == 0) {
					let data = res.data.data;
					this.distributorInfo = data;
					// 映射状态到本地步骤：1=待签署→0, 2=待培训→1, 3=待考试→2, 4/5=已完成→3
					let s = data.status;
					this.distributorStep = s >= 4 ? 3 : (s >= 1 ? s - 1 : 0);
				}
			}).catch(() => { });
		},
		// 点击任务按钮
		onTaskClick() {
			let step = this.distributorStep;
			if (step >= this.taskList.length) {
				uni.showToast({ title: '已完成所有任务', icon: 'none' });
				return;
			}
			// 根据当前步骤执行对应操作
			if (step === 0) {
				// 阅读并签署合规承诺书 - 打开弹窗
				this.openPromisePopup();
			} else if (step === 1) {
				// 去学习财商培训（圆康开班课）：把入驻状态带过去，
				// 学习页据此判断是否已完成培训（status=3 待考试 → 弹窗引导进入考试）
				const status = (this.distributorInfo && this.distributorInfo.status) || 0;
				uni.navigateTo({ url: '/pages/my/distributor/study?status=' + status });
			} else if (step === 2) {
				// 去考试
				uni.navigateTo({ url: '/pages/my/distributor/exam' });
			}
		},
		// ========== 任务提醒弹窗（0元已签署 + 已购礼包：待培训 / 待考试） ==========
		// 同一次 App 会话内只提醒一次，避免从学习/考试页返回时反复弹窗
		maybeShowTaskRemind() {
			if (this.remindedThisSession || !this.showTaskRemind) return;
			this.remindedThisSession = true;
			this.remindType = this.distStatus == 2 ? 'training' : 'exam';
			this.$nextTick(() => {
				if (this.$refs.taskRemindPopup) this.$refs.taskRemindPopup.open();
			});
		},
		// 去学习 / 去考试
		goTaskRemind() {
			if (this.$refs.taskRemindPopup) this.$refs.taskRemindPopup.close();
			if (this.remindType === 'training') {
				// 带入入驻状态：学习页据此判断是否需要引导进入考试
				uni.navigateTo({ url: '/pages/my/distributor/study?status=' + this.distStatus });
			} else {
				uni.navigateTo({ url: '/pages/my/distributor/exam' });
			}
		},
		closeTaskRemind() {
			if (this.$refs.taskRemindPopup) this.$refs.taskRemindPopup.close();
		},
		go(url) {
			if (!url) return uni.showToast({
				title: "功能开发中",
				icon: "none",
			})
			// if(url == "kf"){
			// 	//this.$refs.kfPopup.open();弹窗显示客服信息
			// }
			uni.navigateTo({
				url: url
			})
		},
		gomessge(num) {
			uni.navigateTo({
				url: '/pages/message/index?num=' + num
			})
		},
		closeKfPopup() {
			this.$refs.kfPopup.close();
		},
		// ========== 合规承诺书 / 分销协议签署（e签宝两步弹窗） ==========
		/**
		 * 打开签署弹窗
		 * 首次签署（need_resign=false）→ 走步骤①协议阅读 → 步骤②签署信息
		 * 存量重签（need_resign=true）→ 直接进步骤②（重签变体）
		 */
		openPromisePopup() {
			// 打开前先拉一次最新入驻状态，保证姓名预填（true_name）与重签判定准确；
			// 等一帧让 props（signerName）同步到子组件后再 open
			this.getDistributorStatus().then(() => {
				this.$nextTick(() => {
					if (!this.$refs.signPopup) return;
					this.$refs.signPopup.open({
						signType: (this.distributorInfo && this.distributorInfo.need_resign) ? 2 : 1
					});
				});
			});
		},
		/**
		 * 签署完成：不弹成功态（§5.2.2.1）
		 * 仅刷新用户信息与入驻状态，「我的」页分销中心卡会自动切换展示分支
		 */
		onSignDone() {
			this.getUserHome();
			this.getDistributorStatus();
		}
	}
}
</script>

<style lang="less">
.mypage {
	.topBox {
		background-image: url('/static/my/topbg.png');
		background-repeat: no-repeat;
		background-size: 100% 100%;
		// 背景图由内容撑开，延伸到分销中心顶部1/3处
		position: relative;
		padding: 0 30rpx;
		// padding-bottom 留出空间让背景图延伸，
		// 配合 dist-section 的 margin-top: -30rpx，使订单与分销中心间距为 30rpx
		padding-bottom: 60rpx;

		// 分销中心不显示时，无需为搭接预留空间，去掉多余 padding
		&.no-dist {
			padding-bottom: 0;
		}

		// 顶部头部（用户信息 + 右侧图标，同一行平行排列）
		.top-header {
			display: flex;
			justify-content: space-between;
			align-items: flex-start;
			padding-top: 68rpx; // 设计图 40px × 1.7
			padding-bottom: 20rpx; // 设计图 20px × 1.5
		}

		// 顶部图标栏（客服、消息、设置）
		.top-icons {
			display: flex;
			align-items: center;
			flex-shrink: 0;

			.icon-item {
				position: relative;
				margin-left: 36rpx;

				.icon-img {
					width: 48rpx;
					height: 48rpx;
				}

				.icon-badge {
					position: absolute;
					top: -6rpx;
					right: -14rpx;
					min-width: 28rpx;
					height: 28rpx;
					//padding: 0 6rpx;
					border-radius: 14rpx;
					background: #da322d;
					color: #fff;
					font-size: 20rpx;
					line-height: 28rpx;
					text-align: center;
					font-weight: bold;
				}
			}
		}

		// 用户信息（头像 + 昵称 + UID + 标签）
		.user-info {
			display: flex;
			align-items: center; // 文字垂直居中对齐头像中间
			flex: 1;

			.avatar-wrap {
				width: 119rpx;
				height: 119rpx;
				border-radius: 50%;
				border: 4rpx solid rgba(255, 255, 255, 0.6);
				overflow: hidden;
				flex-shrink: 0;
				background-color: #fff;
				// 头像往上移一点，让文字对齐图标中间
				margin-top: -20rpx;

				.avatar {
					width: 100%;
					height: 100%;
				}
			}

			.user-detail {
				margin-left: 24rpx;
				flex: 1;

				.nickname-row {
					display: flex;
					align-items: center;
					flex-wrap: wrap;

					.nickname {
						font-size: 27rpx; // 设计图 16px
						font-weight: 600;
						color: #000000; // 设计图 #000
						line-height: 37rpx;
					}

					.level-tag {
						margin-left: 14rpx;
						padding: 6rpx 14rpx;
						border-radius: 17rpx;
						font-size: 20rpx; // 设计图 10px
						color: #ffffff;
						line-height: 24rpx;
						background-image: linear-gradient(270deg, #ff8345 0%, #f9a51d 100%);
					}
				}

				.uid-row {
					display: flex;
					align-items: center;
					margin-top: 4rpx; // 设计图 2px

					.uid-text {
						font-size: 24rpx; // 设计图 14px
						color: #999999; // 设计图 #999
					}

					.copy-icon {
						width: 24rpx;
						height: 24rpx;
						margin-left: 8rpx;
						filter: brightness(0) opacity(0.5); // 灰色 #999
					}
				}
			}
		}
	}

	// 内容卡片区域（在背景图内，悬浮展示）
	.bbody {
		margin-top: 30rpx;
		position: relative;
		z-index: 2;

		// 账户卡外层（帮助中心标签需超出卡片上沿，放在卡片外避免被 overflow 裁掉）
		.account-wrap {
			position: relative;

			// 帮助中心标签（搭在资产卡右上角上沿，深色底 + 橙色装饰角 + 问号 + 箭头，对齐设计图）
			.asset-help {
				position: absolute;
				right: 0;
				top: -46rpx; // 设计图：标签底边压在卡片上沿下方约 5px，整体高 32px
				width: 245rpx; // 146px
				height: 55rpx; // 32px
				display: flex;
				align-items: center;
				z-index: 3;

				.ah-bg {
					position: absolute;
					left: 0;
					top: 0;
					width: 249rpx;
					height: 55rpx;
				}

				.ah-text {
					position: relative;
					margin-left: 102rpx; // 标签左侧空出斜切口 + 问号区域
					font-size: 27rpx; // 16px
					color: #ffffff;
				}
			}
		}

		// 账户卡（绿色渐变，圆角，屏蔽优惠券后两个账户居中）
		.account-card {
			position: relative;
			border-radius: 16rpx;
			padding: 48rpx 30rpx 40rpx;
			background-image: linear-gradient(293.28deg, #47c6af 10.44%, #47cd96 81.37%);
			box-shadow: 0 8rpx 12rpx 0 rgba(8, 92, 29, 0.26);
			overflow: hidden;

			.account-decor {
				position: absolute;
				border-radius: 50%;
				background: #d6edd9;
				opacity: 0.23;
			}

			.decor1 {
				top: -120rpx;
				left: -20rpx;
				width: 242rpx;
				height: 195rpx;
			}

			.decor2 {
				bottom: -50rpx;
				left: -30rpx;
				width: 112rpx;
				height: 100rpx;
			}

			.decor3 {
				top: -6rpx;
				right: -22rpx;
				width: 54rpx;
				height: 48rpx;
			}

			.account-row {
				position: relative;
				display: flex;
				align-items: center;
				justify-content: space-around;

				.account-item {
					flex: 1;
					text-align: center;
					min-width: 0;

					.account-num {
						font-size: 48rpx;
						font-weight: 600;
						color: #FFFFFF;
						line-height: 1.2;
					}

					.account-name {
						margin-top: 12rpx;
						font-size: 28rpx;
						color: #E0F9F2;
					}
				}

				// 4 格（余额 / 积分 / 复销账户 / 权益券）时收窄字号，避免长数字折行
				&.is-four {
					.account-item {
						.account-num {
							font-size: 40rpx;
						}

						.account-name {
							font-size: 24rpx;
						}
					}
				}
			}
		}

		// 我的订单
		.m_body {
			margin-top: 30rpx;
			background-color: #fff;
			border-radius: 16rpx;
			box-shadow: 0 6rpx 18rpx 0 rgba(26, 25, 26, 0.07);

			.top {
				padding: 28rpx 30rpx;
				display: flex;
				justify-content: space-between;
				align-items: center;

				.tit {
					font-size: 32rpx;
					font-weight: 600;
					color: #000;
				}

				.txt {
					display: flex;
					align-items: center;
					color: #999;
					font-size: 28rpx;
				}
			}

			.bottom {
				padding: 30rpx 10rpx;
				display: flex;
				justify-content: space-around;
				align-items: center;

				.part {
					flex: 1;
					text-align: center;
					position: relative;

					.img {
						width: 68rpx;
						height: 68rpx;
						margin: 0 auto;
						background-repeat: no-repeat;
						background-size: 100% 100%;
						position: relative;

						.num {
							width: 36rpx;
							height: 36rpx;
							background-color: #FE4751;
							border-radius: 50%;
							display: flex;
							justify-content: center;
							align-items: center;
							color: #fff;
							font-size: 24rpx;
							line-height: 1;
							position: absolute;
							top: -10rpx;
							right: -14rpx;
						}
					}

					.tit {
						margin: 12rpx 0 0;
						font-size: 26rpx;
						color: #666666;
					}
				}
			}
		}
	}

	// 分销中心（搭在背景图上，顶部1/3重叠）
	.dist-section {
		padding: 0 30rpx;
		// 帮助中心已移入资产卡，这里改为搭在背景图下沿（原由 .help-entry 的负 margin 实现）
		margin-top: -30rpx;
		position: relative;
		z-index: 2;

		.dist-card {
			background-color: #fff;
			border-radius: 16rpx;
			box-shadow: 0 6rpx 18rpx 0 rgba(26, 25, 26, 0.07);
			padding: 28rpx 30rpx;

			.dist-header {
				display: flex;
				align-items: center;
				justify-content: space-between;

				.dist-title {
					font-size: 32rpx;
					font-weight: 600;
					color: #000;
				}

				.dist-arrow {
					width: 28rpx;
					height: 28rpx;
				}
			}

			// 已解锁：佣金/团队
			.dist-info {
				display: flex;
				align-items: center;
				justify-content: space-around;
				margin-top: 16rpx;
				padding-bottom: 10rpx;

				.info-item {
					display: flex;
					flex-direction: column;
					align-items: center;
					flex: 1;

					.info-num {
						font-size: 44rpx;
						font-weight: 600;
						color: #ff5500;
					}

					.info-label {
						//margin-top: 6rpx;
						font-size: 28rpx;
						color: #666;
					}
				}

				.info-line {
					width: 1rpx;
					height: 60rpx;
					background: #eeeeee;
				}
			}

			// 未解锁：任务流程
			.dist-subtitle {
				margin-top: 22rpx;
				font-size: 30rpx;
				color: #454545;
			}

			// 0元分销员未签署：单个签署按钮（居中，不可进入分销中心）
			.sign-wrap {
				display: flex;
				justify-content: center;
				margin-top: 36rpx;
			}

			.sign-btn {
				display: inline-flex;
				align-items: center;
				justify-content: center;
				height: 72rpx;
				padding: 0 44rpx;
				border-radius: 36rpx;
				background-image: linear-gradient(0deg, #549836 0%, #8cd15a 100%);

				.sign-btn-icon {
					width: 26rpx;
					height: 26rpx;
					margin-right: 10rpx;
				}

				.sign-btn-text {
					font-size: 28rpx;
					color: #fff;
				}
			}

			.task-flow {
				position: relative;
				display: flex;
				justify-content: space-between;
				margin-top: 36rpx;
				padding: 0;

				.task-line {
					position: absolute;
					top: 20rpx;
					// 3个节点 flex:1 平均分布，圆点居中
					// 线条从第一个圆点中心(1/6)到最后一个圆点中心(5/6)
					left: 16.67%;
					right: 16.67%;
					height: 4rpx;
					background: #d9d9d9;
					z-index: 0;
				}

				.task-node {
					position: relative;
					z-index: 1;
					display: flex;
					flex-direction: column;
					align-items: center;
					flex: 1;

					.task-dot {
						width: 40rpx;
						height: 40rpx;
						border-radius: 50%;
						background: #d9d9d9;
						border: 4rpx solid #ffefe7;
					}

					.task-name {
						margin-top: 16rpx;
						font-size: 26rpx;
						color: #d9d9d9;
					}

					.task-btn {
						display: inline-flex;
						align-items: center;
						justify-content: center;
						margin-top: 16rpx;
						padding: 8rpx 24rpx;
						border-radius: 30rpx;
						background-image: linear-gradient(0deg, #549836 0%, #8cd15a 100%);

						.task-btn-icon {
							width: 24rpx;
							height: 24rpx;
							margin-right: 8rpx;
						}

						.task-btn-text {
							font-size: 26rpx;
							color: #fff;
						}
					}

					&.current {
						.task-dot {
							background-image: linear-gradient(0deg, #ff5500 0%, #f9a51d 100%);
						}

						.task-name {
							color: #ff5500;
							font-weight: 500;
						}
					}

					&.active {
						.task-dot {
							background-image: linear-gradient(0deg, #ff5500 0%, #f9a51d 100%);
						}

						.task-name {
							color: #ff5500;
						}
					}
				}
			}
		}
	}

	// 我的工具区（四宫格，与课程中心对齐）
	.tool-section {
		padding: 30rpx 30rpx 0;
		position: relative;
		z-index: 1;

		.tool-card {
			background-color: #fff;
			border-radius: 16rpx;
			box-shadow: 0 6rpx 18rpx 0 rgba(26, 25, 26, 0.07);
			padding: 28rpx 30rpx 30rpx;

			.tool-title {
				font-size: 34rpx;
				font-weight: 600;
				color: #000;
			}

			.tool-grid {
				margin-top: 30rpx;
				display: flex;
				align-items: flex-start;

				.tool-item {
					flex: 1;
					display: flex;
					flex-direction: column;
					align-items: center;

					.tool-icon-wrap {
						width: 96rpx;
						height: 96rpx;
						display: flex;
						align-items: center;
						justify-content: center;

						.tool-icon {
							width: 54rpx;
							height: 54rpx;
						}
					}

					.tool-text {
						// margin-top: 12rpx;
						font-size: 26rpx;
						color: #454545;
					}
				}
			}
		}
	}

	// 课程中心（分销中心下方，固定显示）
	.course-center-section {
		padding: 0 30rpx;
		margin-top: 30rpx;

		.course-center-card {
			background-color: #fff;
			border-radius: 16rpx;
			box-shadow: 0 6rpx 18rpx 0 rgba(26, 25, 26, 0.07);
			padding: 28rpx 30rpx 30rpx;

			.cc-header {
				display: flex;
				align-items: center;
				justify-content: space-between;

				.cc-title {
					font-size: 34rpx; // 20px
					font-weight: 600;
					color: #000;
				}
			}

			.cc-grid {
				margin-top: 30rpx;
				display: flex;
				align-items: flex-start;

				.cc-item {
					flex: 1;
					display: flex;
					flex-direction: column;
					align-items: center;

					.cc-icon {
						width: 96rpx;
						height: 96rpx;
						border-radius: 50%;
						display: flex;
						align-items: center;
						justify-content: center;

						.cc-img {
							width: 54rpx;
							height: 54rpx;
						}
					}

					.cc-text {
						// margin-top: 10rpx;
						font-size: 26rpx; // 16px
						color: #454545;
					}
				}
			}
		}
	}

	// 弹窗遮罩需盖住页面上的自定义层级元素：
	// 自定义底部导航 tabbar(z-index:999)、自定义导航栏 nav-bar(z-index:998)
	// uni-popup 默认 z-index:99，遮罩会压不住它们，这里整体提到 1000
	// 注意必须排除 .uni-popup-middle：版本更新弹窗（update-panel → update-popup.vue）
	// 的面板复用了 .uni-popup 类名（面板 9999、遮罩 .uni-mask2 9998），
	// 若被本规则压到 1000，遮罩会盖住面板，导致「立即更新」点不动
	.uni-popup:not(.uni-popup-middle) {
		z-index: 1000 !important;
	}
}

// 任务提醒弹窗（0元已签署 + 已购礼包：待培训 / 待考试）
.remind-pop {
	width: 560rpx;
	background: #ffffff;
	border-radius: 20rpx;
	padding: 48rpx 40rpx 40rpx;
	display: flex;
	flex-direction: column;
	align-items: center;

	.remind-title {
		font-size: 32rpx;
		font-weight: 600;
		color: #000000;
		margin-bottom: 10rpx;
	}

	.remind-desc {
		font-size: 28rpx;
		color: #454545;
		line-height: 1.8;
		text-align: center;
		padding-top: 20rpx;
	}

	.remind-btn {
		width: 100%;
		height: 80rpx;
		line-height: 80rpx;
		text-align: center;
		border-radius: 40rpx;
		font-size: 30rpx;
	}

	.remind-btn-main {
		margin-top: 40rpx;
		background-image: linear-gradient(105.03deg, #59d19f 0.81%, #58cbb4 99.19%);
		color: #ffffff;
	}

	.remind-btn-sub {
		margin-top: 20rpx;
		background: #f5f5f5;
		color: #666666;
	}
}

// 权益券兑换弹窗
.redeem-pop {
	width: 640rpx;
	margin: 0 auto;
	background: #ffffff;
	border-radius: 24rpx;
	padding: 30rpx;
	box-sizing: border-box;

	// 标题
	.redeem-title {
		text-align: center;
		color: #333333;
		font-size: 34rpx;
		font-weight: 500;
		line-height: 48rpx;
		padding: 6rpx 0 30rpx;
	}

	// 头部：兑换规则说明卡
	.redeem-rule {
		display: flex;
		align-items: center;
		justify-content: space-between;
		padding: 30rpx 28rpx;
		border-radius: 16rpx;
		background-image: linear-gradient(120deg, #ff7a18 0%, #ff4b57 100%);
		overflow: hidden;

		.redeem-rule-info {
			flex: 1;
			padding-right: 16rpx;
		}

		.redeem-rule-title {
			font-size: 32rpx;
			font-weight: bold;
			color: #ffffff;
			line-height: 44rpx;
		}

		.redeem-rule-desc {
			margin-top: 12rpx;
			font-size: 24rpx;
			color: rgba(255, 255, 255, 0.92);
			line-height: 34rpx;
		}

		.redeem-rule-icon {
			width: 128rpx;
			height: 128rpx;
			flex-shrink: 0;
		}
	}

	// 中部：券码输入
	.redeem-body {
		padding: 34rpx 4rpx 0;

		.redeem-label {
			font-size: 30rpx;
			font-weight: bold;
			color: #333333;
			line-height: 42rpx;
		}

		.redeem-input {
			margin-top: 22rpx;
			height: 88rpx;
			padding: 0 24rpx;
			background: #f7f7f7;
			border: 1px solid #ededed;
			border-radius: 12rpx;
			font-size: 28rpx;
			color: #333333;
			box-sizing: border-box;
		}

		.redeem-input-ph {
			color: #bbbbbb;
			font-size: 28rpx;
		}
	}

	// 底部：取消 / 立即兑换
	.redeem-actions {
		display: flex;
		align-items: center;
		margin-top: 44rpx;

		.redeem-btn {
			flex: 1;
			height: 88rpx;
			display: flex;
			align-items: center;
			justify-content: center;
			border-radius: 44rpx;
			font-size: 30rpx;
			font-weight: 500;
		}

		.redeem-btn-cancel {
			margin-right: 24rpx;
			color: #666666;
			background: #f5f5f5;
			border: 1px solid #e5e5e5;
		}

		.redeem-btn-confirm {
			color: #ffffff;
			background-image: linear-gradient(90deg, #ff8345 0%, #ff5500 100%);

			&.disabled {
				opacity: 0.6;
			}
		}
	}
}
</style>
