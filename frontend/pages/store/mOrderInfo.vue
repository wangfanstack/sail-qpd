<template>
  <view class="">
    <nav-bar title="订单详情" @click-left="$back" fixed>
      <template v-slot:left>
        <image src="/static/components/base-layout/back_black.png" class="leftImg" />
      </template>
    </nav-bar>
    <view class="box">
      <view class="header-d">
        <view class="top">
          <image class="img-l" src="/static/icon/wait.png" />
          <view class="txt-r">
            <!--	-->
            {{data.used_name}}（{{data.pay_info&&data.pay_info.status&&data.pay_info.status==5?'审核失败':data.status_name}}）
          </view>
        </view>
        <view class="u-red-color u-m-t-20 u-m-b-10 u-p-l-60 u-p-r-60 u-text-left u-flex u-col-top" v-if="data.pay_info&&data.pay_info.status&&data.pay_info.status==5">
          <view style="word-break: keep-all;">原因：</view>
          <view>{{data.pay_info.about}}</view>
        </view>
      </view>

      <!--虚拟点卡隐藏地址-->
      <view class="body" style="margin-top: 0">
        <view class="minbox-t">
          <view class="img-o">
            <image class="img" src="/static/img/dz.png" />
          </view>

          <view class="box-o">
            <view class="top">{{data.shipping_name||''}} {{data.shipping_tel||''}}</view>
            <view class="bottom">地址：{{data.shipping_area+data.shipping_address+data.shipping_house}}</view>
          </view>
        </view>
      </view>

      <view class="body">
        <view class="minbox-c u-p-t-10">
          <!--					<view class="top">
                      <view class="left" v-if="data.area_code!='health'&&data.area_code!='task'"
                        @click="goPage('/pages/shop/shop?id=' + data.shop.id)">
                        <image class="img-l" src="/static/mall/s_shop.png" />
                        <view class="txt">{{data.shop.name}}</view>
                        <text class="mintxt" v-if="data.shop.type == 1">自营</text>
                        <text class="arrow-a" style="margin: 0;"></text>
                      </view>
                    </view>-->
          <view class="center">
            <view class="item" v-for="(itm, ind) in data.order_goods" :key="ind" @click="operate(8, itm)">
              <view class="item-img cover-img" :style="{backgroundImage: 'url('+$goodsImgMt(itm.goods_image)+')'}">
              </view>

              <view class="item-box">
                <view class="box-l">
                  <view class="txt-t">{{itm.goods_name}}</view>
                  <template v-if="data.discount">
                    <view v-if="data.discount.redeem_type==0&&data.discount.discount>0" class="dre">
                      {{data.discount.name}} <text
                        v-if="data.discount.discount>0&&data.discount.discount<10">({{parseFloat(data.discount.discount)+'折'}})</text>
                    </view>
                    <text v-else-if="data.discount.name" class="dre">{{data.discount.name}}</text>
                  </template>
                  <view class="txt-c">{{itm.key_name}}</view>
                  <view class="u-flex u-m-t-10">
                    <text class="pro-dre-coin"
                          v-if="itm.pv_v&&parseFloat(itm.pv_v)>0">PV {{parseFloat(itm.pv_v)}}</text>
                  </view>
                </view>
                <view class="box-r">
                  <view class="txt-t">¥{{parseFloat(itm.price)}}</view>
                  <view class="txt-c" v-if="parseFloat(itm.market_price) > parseFloat(itm.price)">
                    ¥{{parseFloat(itm.market_price)}}</view>
                  <view class="txt-d">
                    x{{itm.quantity}}
                    <text style="margin-left: 10rpx;white-space: nowrap;"
                          v-if="itm.ship_quantity>0">(已发货{{itm.ship_quantity}}件)</text>
                  </view>
                </view>
              </view>
            </view>
            <view class="item-foot">
              共{{data.quantity}}件商品 合计:
              <text class="u-price-color u-m-l-10 u-m-r-10 u-font-30 uni-bold">
                ¥{{parseFloat(data.total)}}
              </text>
            </view>
          </view>
        </view>
      </view>
      <view class="body u-p-t-20 u-p-b-10">
        <view class="minbox-d">
          <view class="left txt">订单编号：</view>
          <view class="right txt" style="font-weight: 700;">{{data.order_sn}}</view>
        </view>
        <view class="minbox-d">
          <view class="left txt">下单时间：</view>
          <view class="right txt" style="font-weight: 700;">
            {{data.create_time}}
          </view>
        </view>
        <view class="minbox-d">
          <view class="left txt">使用时间：</view>
          <view class="right txt" style="font-weight: 700;">
            {{data.used_time}}
          </view>
        </view>

        <view class="u-p-t-10" v-if="data.status!==0||data.pay_info.status==1||data.pay_info.status==5">
          <view class="minbox-d">
            <view  class="left txt" >支付方式：</view>
            <view class="right txt" style="font-weight: 700;">
              {{data.payment_name}}
            </view>
          </view>
          <view v-if="voucher" class="u-m-l-20 u-m-r-20" style="border-bottom: 2rpx solid #f1f1f1;">
            <view class="account-image" :style="'background-image:url(' + voucher + ')'" @click="showPreviewImage(voucher)"></view>
          </view>
        </view>
        <view class="minbox-d">
          <view class="left txt" style="border-bottom: 2rpx solid #f1f1f">配送方式：</view>
          <view class="right txt"
                style="border-bottom: 2rpx solid #f1f1f1;font-weight: 700;">
            {{
              data.postage_type == -1?"到付":
                  data.postage_type == 0?"包邮":
                      data.postage_type == 1?"不包邮":
                          ""
            }}
          </view>
        </view>
        <view class="minbox-d">
          <view class="left txt">商品总额</view>
          <view class="right txt" style="text-align: right;font-weight: 700;">¥{{parseFloat(data.total)}}
          </view>
        </view>
        <view class="minbox-d" v-if="data.area_code=='exchange'&&data.ex_points>0&&data.money>0">
          <view class="left txt" style="width: 10em;">
            {{data.discount.coin_name}}抵扣
          </view>
          <view class="right txt" style="text-align: right;font-weight: 700;">
            -{{data.ex_type==15?parseFloat(data.ex_points)+data.discount.coin_name:"¥"+parseFloat(data.ex_finish)}}
          </view>
        </view>
        <view class="minbox-d" v-if="data.deduction_name">
          <view class="left txt">{{data.deduction_name}}抵扣</view>
          <view class="right txt" style="text-align: right;font-weight: 700;">
            ¥{{parseFloat(data.deduction_amount)}}</view>
        </view>
        <view class="minbox-d">
          <view class="left txt">运费</view>
          <view class="right txt" style="text-align: right;font-weight: 700;">
            ¥{{parseFloat(data.postage)}}</view>
        </view>
        <view class="minbox-d">
          <view class="left txt">买家留言</view>
          <view class="right txt" style="font-weight: 700;">{{data.remarks}}</view>
        </view>

        <view class="u-p-b-10 u-p-t-10 u-p-l-20 u-p-r-20 u-flex u-row-right u-flex"
              style="text-align: right;" v-if="data.area_code!='health' && data.status_cx==0">
          <view class="u-font-26">{{(data.status==0||data.status==1)?"需付款":"已付款"}}：</view>
          <view class="u-price-color uni-bold u-font-30" v-if="data.area_name == '盲盒'">0</view>
          <view class="u-price-color uni-bold" v-else>
            <!--						<view class="u-m-l-5 u-font-30" v-if="data.fact_finish">
                          {{data.fact_finish}}
                        </view>-->
            <view>
              <view class="u-font-30" v-if="(data.pay_info.payment>99||data.status==0)">
                ¥{{parseFloat(data.finish)}}
              </view>
              <view class="u-m-l-5 u-font-30" v-else>
                {{parseFloat(data.finish)}} {{data.payment_name}}
              </view>
            </view>
          </view>
        </view>
      </view>

      <view class="foot" v-if="data.used==0">
        <view class="btns1 defaultBtn" @tap="showPop" >确认使用</view>
      </view>

      <uni-popup ref="task" type="center" :mask-click="true">
        <view class="tipPup">
          <view class="tipPup-top-nl">温馨提示</view>
          <view class="tipPup-center u-text-center">
            <view>是否确认使用?</view>
          </view>
          <view class="tipPup-btn">
            <view class="tipPup-btn tipPup-cancel" @tap="closePop">取消</view>
            <view class="tipPup-btn tipPup-confirm" @tap="operate()">确认</view>
          </view>
        </view>
      </uni-popup>
    </view>
  </view>

