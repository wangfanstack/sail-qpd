
import {

} from "../api/index.js"

export default class commonController {
	constructor() {
		this.ERR_OK = 0
	}

	t(code='服务器错误') {
		uni.showToast({
			title: code,
			icon: "none"
		})
	}

}


//export default new withdrawController()
