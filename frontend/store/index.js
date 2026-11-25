import { createStore } from 'vuex';
import i18n from "../lang/";
import addressController from "../controller/addressController.js"
import { clear } from "../utils/storageHelper";
import im from "./im";
import call from "./call";
import { destroyIM } from "@/utils/im";


const store = createStore({
	state: {
		platform: "",
		hasLogin: false,
		loginProvider: "",
		openid: null,
		token: "",
		isAppMount: false,
		update_ios_app: false,
		update_url: '',
		update_alert_show: false,
		update_progress_show: false,
		update_progress_percent: 0,
		update_info: {
			host: "",
			msg: "有更新",
			version: "1.0.0.0"
		},
		lang: "",
		XDevice: "",
		//临时提交订单的商品详情
		goodsInfo: {},
		// 临时订单地址
		curOrderAddress: null,
		// IM（商信）访问权限：0 关闭 / 1 开启，取自登录后用户信息的 im_status（缓存于 vuex_user）
		imStatus: (function () {
			try {
				const u = uni.getStorageSync('vuex_user');
				if (u && typeof u.im_status !== 'undefined') return Number(u.im_status) || 0;
			} catch (e) { }
			return 0;
		})(),
	},
	mutations: {
		login(state, data) {
			uni.setStorage({
				key: "token",
				data: data
			});
			state.token = data;
		},
		logout(state) {
			clear();
			state.imStatus = 0;
			// 登出同时断开 IM（destroyIM 内部有 _inited 守卫，可安全重复调用）
			destroyIM();
		},
		lang(state, data) {
			uni.setStorage({
				key: "lang",
				data: data
			});
			state.lang = data;
			i18n.global.locale.value = data;
		},
		XDevice(state, data) {
			uni.setStorage({
				key: "XDevice",
				data: data
			});
			state.deviceid = data;
		},
		platform(state) {
			uni.getSystemInfo({
				success: function (res) {
					state.platform = res.platform;
					uni.setStorage({
						key: "platform",
						data: res.platform
					});
				}
			});
		},
		update_ios_app(state, data) {
			state.update_ios_app = data
		},
		update_url(state, data) {
			state.update_url = data
		},
		update_alert(state, data) {
			state.update_alert_show = data;
			if (data == true) {
				state.update_progress_show = false;
			}
		},
		update_progress(state, data) {
			//state.update_alert_show = false;
			state.update_progress_show = data;
		},
		update_progress_percent(state, data) {
			//state.update_alert_show = false;
			if (parseInt(data) - parseInt(state.update_progress_percent) >= 10) {
				state.update_progress_percent = parseInt(data);
			}
		},
		update_progress_percent_clear(state) {
			state.update_progress_percent = 0;
		},
		update_info(state, data) {
			//state.update_alert_show = false;
			state.update_info = data;
		},
		isAppMount(state, data) {
			state.isAppMount = data;
		},
		setOpenid(state, openid) {
			state.openid = openid;
		},
		setGoodsInfo(state, data) {
			state.goodsInfo = data;
		},
		setCurOrderAddress(state, data) {
			state.curOrderAddress = data
		},
		// 同步 IM 访问权限（来自登录后用户信息的 im_status）
		setImStatus(state, val) {
			state.imStatus = Number(val) || 0;
		}
	},
	actions: {
		async setCurOrderAddress({ commit, state }) {
			// 异步获取 默认地址
			// 预先把默认地址储存起来
			commit('setCurOrderAddress', await addressController.getDefaultAddress())
		},
		// lazy loading openid
		getUserOpenId: async function ({
			commit,
			state
		}) {
			return await new Promise((resolve, reject) => {
				if (state.openid) {
					resolve(state.openid);
				} else {
					uni.login({
						success: data => {
							commit("login");
							setTimeout(function () {
								//模拟异步请求服务器获取 openid
								const openid = "123456789";
								commit("setOpenid", openid);
								resolve(openid);
							}, 1000);
						},
						fail: err => {
							console.error(
								"uni.login 接口调用失败，将无法正常使用开放接口等服务",
								err
							);
							reject(err);
						}
					});
				}
			});
		}
	},
	getters: {
		goodsInfo(state) {
			return state.goodsInfo
		},
		curOrderAddress(state) {
			return state.curOrderAddress
		},
		// IM（商信）导航是否可见：仅当用户具备 IM 访问权限（im_status === 1）时显示
		imEnabled(state) {
			return state.imStatus === 1;
		}
	},
	modules: {
		im,
		call
	}
});

export default store;