</template>

<script>
import {
  storeMemberOrderInfo,storeOrderUse
} from "../../api/";
import {goCustomer} from "../../utils/customer";
import { getRequest, postRequest } from '@/utils/net'
export default {
  components: {
  },
  data() {
    return {
      pdTop: (uni.getSystemInfoSync().statusBarHeight + 10) * 2 + 'rpx',
      padtop: uni.getSystemInfoSync().statusBarHeight + uni.upx2px(30) + 'px',
      heightTop: 0,
      data: {
        shipping_name: "", // 收件人
        shipping_tel: "", // 收件人手机号
        shipping_area: "", // 地区
        shipping_address: "", // 地址
        shipping_house: "", // 楼栋门牌号
        total: "0.00", // 订单总金额
        quantity: 0, // 总数量
        // area_code: "", // 订单类型
        status: 0, // 订单状态status:'订单状态（0未付款 1已付款待审核 2已付款待发货 3已发货 4已收货）
        status_cx: 0, // 取消订单状态
        orderGoods: [],
        order_sn: "", // 订单号
        merge_order_no: "", // 支付订单号
        create_time: "", // 创建时间
        payment: 0, // 支付方式（1余额 2支付宝 3微信）
        money: "0.00", // 支付金额
        postage: "0.00", // 邮费
        finish: "0.00", // 实付金额
        area_code: "", // 所属区域(common普通商品， exchange换购商品， health组合六将， joint拼购商品， vip尊享商品)
        remarks: "", // 留言
        is_comment: 0, //评价状态
        shop: {
          id: "",
          name: "",
          type: 0,
        },
        discount: {
          coin_id: 0,
          discount: "",
          coin_name: "",
        },
        ex_type: 0,
        ex_points: "",
        ex_finish: "",
        status_pg_name: "", //拼购状态描述
        status_win: 0, //拼中状态（0。未拼中， 1.已拼中）
        type: 0,
        trade_status: [],
        fact_finish: '',
        order_goods:[],//订单商品
        point_list:[],//点卡列表

        pay_info:{
          status:'',//status：支付状态【0待支付、1待审核、2已支付、3取消支付、4已退款、5审核失败】
        }
      },
      order_id: 0,
      num: function(e = "0.00", type) {
        return e.split(".")[type]
      },
      popShow: false,
      shopName: "",
      type: 0,
      expire_time: 0,
      timeClear: null,
      tmOut: 0,
      detailPop: false,
      showType: function(e = "") {
        return `${e.slice(0, 4)}......${e.slice(e.length - 4)}`
      },
      datas: {
        address: "",
        tokenid: "",
        standard: "",
        blockchain: "",
      },
      goods_name: "",
      path: "",

      voucher: '',//凭证
    }
  },

  computed: {

  },

  onLoad(e) {
    this.order_id = e.id;
  },

  onShow() {
    this.getInfo();
    clearInterval(this.timeClear);
  },

  onPageScroll(e) {
    this.heightTop = e.scrollTop;
  },

  onHide() {
    clearInterval(this.timeClear);
  },

  onUnload() {
    clearInterval(this.timeClear);
  },

  onBackPress(options) {
    if (options.from === 'navigateBack') return false;
    this.back();
    return true;
  },

  methods: {
    //预览图片
    showPreviewImage(img) {
      uni.previewImage({
        urls: [img]
      });
    },
    showPop() {
      this.$refs.task.open();
    },
    closePop() {
      this.$refs.task.close();
    },
    goCustomer,
    goKeFu(){
      let goods=this.data.order_goods[0]
      let productInfo = {
        isProduct:true,
        store_name:goods.goods_name||'',
        image:goods.goods_image&&goods.goods_image.url?goods.goods_image.url:'' ,
        order_id:this.data.order_sn,
        create_time:this.data.create_time,
        total_num:this.data.quantity,
        pay_price:parseFloat(this.data.total),
      }
      this.goCustomer(productInfo)
    },
    copy(mgs) {
      uni.setClipboardData({
        data: mgs,
        success: function() {
          uni.showToast({
            title: "复制成功"
          });
        },
        fail: function() {
          uni.showToast({
            title: "复制失败",
            icon: "none"
          });
        }
      });
    },
    getInfo() {
      const param = {
        order_id: this.order_id,
      }
      getRequest(storeMemberOrderInfo, param).then(({data: {code, data, msg}}) => {
        if (code == 0) {
          this.data = data;
          this.voucher = data.pay_info&&data.pay_info.payment_info&&data.pay_info.payment_info.voucher&&data.pay_info.payment_info.voucher.url?data.pay_info.payment_info.voucher.url:'';
          if (data.point_list&&data.point_list.length>0){
            this.showOpen = false
          }
          if (data.re_now_time < data.re_cancel_time && data.status == 0 && data.status_cx == 0) {

            this.expire_time = parseInt((data.re_cancel_time - data.re_now_time) / 1000);
            if (this.expire_time > 0 && !data.fact_finish) {
              this.timeClear = setInterval(() => {
                this.formatDate();
              }, 1000);
            }
          }
        } else {
          uni.showToast({
            title: msg,
            icon: "none",
          })
        }
      })
    },
    operate() {
      postRequest(storeOrderUse, {order_id: this.order_id}).then(({data: {code, data, msg}}) => {
        if (code === 0) {
          uni.showToast({
            title: "使用成功",
          })
          this.closePop();
          this.getInfo();

        } else {
          uni.showToast({
            title: msg,
            icon: "none",
          });
        }
      });
    },
    goPage(url) {
      uni.navigateTo({
        url: url
      })
    },
  },
}
</script>

