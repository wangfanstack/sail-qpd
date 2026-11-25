<template>
  <view class="commodityEvaluation">
    <nav-bar :title="$t('分享')" @click-left="onClickLeft" fixed>
      <template v-slot:left>
        <image class="leftImg" src="/static/components/base-layout/back_black.png" />
      </template>
    </nav-bar>
    <view class="contBox" :style="{ height: posterHrpx + 'rpx' }">
      <swiper v-if="sceneList.length>0" class="imageContainer" @change="handleChange" :previous-margin="marginRpx + 'rpx'"
              :next-margin="marginRpx + 'rpx'" circular :key="marginRpx">
        <block v-for="(item,index) in sceneList" :key="index">
          <swiper-item class="swiperitem">

            <view class="itemImg" :class="currentIndex == index ? 'swiperactive': ''" :style="posterStyle" :ref="'shareCard' + index">
              <image :src="item.title_img.url" class="bgbox cover-img" mode="aspectFill" />
              <view class="share-overlay">
                <view class="qr-box">
                  <image :src="codeImg" v-if="codeImg" class="qr-code" />
                  <text class="qr-code-text">{{$t('邀请码')}}：{{code}}</text>
                </view>
                <view class="user-info">
                  <image :src="head_img" class="user-avatar" />
                  <text class="user-name">{{nick_name||formatPhoneNumber(mobile)}}</text>
                </view>
              </view>
            </view>
          </swiper-item>
        </block>
      </swiper>
    </view>
    <view class="footBox ag-ct jt-ct">
      <view class="item ag-ct" @click="copy(dns)">
        <image class="img" src="/static/image/erweimashare1.png" alt="" />
        <view class="txt">{{$t('分享链接')}}</view>
      </view>
      <view class="line" style="margin:0 40rpx"></view>
      <view class="item ag-ct" @click="eventSave">
        <image class="img" src="/static/image/erweimasave.png" alt="" />
        <view class="txt">{{$t('保存图片')}}</view>
      </view>
      <!-- <view class="item ag-ct" @click="$showToast('暂未开放')">
          <image class="img" src="/static/img/erweimasave.png" alt="" />
          <view class="txt">保存图片</view>
      </view> -->
      <!--      <view class="line"></view>-->
      <!--      <view class="item ag-ct" @click="shareHaiBao">-->
      <!--        <image class="img" src="/static/img/erweimashare2.png" alt="" />-->
      <!--        <view class="txt">{{$t('分享海报')}}</view>-->
      <!--      </view>-->
    </view>

    <view class="ecode" style="position: absolute;left: -100%">
      <canvas canvas-id="qrcode" style="width: 150px;margin: 0 auto;" />
    </view>

    <canvasdrawer :painting="painting" @getImage="eventGetImage" />
  </view>
</template>

