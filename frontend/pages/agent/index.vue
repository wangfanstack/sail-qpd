<template>
  <view class="activate-page">
    <uni-nav-bar title="申请代理" left-icon="back" @click-left="back"></uni-nav-bar>
    <view class="main-panel">
      <view class="u-grid u-grid-cols-2 u-p-l-50 u-p-t-30">
        <view v-for="(item,index) in level_arr" :key="index" @click="levelChange(index,item)">
          <view class="level-box" :class="{'apply-level-active':level==index}">
            {{ item || '' }}
          </view>
        </view>
      </view>
      <view class="line-bar sp-bw ag-ct">
        <view class="title">服务中心名称</view>
        <input class="r-tx" type="text" maxlength="50" placeholder="请输入服务中心名称" placeholder-class="r-tx"
               v-model="serviceName">
      </view>
      <view class="line-bar sp-bw ag-ct" @click="areaChoShow()">
        <view class="title">服务城市</view>
        <view class="flex-row ag-ct"  >
          <text class="r-tx">{{cur_area.name == "" ? '请选择城市' : cur_area.name}}</text>
        </view>
      </view>
      <view class="line-bar sp-bw ag-ct">
        <view class="title">联系人</view>
        <input class="r-tx" type="text" maxlength="21" placeholder="请输入联系人姓名" placeholder-class="r-tx"
               v-model="uName">
      </view>
      <view class="line-bar sp-bw ag-ct">
        <view class="title">联系电话</view>
        <input class="r-tx" type="number" placeholder="请输入联系电话" placeholder-class="r-tx" v-model="uTel">
      </view>
      <view class="addr-bar sp-bw">
        <view class="addr-title lh-1">联系地址:</view>
        <textarea class="addr-area" placeholder="请输入详细地址" placeholder-class="gray-word" cols="30" rows="2"
                  v-model="addr"></textarea>
      </view>
      <view v-if="agentData&&agentData.active ==-2">
        <view class="do-btn tx-ct" @tap="doAdd" >重新申请</view>
        <view class="u-price-color u-font-32 u-p-t-50">审核未通过：{{agentData.about || ''}}</view>
      </view>
      <view class="do-btn-disabled tx-ct" v-else-if="agentData&&agentData.active_name">{{agentData.active_name}}</view>
      <view class="do-btn tx-ct" @tap="doAdd"  v-else>立即申请</view>
    </view>

    <!-- 选择地区弹层 -->
    <uni-popup ref="areaShow" type="bottom">
      <view class="addressPopup">
        <view class="popup-box">
          <view class="ag-ct jt-ct u-font-30 u-p-t-10 u-p-b-10">
            <view class="left u-font-30" @click="cancel">
              取消
            </view>
            <text>选择地区</text>
            <view class="right u-font-30" @click="updateArea">
              确认
            </view>
          </view>
          <view class="center_b">
            <scroll-view :scroll-y="true" class="uni-center center-box">
              <view v-for="(item, index) in provinceList" :key="index" class="uni-list-item"
                    @click="doSelectProvince(item)" :class="provinceCode==item.area_code?'item-in':''">
                {{ item.area_name }}
              </view>
            </scroll-view>
            <scroll-view :scroll-y="true" class="uni-center center-box">
              <view v-for="(item, index) in cityList" :key="index" class="uni-list-item"
                    @click="doSelectCity(item)" :class="cityCode==item.area_code?'item-in':''">
                {{ item.area_name }}
              </view>
            </scroll-view>
            <scroll-view :scroll-y="true" class="uni-center center-box" v-if="level==1">
              <view v-for="(item, index) in countyList" :key="index" class="uni-list-item"
                    @click="doSelectCounty(item)" :class="countyCode==item.area_code?'item-in':''">
                {{ item.area_name }}
              </view>
            </scroll-view>
          </view>
          <view class="bottom-gap"></view>
        </view>
      </view>
    </uni-popup>

  </view>
</template>

<script>
import {regionList, agentAdd, agentInfo} from "../../api";
import { getRequest, postRequest } from '@/utils/net'

