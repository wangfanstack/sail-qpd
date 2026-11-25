<template>
	<view style="width:100%;height:100%;background:#000"></view>
</template>
<script>
	var barcode = null;
	var codetype = 1;
	export default {
		data() {
			return {
				name: "", //要在扫码界面自定义的内容
				flash: false, //是否打开摄像头
				type: 1,
				Top: uni.getSystemInfoSync().statusBarHeight + "px"
			};
		},
		onLoad(option) {
			var pages = getCurrentPages();
			var page = pages[pages.length - 1];
			codetype = option.type;
			this.type = option.type;
			// #ifdef APP-PLUS
			//plus.navigator.setFullscreen(true); //全屏
			var currentWebview = page.$getAppWebview();
			this.createBarcode(currentWebview); //创建二维码窗口
			this.createView(currentWebview); //创建操作按钮及tips界面
			// #endif
		},
		onShow() {
			uni.setStorage({
				key: "register_code",
				data: ""
			});
		},
		methods: {
			// 创建二维码窗口
			createBarcode(currentWebview) {
				let that = this
				barcode = plus.barcode.create("barcode", [plus.barcode.QR], {
					top: "0",
					left: "0",
					width: "100%",
					height: "100%",
					scanbarColor: "#1161c9",
					position: "static",
					frameColor: "#1161c9"
				});
				barcode.onmarked = function(type, code) {
          //签到扫码
          if(that.type == 1) {
            uni.setStorageSync("signCode", code);
            uni.navigateBack({})
            return
          }
					if (that.type == 3) {
						uni.setStorageSync("transferCode", code);
						uni.navigateBack({})
						return
					}
					if (code && codetype == 0) {
						let str = code;
						let arr = str.split('?code=');
						if (arr[1]) {
							uni.setStorage({
								key: "register_code",
								data: arr[1]
							});
							setTimeout(()=>{
								uni.navigateBack();
							},200)
						}else{
							uni.setStorage({
								key: "register_code",
								data: code
							});
							setTimeout(()=>{
								uni.navigateBack();
							},200)
						}
					} else if (code && that.type == 9) {
						let str = code;
						let arr = str.split('?code=');
						if (arr[1]) {
							uni.setStorage({
								key: "invite_code",
								data: arr[1]
							});
              setTimeout(()=>{
                uni.navigateBack();
              },200)
						}else{
							uni.setStorage({
								key: "invite_code",
								data: str
							});
              setTimeout(()=>{
                uni.navigateBack();
              },200)
						}
					} else if (code) {
						let str = code;
						let arr = str.split('?code=');
						if (arr[1]) {
							uni.setStorage({
								key: "register_code",
								data: arr[1]
							});
							setTimeout(()=>{
								uni.redirectTo({
									url: "/pages/login/register?code=" + arr[1]
								});
							},200)
						}else{
							uni.setStorage({
								key: "register_code",
								data: code
							});
							setTimeout(()=>{
								uni.redirectTo({
									url: "/pages/login/register?code=" + code
								});
							},200)
						}
					}
				};

				barcode.setFlash(this.flash);
				currentWebview.append(barcode);
				barcode.start();
			},
			// 创建操作按钮及tips
			createView(currentWebview) {
				let that = this
				// 创建返回原生按钮
				var backVew = new plus.nativeObj.View(
					"backVew", {
						top: this.Top,
						left: "0px",
						height: "40px",
						width: "80px"
					},
					[{
						tag: "img",
						id: "backBar",
						src: "static/components/base-layout/back_white.png",
						position: {
							top: "6px",
							left: "5px",
							width: "26px",
							height: "26px"
						}
					}]
				);
				// 创建打开手电筒的按钮
				var scanBarVew = new plus.nativeObj.View(
					"scanBarVew", {
						top: "58%",
						left: "38%",
						height: "10%",
						width: "27%"
					},
					[{
							tag: "img",
							id: "scanBar",
							src: "static/scan/scanBar.png",
							position: {
								width: "28%",
								left: "36%",
								height: "30%"
							}
						},
						{
							tag: "font",
							id: "font",
							text: '轻触照亮',
							textStyles: {
								size: "10px",
								color: "#ffffff"
							},
							position: {
								width: "80%",
								left: "10%"
							}
						}
					]
				);
				// 创建展示类内容组件
				var content = new plus.nativeObj.View(
					"content", {
						top: this.Top,
						left: "0px",
						height: "100%",
						width: "100%"
					},
					[{
						tag: "font",
						id: "scanTitle",
						text: '扫一扫',
						textStyles: {
							size: "16px",
							color: "#ffffff"
						},
						position: {
							top: "0px",
							left: "0px",
							width: "100%",
							height: "40px"
						}
					}]
				);
				var open = new plus.nativeObj.View(
					"open", {
						top: this.Top,
						left: "0px",
						height: "40px",
						width: "100%"
					},
					[{
						tag: "font",
						id: "open",
						text: '相册',
						textStyles: {
							size: "14px",
							color: "#ffffff"
						},
						position: {
							top: "2px",
							right: "10px",
							width: "40px",
							height: "33px"
						}
					}]
				);
				backVew.interceptTouchEvent(true);
				scanBarVew.interceptTouchEvent(true);
				currentWebview.append(content);
				currentWebview.append(scanBarVew);

				currentWebview.append(open);
				currentWebview.append(backVew);
				backVew.addEventListener(
					"click",
					function(e) {
						//返回按钮
						uni.navigateBack();
						setTimeout(() => {
							barcode.close();
							plus.navigator.setFullscreen(false);
						}, 500);
					},
					false

				);
				open.addEventListener(
					"click",
					function(e) {
						uni.chooseImage({
							count: 1,
							sizeType: ["compressed"],
							sourceType: ["album"],
							success: function(res) {
								const path = res.tempFilePaths;
								plus.barcode.scan(
									path.toString(),
									function(type, code) {

										/*
										 *@type == 3时为转账页面本页的扫码
										 */
										if (that.type == 3) {
											uni.setStorageSync("transferCode", code);
                      setTimeout(()=>{
                        uni.navigateBack();
                      },200)
											return
										}

										if (code && codetype == 0) {
											let str = code;
											let arr = str.split('?code=');
											if (arr[1]) {
												uni.setStorage({
													key: "register_code",
													data: arr[1]
												});
                        setTimeout(()=>{
                          uni.navigateBack();
                        },200)
											}else{
												uni.setStorage({
													key: "register_code",
													data: code
												});
                        setTimeout(()=>{
                          uni.navigateBack();
                        },200)
											}
										} else if (code && that.type == 9) {
											let str = code;
											let arr = str.split('?code=');
											if (arr[1]) {
												uni.setStorage({
													key: "invite_code",
													data: arr[1]
												});
                        setTimeout(()=>{
                          uni.navigateBack();
                        },200)
											}else{
												uni.setStorage({
													key: "invite_code",
													data: str
												});
                        setTimeout(()=>{
                          uni.navigateBack();
                        },200)
											}
										} else if (code) {
											let str = code;
											let arr = str.split('?code=');
											if (arr[1]) {
                        setTimeout(()=>{
                          uni.redirectTo({
                            url: "/pages/login/register?code=" + arr[1]
                          });
                        },200)
											}else{
                        setTimeout(()=>{
                          uni.redirectTo({
                            url: "/pages/login/register?code=" + code
                          });
                        },200)
											}
										}

									},
									function(e) {
										this.showToast('识别失败');
										console.error("Scan failed: " + JSON.stringify(e));
									}
								);
							}
						});
					},
					false
				);
				var temp = this;
				scanBarVew.addEventListener(
					"click",
					function(e) {
						//点亮手电筒
						temp.flash = !temp.flash;
						if (temp.flash) {
							scanBarVew.draw([{
									tag: "img",
									id: "scanBar",
									src: "static/scan/yellow-scanBar.png",
									position: {
										width: "28%",
										left: "36%",
										height: "30%"
									}
								},
								{
									tag: "font",
									id: "font",
									text: '轻触照亮',
									textStyles: {
										size: "10px",
										color: "#ffffff"
									},
									position: {
										width: "80%",
										left: "10%"
									}
								}
							]);
						} else {
							scanBarVew.draw([{
									tag: "img",
									id: "scanBar",
									src: "static/scan/scanBar.png",
									position: {
										width: "28%",
										left: "36%",
										height: "30%"
									}
								},
								{
									tag: "font",
									id: "font",
									text: '轻触照亮',
									textStyles: {
										size: "10px",
										color: "#ffffff"
									},
									position: {
										width: "80%",
										left: "10%"
									}
								}
							]);
						}
						if (barcode) {
							barcode.setFlash(temp.flash);
						}
					},
					false
				);
			}
		},
		onBackPress() {
			// #ifdef APP-PLUS
			// 返回时退出全屏
			barcode.close();
			plus.navigator.setFullscreen(false);
			// #endif
		},
		onUnload() {
			plus.navigator.setFullscreen(false);
		}
	};
</script>

<style scoped>
</style>
