<script>
	import { createRequestPermissionListener, stopRequestPermissionListener } from '@/uni_modules/colorful-uni-perm';
	import keepalive from '@/utils/im/android-keepalive';
	import getCallManager from '@/utils/im/call/manager';
import store from '@/store';
import { mountFloatBall } from '@/utils/im/call/float-ball';
import { checkUpdateOnShow } from '@/utils/update'
	// 注意：App.vue 不能有 <template>（H5 会白屏），此处注册组件也不会被渲染。
	// 通话来电屏由 manager 打开通话页；最小化悬浮球在 main.js 中挂载（H5 body / APP 原生 View）。
	export default {
		onLaunch: function() {
			console.log("App Launch");
			// 清理上一次会话可能残留的「返回首页不刷新」标记：该标记只在首页 onShow 消费，
			// 若会话结束时残留，冷启动首页会整片顶部区块（banner/礼包等）不加载
			try { uni.removeStorageSync("goodsBack"); } catch (e) { }
			// #ifdef APP-PLUS
			// 锁定屏幕方向
			plus.screen.lockOrientation("portrait-primary"); //锁定
     		plus.globalEvent.addEventListener('newintent', (e) => {
        		this.checkArguments()
      		})

			// 创建权限申请监听
			createRequestPermissionListener();
			// 软键盘黑缝修复（原生层 Window/DecorView/WebView 背景设为浅灰，adjustResize 下
			// 键盘动画瞬间露出的间隙被浅灰覆盖）。softinputMode：iOS 用 pages.json 默认的
			// adjustNothing（视口不收缩，输入栏手动 padding 顶起，键盘高度用 iOS 原生通知
			// 精确取值，见 chat-input 组件）；Android 在聊天页 onLoad 运行时 setStyle 改为
			// adjustResize（视口收缩，黑缝修复依赖），见 pages/im/chat.vue onLoad。
			keepalive.fixKeyboardBg();
			// #endif

			// 通话最小化悬浮球：原先在 main.js 模块顶层挂载，现由 onLaunch 触发（内部按平台分支）
			mountFloatBall();

			store.commit("platform");
			// 已登录则初始化 IM（仅连接与拉取，不触发清理；initIM 内部有幂等守卫）
			if (uni.getStorageSync("token")) {
				store.dispatch("im/initIM").catch(() => {});
			}
		},
		onExit() {
			// #ifdef APP-PLUS
			// 清除权限申请监听
			stopRequestPermissionListener();
			// #endif
		},
		onShow: function() {
			// #ifdef APP-PLUS
			// 自动检查更新：内部已处理「暂不更新」抑制（本次会话不再提示）
			// 与「下载中不打断进度条」保护
			checkUpdateOnShow();
			// #endif
			// 每次回到前台，若已登录且 IM 未初始化则连接
			if (uni.getStorageSync("token")) {
				store.dispatch("im/initIM").catch(() => {});
			}
			// 处理通知栏点击跳转（标准 UniApp 交互）：
			// 原生 ProxyActivity 把被点击会话的 conv_id 通过启动 Intent extra 转发给主 Activity，
			// 冷启时由 plus.runtime.arguments 携带，热启时触发 newintent 事件同样从 arguments 读取。
			// 这里统一用 keepalive.consumeNotificationConv() 从标准通道解析 conv_id 并跳转。
			// #ifdef APP-PLUS
			if (plus.os.name === 'Android') {
				const nlog = (m) => { console.log('[App.onShow] ' + String(m)); try { plus.logger.log('[App.onShow] ' + String(m)); } catch (e) {} };
				nlog('进入通知跳转分支 (plus.os.name=Android)');
				try {
					const info = keepalive.consumeNotificationInfo();
					nlog('consumeNotificationInfo 返回 convId = ' + info.convId + ' isCall = ' + info.isCall + ' | conversations 长度 = ' + ((store.state.im && store.state.im.conversations) || []).length);
					if (info.convId === 'friend_apply') {
						// 系统通知（好友申请）点击：跳转好友申请列表页
						nlog('通知点击为好友申请，跳转好友申请页');
						uni.navigateTo({ url: '/pages/im/friend-apply' });
					} else if (info.isCall) {
						// 来电通知点击：应打开通话界面而非跳聊天页。
						// 本端通话仍进行中 → 恢复通话页（manager 重新 navigateTo）；
						// 已结束（如对方已取消/超时）→ 按普通通知跳聊天页查看通话记录。
						nlog('来电通知点击，call.active=' + store.state.call.active);
						if (store.state.call.active) {
							getCallManager().resumeCall();
						} else if (info.convId) {
							this._navToConv(info.convId, nlog);
						} else {
							nlog('来电通知但无会话 id，忽略');
						}
					} else if (info.convId) {
						this._navToConv(info.convId, nlog);
					} else {
						nlog('无待跳转会话');
					}
				} catch (e) {
					nlog('通知跳转异常 ' + (e && e.stack || e));
				}
			}
			// #endif
		},
		onBackPress: function() {
			uni.navigateBack();
		},
		methods: {
			// 跳转到指定会话聊天页（单聊/群聊通用）。convId 来自通知点击标准通道
			//（plus.runtime.arguments）。
			_navToConv(convId, nlog) {
				nlog = nlog || ((m) => { try { plus.logger.log(String(m)); } catch (e) {} console.log(m); });
				try {
					const conv = (store.state.im && store.state.im.conversations || [])
						.find((c) => c.conv_id === convId);
					const isGroup = conv ? conv.conv_type === 2 : convId.indexOf('single_') !== 0;
					let url = `/pages/im/chat?convId=${encodeURIComponent(convId)}&convType=${isGroup ? 2 : 1}`;
					if (isGroup) {
						const gid = (conv && conv.target_id) || (convId.indexOf('group_') === 0 ? convId.slice('group_'.length) : '');
						if (gid) url += `&groupId=${encodeURIComponent(gid)}`;
					}
					nlog('[App._navToConv] 即将 navigateTo: ' + url);
					// App 被唤起的首个 onShow 可能早于首页路由栈就绪，直接 navigateTo 易失败。
					// 暂存并在下一帧开始重试（最多 ~3s），确保页面栈可用后再跳。
					this._pendingConvUrl = url;
					let tries = 0;
					const tryNav = () => {
						if (!this._pendingConvUrl) return;
						const pages = getCurrentPages();
						if (pages.length === 0) {
							if (tries++ < 30) { setTimeout(tryNav, 100); return; }
							// 栈始终为空：放弃本次跳转（避免悬挂），但保留日志便于排查
							nlog('[App._navToConv] 页面栈长时间为空，放弃跳转: ' + this._pendingConvUrl);
							this._pendingConvUrl = null;
							return;
						}
						const target = this._pendingConvUrl;
						this._pendingConvUrl = null;
						uni.navigateTo({
							url: target,
							success: () => nlog('[App._navToConv] navigateTo success → ' + target),
							fail: (err) => {
								nlog('[App._navToConv] navigateTo FAIL: ' + JSON.stringify(err) + ' | pages=' + pages.length);
								this._pendingConvUrl = target;
								if (tries++ < 30) setTimeout(tryNav, 100);
							},
						});
					};
					setTimeout(tryNav, 120);
				} catch (e) {
					try { plus.logger.log('[App._navToConv] 异常 ' + (e && e.stack || e)); } catch (x) {}
					console.error('[App._navToConv] 异常', e);
				}
			},
			checkArguments() {
				// ===== e签宝签署回跳（scheme: ykmall://esign/callback）=====
				// 从系统浏览器签署完成后经 scheme 回跳 App 会触发 newintent → 本函数。
				// 此处仅作「触发器」：通知签署弹窗立刻回查服务端；结果一律以
				// GET /distributor/sign/status 为准，不用回跳参数判定（详见前端方案 §10）。
				// #ifdef APP-PLUS
				try {
					const schemeArgs = String(plus.runtime.arguments || '');
					if (schemeArgs.indexOf('esign') > -1) {
						uni.$emit('esign:callback', { args: schemeArgs });
					}
				} catch (e) { }
				// #endif
				let wxpay = uni.getStorageSync("wxpaystatic");
				let coin_id = uni.getStorageSync("coin_id");
				if (plus.runtime.launcher == 'miniProgram') {
					let result = plus.runtime.arguments
					if (result == '0000') {
						if (wxpay == '1') { //商城
							uni.reLaunch({
								url: "/pages/order/order?type=0"
							});
						}
						if (wxpay == '2') { //充值
							uni.reLaunch({
								url: "/pages/recharge/list?coin_id=" + coin_id
							});
						}
					}
				}
				// 通知栏点击兜底：热启动时 KeepAliveProxyActivity 以 SINGLE_TOP 拉起 PandoraEntry，
				// 触发 onNewIntent → newintent 事件 → 本函数。此处同样从标准通道
				// (plus.runtime.arguments) 解析 conv_id，确保热启动也能跳会话。
				// #ifdef APP-PLUS
				if (plus.os.name === 'Android') {
					const nlog = (m) => { console.log('[App.checkArguments] ' + String(m)); try { plus.logger.log('[App.checkArguments] ' + String(m)); } catch (e) {} };
					try {
						const info = keepalive.consumeNotificationInfo();
						nlog('consumeNotificationInfo 返回 convId = ' + info.convId + ' isCall = ' + info.isCall);
						if (info.convId === 'friend_apply') {
							// 系统通知（好友申请）点击：跳转好友申请列表页
							nlog('通知点击为好友申请，跳转好友申请页');
							uni.navigateTo({ url: '/pages/im/friend-apply' });
						} else if (info.isCall) {
							// 来电通知点击：应打开通话界面而非跳聊天页（同上 onShow 逻辑）
							nlog('来电通知点击，call.active=' + store.state.call.active);
							if (store.state.call.active) {
								getCallManager().resumeCall();
							} else if (info.convId) {
								this._navToConv(info.convId, nlog);
							} else {
								nlog('来电通知但无会话 id，忽略');
							}
						} else if (info.convId) {
							this._navToConv(info.convId, nlog);
						} else {
							nlog('无待跳转会话');
						}
					} catch (e) {
						nlog('通知跳转异常 ' + (e && e.stack || e));
					}
				}
				// #endif
				},
			},
		};
	</script>