<script>
import {
  dnsLink, bannerList, getUserInfo
} from "../../api"
import QR from "../../utils/wxqrcode.js";
import uQRCode from "../../utils/uqrcode.js"; //完美解决生成超长字符的二维码
import { getRequest } from '@/utils/net'
import { checkPrivacy } from '@/utils/utils'
export default {
  data() {
    return {
      height: (uni.getSystemInfoSync().windowHeight - (uni.getSystemInfoSync().statusBarHeight + 44) + 'px'),
      top: uni.getSystemInfoSync().statusBarHeight + 44 + 'px',
      sceneList: [], //背景图
      currentIndex: 0,
      codeImg: "", //二维码图片
      code: "", //邀请码
      dns: "", //H5注册链接
      imgUrl: "", //图片域名
      load: 0,
      a: 0, //防止第一次切换出现保存图片成功的提示
      ad_level: 0, //用户等级
      level: '', //用户等级
      mobile: '', //手机号
      username: '', //名称
      nick_name: '', //昵称
      head_img: '',
      maker_level_name: "", //用户新等级 2022-03-07
      // 海报比例 900:1885，按屏幕可用高度自适应计算宽高（rpx）
      posterWrpx: 600,
      posterHrpx: 1257,
      // swiper 左右露出宽度，动态计算使 slide 宽度贴合海报
      marginRpx: 50,
      painting: {},
      shareImage: ''
    }
  },
  computed: {
    // 海报保持 900:1685 比例，宽高由屏幕可用空间计算，避免变形
    posterStyle() {
      return {
        width: this.posterWrpx + 'rpx',
        height: this.posterHrpx + 'rpx'
      }
    }
  },
  onLoad() {
    this.calcPosterSize();
  },
  onResize() {
    this.calcPosterSize();
  },
  onShow() {
    this.getData();
    this.a = 0
  },
  methods: {
    // 根据屏幕可用高度计算海报尺寸，保持 900:1685 比例不变形
    calcPosterSize() {
      try {
        const sys = uni.getSystemInfoSync();
        const screenW = sys.windowWidth; // px
        const screenH = sys.windowHeight; // px
        const statusBar = sys.statusBarHeight || 0;
        const navH = statusBar + 44; // 导航栏高度(px)
        const footRpx = 170; // 底部操作栏 + 间距 估算
        const footPx = footRpx * screenW / 750;
        const padPx = 40; // 上下留白
        const availH = screenH - navH - footPx - padPx;
        const ratio = 1885 / 900; // 海报高/宽
        // 等间距布局：
        // 边距(margin) = 露出宽度 + 间距/2
        // 露出宽度 = 2*margin + 海报宽度/2 - 375
        const visibleRpx = 60; // 两侧海报最小露出宽度
        const gapRpx = 40; // 主海报与两侧海报的间距

        // 按目标露出/间距计算的海报宽度
        let targetPosterRpx = 750 - 2 * visibleRpx - 2 * gapRpx;

        // 按可用高度计算最大海报宽度
        let maxWidthPx = availH / ratio;
        let maxPosterRpx = Math.round(maxWidthPx * 750 / screenW);

        // 实际海报宽度：不能超过高度限制
        let posterWidthRpx = Math.min(targetPosterRpx, maxPosterRpx);

        // 根据实际海报宽度计算 swiper margin，使 active slide 宽度 = 海报宽度 + 2*gap
        let marginRpx = Math.round((750 - posterWidthRpx - gapRpx) / 2);

        // 计算海报高度
        let hPx = posterWidthRpx * screenW / 750 * ratio;

        this.posterWrpx = posterWidthRpx;
        this.posterHrpx = Math.round(hPx * 750 / screenW);
        this.marginRpx = marginRpx;
      } catch (e) {
        // 计算失败时保留默认值
      }
    },
    formatPhoneNumber(phoneNumber) {
      const regex = /(\d{3})(\d{4})(\d+)/;
      const matches = regex.exec(phoneNumber);
      if (matches) {
        return `${matches[1]}****${matches[3]}`;
      }
      return phoneNumber;
    },
    // 生成二维码（完美解决生成超长字符的二维码）
    creactuQRCode(code) {
      uQRCode.make({
        canvasId: 'qrcode',
        componentInstance: this,
        text: code,
        size: 150,
        margin: 0,
        backgroundColor: '#ffffff',
        foregroundColor: '#000000',
        fileType: 'jpg',
        errorCorrectLevel: uQRCode.errorCorrectLevel.H,
        success: res => {
          this.codeImg = res;
        }
      })
    },
    onClickLeft() {
      uni.navigateBack();
    },
    //切换轮播
    handleChange(e) {
      this.currentIndex = e.detail.current;
      this.shareImage = "";
      this.a++;
      if (this.a > 1) {
        this.load = 1;
      }
    },
    //生成二维码
    creactQRCode(val) {
      this.codeImg = QR.createQrCodeImg(val, {
        size: parseInt(300)
      });
    },
    //生成海报
    shareHaiBao() {
      uni.showToast({
        title: this.$t("暂未开放"),
        icon: "none"
      })
    },
    //复制
    copy(val) {
      var that = this;
      uni.setClipboardData({
        data: val,
        success: function() {
          uni.showToast({
            title: that.$t('复制成功'),
            icon: "success"
          });
        },
        fail: function() {
          uni.showToast({
            title: that.$t('复制失败'),
            icon: "none"
          });
        }
      });
    },
    // 测量文本宽度（H5 用 canvas，非 H5 按字符估算）
    measureTextWidth(text, fontSize) {
      // #ifdef H5
      try {
        const canvas = document.createElement('canvas');
        const ctx = canvas.getContext('2d');
        ctx.font = `${fontSize}px sans-serif`;
        return ctx.measureText(text).width;
      } catch (e) {
        return text.length * fontSize * 0.6;
      }
      // #endif
      // #ifndef H5
      let width = 0;
      for (let i = 0; i < text.length; i++) {
        width += (text.charCodeAt(i) > 127) ? fontSize : fontSize * 0.6;
      }
      return width;
      // #endif
    },
    // H5 下将图片转为 base64，避免 canvas 跨域污染；失败返回原 url
    async getImageBase64(url) {
      // #ifdef H5
      return new Promise((resolve) => {
        const img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = () => {
          try {
            const canvas = document.createElement('canvas');
            canvas.width = img.naturalWidth || img.width;
            canvas.height = img.naturalHeight || img.height;
            const ctx = canvas.getContext('2d');
            ctx.drawImage(img, 0, 0);
            resolve(canvas.toDataURL('image/png'));
          } catch (e) {
            resolve(url);
          }
        };
        img.onerror = () => resolve(url);
        img.src = url;
      });
      // #endif
      // #ifndef H5
      return url;
      // #endif
    },
    // H5 下将背景图按 cover 模式裁剪到目标比例，使保存图与预览一致
    async getCoverImageBase64(url, targetWidth, targetHeight) {
      // #ifdef H5
      return new Promise((resolve) => {
        const img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = () => {
          try {
            const imgW = img.naturalWidth || img.width;
            const imgH = img.naturalHeight || img.height;
            const targetAspect = targetWidth / targetHeight;
            const imgAspect = imgW / imgH;
            let sx, sy, sWidth, sHeight;
            if (imgAspect > targetAspect) {
              sHeight = imgH;
              sWidth = imgH * targetAspect;
              sx = (imgW - sWidth) / 2;
              sy = 0;
            } else {
              sWidth = imgW;
              sHeight = imgW / targetAspect;
              sx = 0;
              sy = (imgH - sHeight) / 2;
            }
            const canvas = document.createElement('canvas');
            canvas.width = targetWidth;
            canvas.height = targetHeight;
            const ctx = canvas.getContext('2d');
            ctx.drawImage(img, sx, sy, sWidth, sHeight, 0, 0, targetWidth, targetHeight);
            resolve(canvas.toDataURL('image/png'));
          } catch (e) {
            resolve(url);
          }
        };
        img.onerror = () => resolve(url);
        img.src = url;
      });
      // #endif
      // #ifndef H5
      return url;
      // #endif
    },
    //保存图片（使用 canvasdrawer 声明式绘制，规避跨域/偏移问题）
    async eventSave() {
      //敏感权限，需要先判断隐私同意
      const agree = await checkPrivacy();
      if (!agree) return;
      if (!this.sceneList.length) {
        uni.showToast({ title: this.$t('暂无海报'), icon: 'none' });
        return;
      }
      this.load = 1;
      uni.showLoading({
        title: '',
        mask: true
      });
      const item = this.sceneList[this.currentIndex] || {};
      const bgUrl = (item.title_img && item.title_img.url) || '/static/image/baise.png';
      // 使用与预览 swiper 一致的尺寸（rpx 直接作为 canvas px 单位，保持比例）
      const W = this.posterWrpx;
      const H = this.posterHrpx;
      // 计算底部信息区各元素位置，与 .share-overlay 的 DOM 结构一致
      const qrBoxPadding = 10;
      const qrMarginTop = 14;
      const qrSize = 180;
      const qrTextMarginTop = 10;
      const qrTextFontSize = 22;
      const qrTextHeight = qrTextFontSize * 1.4;
      const qrBoxHeight = qrBoxPadding * 2 + qrMarginTop + qrSize + qrTextMarginTop + qrTextHeight;
      const qrBoxWidth = 230;
      const userInfoMarginTop = 16;
      const avatarSize = 40;
      const overlayPaddingBottom = 40;
      const overlayHeight = qrBoxHeight + userInfoMarginTop + avatarSize + overlayPaddingBottom;
      const cardTop = H - overlayHeight;
      const qrTop = cardTop + qrBoxPadding + qrMarginTop;
      const qrTextTop = qrTop + qrSize + qrTextMarginTop;
      const userInfoTop = cardTop + qrBoxHeight + userInfoMarginTop;
      const avatarTop = userInfoTop;
      const nameFontSize = 28; // 与预览 .user-name 14px 等比例
      const nameText = this.nick_name || this.formatPhoneNumber(this.mobile);
      const nameWidth = this.measureTextWidth(nameText, nameFontSize);
      const avatarLeft = (W - avatarSize - 10 - nameWidth) / 2;
      const nameLeft = avatarLeft + avatarSize + 10;
      const nameTop = avatarTop + (avatarSize - nameFontSize) / 2;
      // H5 下预先把背景图 cover 裁剪、头像转 base64，避免跨域与拉伸
      const [finalBgUrl, finalAvatarUrl] = await Promise.all([
        this.getCoverImageBase64(bgUrl, W, H),
        this.getImageBase64(this.head_img)
      ]);
      this.painting = {
        width: W,
        height: H,
        clear: true,
        views: [
          // 背景图（cover 裁剪，与预览 object-fit: cover 一致）
          {
            type: 'image',
            url: finalBgUrl,
            top: 0,
            left: 0,
            width: W,
            height: H
          },
          // 底部白色卡片（二维码容器）
          {
            type: 'rect',
            background: '#ffffff',
            top: cardTop,
            left: (W - qrBoxWidth) / 2,
            width: qrBoxWidth,
            height: qrBoxHeight,
            borderRadius: 10
          },
          // 二维码
          {
            type: 'image',
            url: this.codeImg,
            top: qrTop,
            left: (W - qrSize) / 2,
            width: qrSize,
            height: qrSize
          },
          // 邀请码
          {
            type: 'text',
            content: this.$t('邀请码') + '：' + this.code,
            fontSize: qrTextFontSize,
            color: '#333333',
            textAlign: 'center',
            bolder: true,
            top: qrTextTop,
            left: W / 2
          },
          // 头像
          {
            type: 'image',
            url: finalAvatarUrl,
            top: avatarTop,
            left: avatarLeft,
            width: avatarSize,
            height: avatarSize,
            borderRadius: avatarSize / 2
          },
          // 昵称
          {
            type: 'text',
            content: nameText,
            fontSize: nameFontSize,
            color: '#000000',
            textAlign: 'left',
            bolder: true,
            top: nameTop,
            left: nameLeft
          }
        ]
      };
    },
    // canvasdrawer 绘制完成回调
    eventGetImage(event) {
      const { tempFilePath, errMsg } = event;
      if (errMsg === 'canvasdrawer:ok') {
        this.shareImage = tempFilePath;
        this.painting = {};
      }
      if (this.load === 1) {
        uni.hideLoading();
        const that = this;
        if (errMsg === 'canvasdrawer:ok') {
          // #ifdef H5
          const link = document.createElement('a');
          link.download = 'share_poster.png';
          link.href = this.shareImage;
          link.click();
          uni.showToast({
            title: that.$t('保存图片成功'),
            icon: 'success',
            duration: 2000
          });
          that.load = 0;
          // #endif
          // #ifndef H5
          uni.saveImageToPhotosAlbum({
            filePath: this.shareImage,
            success() {
              uni.showToast({
                title: that.$t('保存图片成功'),
                icon: 'success',
                duration: 2000
              });
              that.load = 0;
            },
            fail() {
              uni.showToast({
                title: that.$t('保存图片失败'),
                icon: 'none'
              });
              that.load = 0;
            }
          });
          // #endif
        } else {
          uni.showToast({
            title: this.$t('生成图片失败'),
            icon: 'none'
          });
          this.load = 0;
        }
      }
    },

    //获取用户信息数据
    getData() {
      let params = {
        type: 1
      };
      getRequest(bannerList, params).then((res) => {
        if (res.data.code == 0) {
          this.sceneList = res.data.data||[];
        } else {
          uni.showToast({
            title: res.data.msg,
            icon: "none"
          });
        }
      });
      getRequest(getUserInfo).then((res) => {
        if (res.data.code == 0) {
          let info = res.data.data.info;
          this.code = info.orange_key; //邀请码
          this.mobile = info.mobile; //电话号码
          this.username = info.username;
          this.nick_name = info.nick_name;
          this.head_img = info.head_img&&info.head_img.url?info.head_img.url:'/static/image/head.png'; //用户头像 暂时没有

					getRequest(dnsLink).then((res) => {
						if (res.data.code == 0) {
							this.dns = res.data.data.h5_register + "?code=" + this.code;
							this.creactuQRCode(this.dns);
						} else {
							uni.showToast({
								title: res.data.msg,
								icon: "none"
							});
						}
					});
				} else {
					uni.showToast({
						title: res.data.msg,
						icon: "none"
					});
				}
			});
		}
	}
};
</script>
<style lang="less" scoped>
//.op0{
//  opacity: 0!important;
//}
//.op1{
//  opacity: 1!important;
//}
.ellipsis {
  overflow: hidden;
  text-overflow: ellipsis;
  display: -webkit-box;
  -webkit-line-clamp: 1;
  -webkit-box-orient: vertical;
  word-break: break-all;
}