<style lang="less">
.bankBox {
  width: 652rpx;
  background: #FFFFFF;
  border-radius: 20rpx;
  box-sizing: border-box;
  padding: 0 10rpx 40rpx;

  .title {
    padding: 30rpx 0;
    font-size: 34rpx;
    font-weight: 500;
    border-bottom: 1px solid #f0f0f0;
  }

  .cont {
    box-sizing: border-box;
    padding: 30rpx 30rpx 0rpx;
    max-height: 800rpx;

    .item {
      padding: 10rpx 0;

      .txt,
      .num {
        font-size: 30rpx;
      }

      .num {
        flex: 1;
        text-align: right;
        margin-left: 60rpx;
        word-break: break-all;
      }
    }

    .cbox {
      margin: 50rpx 0 60rpx;
      flex-wrap: wrap;

      .code {
        width: 164rpx;
        height: 126rpx;
        border: 1px dashed #f0f0f0;
        margin-right: 20rpx;
        margin-bottom: 20rpx;
      }
    }
  }

  .foot {
    .btn {
      width: 228rpx;
      height: 80rpx;
      background: #FFFFFF;
      border: 1px solid #666666;
      border-radius: 40rpx;
      font-size: 30rpx;
      font-weight: 500;
    }
  }
}

.box {
  padding: 0 16rpx 120rpx;

  .header {
    display: flex;
    justify-content: space-between;
    align-items: center;

    .img {
      width: 46rpx;
      height: 46rpx;
      padding: 2rpx;
    }
  }

  .dre {
    font-size: 22rpx;
    border-radius: 6rpx;
    border: 1px solid #FA4734;
    padding: 0 4rpx;
    display: inline-block;
    color: #FA4734;
    line-height: 1.4;
    margin-right: 8rpx;
    margin-bottom: 6rpx;
  }

  .header-d {
    text-align: center;
    padding: 30rpx 0;

    .top {
      display: flex;
      justify-content: center;
      align-items: center;

      .img-l {
        width: 44rpx;
        height: 44rpx;
      }

      .txt-r {
        margin: 0 0 0 20rpx;
        color: #FA4734;
        font-size: 40rpx;
        font-weight: 700;
        line-height: 1;
      }
    }

    .time {
      margin: 14rpx 0 10rpx;
      font-weight: 700;
    }

    .btn {
      width: 6em;
      margin: 14rpx auto 0;
      padding: 4rpx 4rpx;
      border-radius: 40rpx;
    }
  }

  .body {
    margin: 30rpx 0 0 0;
    background-color: #fff;
    border-radius: 20rpx;

    .minbox-t {
      padding: 30rpx 20rpx;
      display: flex;
      align-items: center;

      .img-o {
        flex-shrink: 0;
        width: 48rpx;
        height: 48rpx;
        margin: 0 20rpx 0 0;

        .img {
          width: 100%;
          height: 100%;
        }
      }

      .box-o {
        .top {
          color: #333;
          font-size: 32rpx;
          font-weight: 700;
        }

        .bottom {
          color: #999;
          font-size: 24rpx;
        }
      }
    }

    .minbox-c {

      .top {
        padding: 20rpx 20rpx 0;
        display: flex;
        justify-content: space-between;
        align-items: center;

        .left {
          display: flex;
          align-items: center;

          .img-l {
            width: 32rpx;
            height: 28rpx;
          }

          .txt {
            margin: 0 10rpx;
            color: #333;
            font-weight: 700;
          }

          .mintxt {
            padding: 0 8rpx;
            background-color: #FA4734;
            border-radius: 10rpx;
            color: #fff;
            font-size: 24rpx;
            transform: scale(.8);
          }

          .img-r {
            width: 30rpx;
            height: 30rpx;
          }
        }
      }

      .center {
        padding: 0 20rpx 10rpx;
        border-bottom: 2rpx solid #f1f1f1;

        .item {
          margin: 30rpx 0 0;
          display: flex;
          align-items: stretch;

          .item-img {
            width: 156rpx;
            height: 156rpx;
            background-repeat: no-repeat;
            border-radius: 10rpx;
            position: relative;

            .txt-l {
              padding: 0 12rpx;
              background-color: #FA4734;
              color: #fff;
              font-size: 20rpx;
              position: absolute;
              top: -12rpx;
              left: 0;
              border-radius: 10rpx 0 10rpx 0;
              line-height: 1.6;
            }
          }

          .item-box {
            margin: 0 0 0 20rpx;
            flex: 1;
            display: flex;
            justify-content: space-between;
            align-items: stretch;

            .box-l {
              .txt-t {
                color: #333;
                font-weight: 700;
                line-height: 1.4;
                overflow: hidden;
                text-overflow: ellipsis;
                display: -webkit-box;
                -webkit-box-orient: vertical;
                -webkit-line-clamp: 2;
              }

              .txt-c {
                color: #9E9E9E;
                font-size: 24rpx;
              }

              .txt-cm {
                padding: 0 6rpx;
                border: 2rpx solid #FA4734;
                border-radius: 10rpx;
                color: #FA4734;
                font-size: 24rpx;
              }

              .txt-cm1 {
                padding: 0 6rpx;
                border: 2rpx solid #FA4734;
                border-radius: 10rpx;
                color: #FA4734;
                font-size: 24rpx;
              }

              .txt-d {
                margin: 0 0 0 -12rpx;
                padding: 0 10rpx;
                border: 2rpx solid #FA4734;
                color: #FA4734;
                font-size: 24rpx;
                transform: scale(.8);
              }
            }

            .box-r {
              margin-left: 18rpx;
              .txt-t {
                text-align: right;
                color: #333;
              }

              .txt-c {
                text-align: right;
                text-decoration: line-through;
                color: #999;
              }

              .txt-d {
                text-align: right;
                color: #999;
              }
            }
          }
        }

        .item-foot {
          padding: 16rpx 0;
          text-align: right;
          font-size: 26rpx;
        }
      }

      .bottom {
        padding: 16rpx 0;
        display: flex;
        justify-content: center;
        align-items: center;

        .img-l {
          width: 32rpx;
          height: 32rpx;
          margin: 0 10rpx 0 0;
        }
      }
    }

    .minbox-d {
      padding: 0 20rpx;
      display: flex;

      .left {
        width: 5em;
      }

      .right {
        flex: 1;
      }

      .txt {
        padding: 10rpx 0;
        color: #333;
        font-size: 26rpx;
        word-break: keep-all;
      }
    }
  }
  .account-image{
    width: 300rpx;
    height: 300rpx;
    background-position: top left;
    background-size: contain;
    background-repeat: no-repeat;
    margin-bottom: 10rpx;
  }

  .foot {
    padding: 20rpx 0;
    background-color: #fff;
    position: fixed;
    bottom: 0;
    left: 0;
    right: 0;
    z-index: 9;
    display: flex;
    justify-content: flex-end;
    align-items: center;
    border-top: 2rpx solid #f1f1f1;

    .btns {
      width: 6em;
      margin: 0 30rpx 0 0;
      padding: 4rpx 10rpx;
      text-align: center;
      border-radius: 80rpx;
    }

    .btns1 {
      width: 6em;
      margin: 0 30rpx 0 0;
      padding: 4rpx 10rpx;
      text-align: center;
      border-radius: 80rpx;
    }
  }

  .popbg {
    background-color: rgba(0, 0, 0, .4);
    position: fixed;
    top: 0;
    bottom: 0;
    left: 0;
    right: 0;
    z-index: 999;

    .tipPop {
      width: 70%;
      background-color: #fff;
      border-radius: 20rpx;
      position: fixed;
      top: 35%;
      left: 15%;

      .tit {
        padding: 20rpx 0;
        text-align: center;
        font-size: 36rpx;
        font-weight: 700;
      }

      .txt {
        padding: 20rpx 0;
        border-bottom: 2rpx solid #f1f1f1;
        text-align: center;
      }

      .btnBox {
        padding: 20rpx 0;
        display: flex;
        justify-content: space-between;
        align-items: center;

        .btn {
          width: 50%;
          text-align: center;
        }

        .bline {
          height: 40rpx;
          border-left: 2rpx solid #f1f1f1;
        }
      }
    }
  }

}
</style>