<style lang="less">
	/* #ifndef APP-PLUS-NVUE */
	/* uni.css - 通用组件、模板样式库，可以当作一套ui库应用 */
	@import "./common/uni.css";
	@import "./styles/index.less";
	@import "./styles/util.less";
	@import "./styles/theme.less";
	@import "./styles/common.less";

	/* 以下样式用于 hello uni-app 演示所需 */
	page {
		background-color: @backgroundColor;
    //background-image: url("/static/image/pagebg.png");
    background-repeat: no-repeat;
    background-position: bottom center;
    background-size: 100% auto;
		height: 100%;
    overflow-y: auto;
		font-size: 28rpx;
		line-height: 1.8;
		color: @mainFont;
	}

	.uni-header-logo {
		padding: 30upx;
		text-align: center;
		margin-top: 10upx;
	}

	.uni-header-logo image {
		width: 140upx;
		height: 140upx;
	}

	.uni-hello-text {
		color: #7a7e83;
	}

	.uni-hello-addfile {
		text-align: center;
		line-height: 300upx;
		background: #fff;
		padding: 50upx;
		margin-top: 10px;
		font-size: 38upx;
		color: #808080;
	}

	/* #endif*/

	/* 隐藏 H5 原生 tabBar，避免无 IM 权限时「商信」在首屏最右侧闪烁
	   自定义底部导航在 components/uni-tabBar/tabBar.vue 中按权限按需渲染（含正确的中间位置） */
	/* #ifdef H5 */
	.uni-tabbar,
	uni-tab-bar {
		display: none !important;
	}
	/* #endif */
</style>
