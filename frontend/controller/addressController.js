import {regionList, userAddressAdd, userAddressDelete, userAddressEdit, userAddressList} from "../api/";
import {getRequest, postRequest} from "../utils/net";
import commonController from './commonController'

export default new class addressController extends commonController  {
	constructor() {
	    super()
	}

	/**
	 * 获取地址列表
	 * @returns {Promise<*>}
	 * */
	async getAddressList() {
		try {
			let res = await getRequest(userAddressList,{page:1,limit:9000})
			if (res.data.code == this.ERR_OK) {
				return res.data.data || []
			} else {
				//this.t(res.data.msg)
				return false
			}
		}
		catch (err) {
			console.error('getAddressList', err)
		}

	}

	/**
	 * 返回默认地址
	 * @returns {Promise<*>}
	 * */
	 async getDefaultAddress() {
	 	try {
	 		let res = await getRequest(userAddressList,{page:1,limit:9000})
	 		if (res.data.code == this.ERR_OK) {
				const arr = res.data.data

				if (!arr || arr.length == 0) {
					return null
				}
				// 如果没有设置默认地址，则返回第一个地址
				let defaultAddress = arr.find(item => item.is_default == 1)
				if (defaultAddress) {
					return defaultAddress
				} else {
					return arr[0]
				}

	 		} else {
	 			//this.t(res.data.msg)
	 			return null
	 		}
	 	}
	 	catch (err) {
	 		console.error('getDefaultAddress', err)
	 	}

	 }


	/**
	 * 选择地区
	 * @param {Number} area_code 地区编码
	 * @returns {Promise<*>}
	 * */
	async getAreaList(params) {
		const {area_code, type} = params
		try {
			let res = await getRequest(regionList, {
				area_code,
				type,
			},true)

			if (res.data.code == this.ERR_OK) {
				return res.data.data
			} else {
				//this.t(res.data.msg)
				return false
			}
		}
		catch (err) {
			console.error('getAreaList', err)
		}

	}

	/**
	 * 新增地址
	 * @param {String}  shipping_name       收货人名字
	 * @param {Number}  shipping_tel        手机号
	 * @param {Number}  shipping_area       地区编码
	 * @param {String}  shipping_address    详细地址
	 * @param {String}  shipping_house      门牌号
	 * @param {Number}  is_default          设为默认(0否、1是)
	 * @returns {Promise<*>}
	 * */
	async addAddress(params) {
		try {
			let res = await postRequest(userAddressAdd, params, true)

			if (res.data.code == this.ERR_OK) {
				return true
			} else {
				this.t(res.data.msg)
				return false
			}
		}
		catch (err) {
			console.error('addAddress', err)
		}

	}

	/**
	 * 修改地址
	 * @param {String}  address_id       用户地址ID
	 * @param {String}  shipping_name       收货人名字
	 * @param {Number}  shipping_tel        手机号
	 * @param {Number}  shipping_area       地区编码
	 * @param {String}  shipping_address    详细地址
	 * @param {String}  shipping_house      门牌号
	 * @param {Number}  is_default          设为默认(0否、1是)
	 * @returns {Promise<*>}
	 * */
	async editAddress(params) {
		try {
			let res = await postRequest(userAddressEdit, params, true)

			if (res.data.code == this.ERR_OK) {
				return true
			} else {
				this.t(res.data.msg)
				return false
			}
		}
		catch (err) {
			console.error('addAddress', err)
		}

	}

	/**
	 * 删除地址
	 * @param {String}  address_id       用户地址ID
	 * @returns {Promise<*>}
	 * */
	async deleteAddress(params) {
		try {
			let res = await postRequest(userAddressDelete, params, true)

			if (res.data.code == this.ERR_OK) {
				return true
			} else {
				this.t(res.data.msg)
				return false
			}
		}
		catch (err) {
			console.error('deleteAddress', err)
		}

	}
}
