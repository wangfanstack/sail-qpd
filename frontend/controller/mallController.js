import {
	mallGoodsInfo,
	mallCart,
	mallOrderAdd,
	mallOrderConfirm,
	bannerList,
	mallGoodsList,
	homecategory
} from '../api/';
import {
	postRequest,
	getRequest
} from "../utils/net";
import commonController from './commonController'
export default new class mallController extends commonController  {
	constructor() {
	    super()
	}
/**
	 * 获取banner
	 * @params {String} type //顶部图片依据后台配置 （当前：{"0": "启动页广告", "1": "邀请码背景图", "2": "品牌banner", "3": "商城首页banner", "4": "服务门店banner", "5": "商城首页轮播图"}）
	 * @returns {Promise<*>}
	 * */
	async getBanner(params, showLoading=false) {
		try {
			let res = await getRequest(bannerList, params)

			if (res.data.code == this.ERR_OK) {
				return res.data.data
			} else {
				this.t(res.data.msg)
				return false
			}
		}
		catch (err) {
			console.error(err)
		}

	}
	/**
		 * 获取banner
		 * @params {String} type //顶部图片依据后台配置 （当前：{"0": "启动页广告", "1": "邀请码背景图", "2": "品牌banner", "3": "商城首页banner", "4": "服务门店banner", "5": "商城首页轮播图"}）
		 * @returns {Promise<*>}
		 * */
		async gethomecategory(params, showLoading=false) {
			try {
				let res = await getRequest(homecategory, params)

				if (res.data.code == this.ERR_OK) {
					return res.data.data
				} else {
					this.t(res.data.msg)
					return false
				}
			}
			catch (err) {
				console.error(err)
			}

		}

/**
	 * 获取商品列表
	 * @params category_id 分类查询
	 * * @params is_first 是否首页【0否 1是】
	 * * @params is_hot 是否热销【0否 1是】
	 * * @params sort_type 排序【0综合排序 1销量 2价格 3最新 4pv】
	 * * @params is_like 是否精选【0否 1是】

	 * @returns {Promise<*>}
	 * */
	async getGoodslist(params, showLoading=false) {
		try {
			let res = await getRequest(mallGoodsList, params)

			if (res.data.code == this.ERR_OK) {
				// console.log(res.data.data)
				return res.data.data.list
			} else {
				this.t(res.data.msg)
				return false
			}
		}
		catch (err) {
			console.error(err)
		}

	}
/**
	 * 提交确认
	 * @params {String}  ids      商品id
	 * @params {Number}  num      商品数量（立即下单需要）
	 * @params {Number}  type     0 从购物车下单 1 立即下单
	 * @returns {Promise<*>}
	 * */
	async orderconfirm(params) {
		try {
			let res = await getRequest(mallOrderConfirm, params, true)

			if (res.data.code == this.ERR_OK) {
				return res.data.data
			} else {
				this.t(res.data.msg)
				return false
			}
		}
		catch (err) {
			console.error(err)
		}

	}
	/**
	 * 提交订单
	 * @params {String}  ids      商品id
	 * @params {Number}  num      商品数量（立即下单需要）
	 * @params {Number}  type     0 从购物车下单 1 立即下单
	 * @returns {Promise<*>}
	 * */
	async sendOrderPage(params) {
		try {
			let res = await postRequest(mallOrderAdd, params, true)

			if (res.data.code == this.ERR_OK) {
				return res.data.data
			} else {
				this.t(res.data.msg)
				return false
			}
		}
		catch (err) {
			console.error(err)
		}

	}

	/**
	 * 获取商品详情
	 * @params {String} id      商品ID
	 * @returns {Promise<*>}
	 * */
	async getGoodsDetail(params, showLoading=false) {
		try {
			let res = await postRequest(mallGoodsInfo, params)

			if (res.data.code == this.ERR_OK) {
				console.log(res.data.data)
				return res.data.data
			} else {
				this.t(res.data.msg)
				return false
			}
		}
		catch (err) {
			console.error(err)
		}

	}

	/**
	 * 添加购物车
	 * @params {String} goods_id    商品ID
	 * @params {String} num         商品数量
	 * @returns {Promise<*>}
	 * */
	/**
	 * 获取购物车数量
	 * @returns {Promise<*>}
	 * */
	async getCartNum() {
		try {
			let res = await getRequest(mallCart, {page: 1, limit: 9999})

			if (res.data.code == this.ERR_OK) {
				let data = res.data.data||[]
				return data.length||0
				/*if( !res.data.data || Array.isArray(res.data.data)){

					return 0
				}else{

					let num = 0;
					res.data.data.map(item=>{
						num+=item.list.length;
					})
					// return res.data.data.list.length
					// return res.data.data.length
					return num
				}*/
			} else {
				return false
			}
		}
		catch (err) {
			console.error(err)
		}

	}

	/**
	 * 正式提交订单
	 * @params {String}    ids           购物车id【多个用,隔开】ID
	 * @params {String}    address_id    收货地址id
	 * @params {String}    remark        备注/留言
	 * @returns {Promise<*>}
	 * */
	/**
	 * 换购正式提交订单
	 * @params {String}    address_id    收货地址id
	 * @params {String}    remark        备注/留言
	 * @returns {Promise<*>}
	 * */
	/**
	 * 拼购正式提交订单
	 * @params {String}    ids           购物车id【多个用,隔开】ID
	 * @params {String}    address_id    收货地址id
	 * @params {String}    remark        备注/留言
	 * @returns {Promise<*>}
	 * */
	/**
	 * 正式订单支付
	 * @params {String}    order_sn    订单号
	 * @returns {Promise<*>}
	 * */
}