export default {
  data() {
    return {
      serviceName: '',
      uName: '',
      uTel: '',
      addr: '',
      level: 1,//代理商等级
      agentData:{},
      level_arr: {},//代理等级列表
      cur_area: {
        name: "",
        code: ""
      },
      provinceList: "", // 省列表
      cityList: "", // 市列表
      countyList: "", // 县列表
      provinceCode: "", // 省区域代码
      cityCode: "", // 市区域代码
      countyCode: "", // 县区域代码
      province: "", // 省
      city: "", // 市
      county: "", // 县
    }
  },
  onShow() {
    this.getAreaList()
    this.getAgentInfo();
  },
  methods: {
    //代理选择
    levelChange(slevel) {
      this.level = slevel;
      this.cancel();
      this.cur_area.name = "";
      this.cur_area.code = "";
    },
    cancel() {
      this.$refs.areaShow.close();
      this.provinceCode = ""
      this.province = ""
      this.cityCode = ""
      this.city = ""
      this.countyCode = ""
      this.county = ""
      this.cityList = []
      this.countyList = []
    },
    areaChoShow() {
      this.$refs.areaShow.open();
    },
    updateArea() {
      if (this.level==2 && !this.cityCode) {
        uni.showToast({
          title: "请选择服务的城市",
          icon: "none"
        })
        return
      }
      if (this.level==1 && !this.countyCode) {
        uni.showToast({
          title: "请选择服务的县区",
          icon: "none"
        })
        return
      }

      this.cur_area.name = this.province + this.city + this.county
      this.cur_area.code = this.level ==2 ? this.cityCode : this.countyCode
      this.cancel()
    },
    getAreaList() {
      const params = {
        type: 0,
        area_code: "",
      }

      getRequest(regionList,params).then(res => {
        if (res.data.code == 0) {
          this.provinceList = res.data.data;
        }else {
          uni.showToast({
            title: res.data.msg,
            icon: "none"
          });
        }
      })
    },
    doSelectProvince(v) {
      const params = {
        type: 1,
        area_code: v.area_code
      }
      getRequest(regionList,params).then(res => {
        if (res.data.code == 0) {
          this.cityList = res.data.data;

          this.provinceCode = v.area_code
          this.province = v.area_name

          this.cityCode = ""
          this.city = ""

          this.countyCode = ""
          this.county = ""
          this.countyList = []
        } else {
          uni.showToast({
            title: res.data.msg,
            icon: "none"
          });
        }
      })
    },
    doSelectCity(v) {
      //代理商每个城市只能入驻一个
      if(v.has == 1 && this.level==2){
        uni.showToast({
          title: "【"+v.area_name+"】已有代理商入驻！"
        });
        return;
      }
      this.cityCode = v.area_code
      this.city = v.area_name

      const params = {
        type: 2,
        area_code: v.area_code
      }
      getRequest(regionList,params).then(res => {
        if (res.data.code == 0) {
          this.countyList = res.data.data;

          this.countyCode = ""
          this.county = ""
        } else {
          uni.showToast({
            title: res.data.msg,
            icon: "none"
          });
        }
      })
    },
    doSelectCounty(v) {
      //代理商每个县区只能入驻一个
      if(v.has == 1 && this.level==1){
        uni.showToast({
          title: "【"+v.area_name+"】已有代理商入驻！"
        });
        return;
      }
      this.countyCode = v.area_code
      this.county = v.area_name
    },
    // 获取代理信息
    getAgentInfo() {
      getRequest(agentInfo).then(res => {
        if (res.data.code == 0) {
          if(res.data.data!=null){
            this.agentData = res.data.data.info;
            this.level_arr = res.data.data.level_arr;
            if(this.agentData){
              this.serviceName = this.agentData.service_name;
              this.cur_area.name = this.agentData.area_name;
              this.cur_area.code = this.agentData.area_code;
              this.uName = this.agentData.name;
              this.uTel = this.agentData.mobile;
              this.addr = this.agentData.address;
              this.level = this.agentData.level;
            }
          }
        } else {
          uni.showToast({
            title: res.data.msg,
            icon: "none"
          });
        }
      })
    },
    //提交申请代理
    doAdd() {
      if (this.serviceName == '') {
        uni.showToast({title: '请输入服务中心名称', icon: 'none'});
        return;
      }
      if (this.uName == '') {
        uni.showToast({title: '请输入联系人', icon: 'none'});
        return;
      }
      if (this.uTel == '') {
        uni.showToast({title: '请输入联系电话', icon: 'none'});
        return;
      }
      let re = /^1\d{10}$/;
      if (!re.test(this.uTel)) {
        uni.showToast({title: '手机号格式不正确', icon: 'none'});
        return;
      }
      if(this.cur_area.code == ''){
        uni.showToast({title: '请选择服务城市', icon: 'none'});
      }
      if (this.addr == '') {
        uni.showToast({title: '请输入详细地址', icon: 'none'});
        return;
      }

      let param = {
        service_name: this.serviceName,
        name: this.uName,
        area_code: this.cur_area.code,
        mobile: this.uTel,
        address: this.addr,
        level: this.level,
      }
      postRequest(agentAdd, param, true).then(res => {
        if (res.data.code == 0) {
          uni.showToast({
            title: "申请成功，请耐心等待审核"
          });
          this.getAgentInfo();
        } else {
          uni.showToast({
            title: res.data.msg,
            icon: "none",
          });
        }

      })
    },
    //返回
    back() {
      uni.navigateBack({})
    },
  }
}
</script>