.ellipsis2 {
  word-break: break-all;
  white-space: nowrap;
}

.commodityEvaluation {
  // background: #082768;
  //background-position: bottom;
  //background-size: cover;
  //background-repeat: no-repeat;
  width: 100%;
  height: 100%;

  //overflow: hidden;
  .contBox {
    box-sizing: border-box;
    /*padding-top: 20px;*/
    position: absolute;
    width: 100%;
    top: 50%;
    transform: translateY(-54%);
    height: 1000rpx;

    // 3D轮播样式
    .imageContainer {
      width: 100%;
      /* height: 500rpx; */
      /* background: #000; */
      height: 100%;
    }

    .swiperitem {
      /* height: 500rpx; */
      height: 255upx;
      padding: 0upx 20upx;
      box-sizing: border-box;
      position: relative;

      .swiperText {
        display: flex;
        flex-direction: column;
        align-items: center;
        position: absolute;
        top: 56upx;
        left: 51upx;
        z-index: 998;
        width: 162upx;
        height: 163upx;
        background: rgba(255, 255, 255, 1);
        border-radius: 8upx;
        padding: 10upx;

        .name {
          font-size: 26upx;
          font-weight: 500;
          color: rgba(253, 57, 91, 1);
          line-height: 37upx;
          margin-bottom: 10upx;
        }

        .zq,
        .cz {
          font-size: 20upx;
          color: rgba(253, 57, 91, 1);
          line-height: 35upx;
        }

        .addNl {
          width: 120upx;
          height: 26upx;
          background: rgba(253, 57, 91, 1);
          border-radius: 13upx;
          font-size: 20upx;
          font-weight: 500;
          color: rgba(255, 255, 255, 1);
          text-align: center;
          line-height: 26upx;
          margin-top: 10upx;
        }

      }
    }

    .itemImg {
      position: absolute;
      left: 50%;
      transform: translateX(-50%);
      width: 95%;
      z-index: 5;
      opacity: 0.7;
      top: 5%;
      box-shadow: 0px 4upx 15upx 0px rgba(153, 153, 153, 0.24);
      border-radius: 40rpx;

      .codeBox {
        position: absolute;
        bottom: 0rpx;
        width: 70%;
        left: 15%;
        /*width: 64%;*/
        /*left: 18%;*/
        overflow: hidden;
        border-radius: 20rpx;
        box-sizing: border-box;
        padding: 0rpx 30rpx 36rpx;

        .codebg {
          background-repeat: no-repeat;
          background-size: 100% 100%;
          height: 320rpx;

          .img {
            width: 260rpx;
            height: 260rpx;
          }
        }

        .box {
          margin-bottom: 4rpx;

          .txt {
            color: #000100;
            margin: 16rpx 0;
            font-size: 32rpx;
          }

          .fot {
            background: #fff;
            border-radius: 40rpx;
            padding: 6rpx 32rpx;

            .code {
              color: #323232;
              font-size: 30rpx;
              font-weight: bolder;
            }

            .copyBox {
              /*width: 60rpx;*/
              /*height: 60rpx;*/
              margin-left: 16rpx;

              .copy {
                width: 30rpx;
                height: 30rpx;
              }
            }
          }
        }
      }
    }

    .newImg {
      background-repeat: no-repeat;
      background-size: 100% 100%;
    }

    .swiperactive {
      /*width: 90%;*/
      opacity: 1;
      z-index: 10;
      top: 0%;
      transition: all .2s ease-in 0s;
    }

    .zhankai {
      text-align: center;

      .iconfont {
        margin-left: 10upx;
      }
    }
  }

  .footBox {
    position: absolute;
    width: 86%;
    bottom: 50rpx;
    background: #fff;
    border-radius: 10rpx;
    left: 7%;

    .item {
      /*flex: 1;*/
      padding: 20rpx;

      .img {
        width: 40rpx;
        height: 40rpx;
        margin-right: 20rpx;
      }

      .txt {
        color: #000000;
      }
    }

    .line {
      height: 40rpx;
      width: 1px;
      background: #eeeeee;
    }
  }
}

.bgbox {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
  border-radius: 40rpx;
}

.share-overlay {
  position: absolute;
  bottom: 0;
  left: 0;
  right: 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  padding-bottom: 40rpx;
  z-index: 100;

  .qr-box {
    width: 210rpx;
    background: #fff;
    border-radius: 10rpx;
    padding: 10rpx;
    display: flex;
    flex-direction: column;
    align-items: center;
    box-shadow: 0 4rpx 12rpx rgba(0, 0, 0, 0.1);

    .qr-code {
      width: 180rpx;
      height: 180rpx;
      margin-top: 14rpx;
    }

    .qr-code-text {
      font-size: 22rpx;
      color: #333;
      margin-top: 10rpx;
      font-weight: 500;
    }
  }

  .user-info {
    display: flex;
    align-items: center;
    margin-top: 16rpx;

    .user-avatar {
      width: 40rpx;
      height: 40rpx;
      border-radius: 50%;
      margin-right: 10rpx;
    }

    .user-name {
      font-size: 14px;
      font-weight: 600;
      color: #333;
    }
  }
}
</style>