<style lang="less" scoped>
@import "../../styles/index.less";

.uni-tab-item {
  /* #ifndef APP-PLUS */
  display: inline-block;
  /* #endif */
  flex-wrap: nowrap;
  padding-right: 17px;
  min-width: 4em !important;
  max-width: 7em !important;
  overflow: hidden;
  text-overflow: ellipsis; //超出部分以省略号显示
  white-space: nowrap;
  text-align: left;
}

.uni-tab-item-title {
  color: #555;
  // width: 98%;
  font-size: 28upx;
  height: 80upx;
  line-height: 80upx;
  flex-wrap: nowrap;
  /* #ifndef APP-PLUS */
  white-space: nowrap;

  /* #endif */

  span {
    overflow: hidden;
    text-overflow: ellipsis; //超出部分以省略号显示
    white-space: nowrap;
    width: 7em !important;
  }
}

.uni-tab-item-title-active {
  color: #af53d9;
  width: 98%;
  border-bottom: 2px #af53d9 solid;
}



/**/
.activate-page {
  .leftImg {
    width: 40rpx;
    height: 40rpx;
  }

  .main-panel {
    margin: 30rpx auto;
    padding: 0 32rpx 60rpx;
    width: 690rpx;
    box-sizing: border-box;
    border-radius: 14rpx;
    background: #fff;

    .level-box {
      border: 1px solid #EEEEEE;
      border-radius: 10px;
      padding-top: 40rpx;
      width: 220rpx;
      height: 129rpx;
      font-size: 40rpx;
      text-align: center;
    }

    .apply-level-active {
      border: 1px solid #067a6d;
      background: #067a6d;
      -webkit-box-shadow: 0 4px 4px 0 rgba(228, 209, 167, 0.43);
      box-shadow: 0 4px 4px 0 rgba(228, 209, 167, 0.43);
      color: #fff;
    }

    .line-bar {
      padding: 46rpx 4rpx 10rpx;
      border-bottom: 1px solid #ddd;
    }

    .area-tx {
      margin-left: 2em;
      font-size: 30rpx;
    }

    .title {
      flex-shrink: 0;
      font-size: 30rpx;
      line-height: 1;
    }

    .agent-name {
      margin-left: 2em;
      font-size: 30rpx;
    }

    .r-tx {
      font-size: 30rpx;
      text-align: right
    }

    .gray-word {
      font-size: 30rpx;
      color: #c3c3c3;
      text-align: right;
    }

    .arrow {
      margin-left: 10rpx;
      flex-shrink: 0;
      width: 40rpx;
      height: 40rpx;
      background-image: url("@/static/img/right-arrow.png");
    }

    .do-btn {
      margin: 30rpx auto 0;
      width: 566rpx;
      height: 80rpx;
      line-height: 80rpx;
      font-size: 32rpx;
      color: @whiteColor;
      background: @mainColor;
      border-radius: 80rpx;

    }

    .do-btn-disabled {
      margin: 30rpx auto 0;
      width: 566rpx;
      height: 80rpx;
      line-height: 80rpx;
      font-size: 32rpx;
      color: @whiteColor;
      background: #989a9c;
      border-radius: 80rpx;

    }

    .yue {
      display: flex;
      justify-content: space-between;

      .left {

        font-size: 26rpx;
      }

      .right {
        font-size: 26rpx;
        color: #ff6251;

        text {
          //color:#af53d9 ;
        }
      }
    }

    .addr-bar {
      overflow: hidden;
      padding-top: 50rpx;
      height: 180rpx;
      box-sizing: border-box;
    }

    .addr-area {
      height: 130rpx;
      text-align: right;
    }

    .addr-title {
      width: 6em;
      font-size: 30rpx;
      line-height: normal;
    }
  }
}
</style>
