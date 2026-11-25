<template>
  <view class="kefuWrap">
    <view id="kefu" class="kefu_container" :prop="option" :change:prop="kefu.receiveMsg"
          :keyboardH="keyboardHeight" :change:keyboardH="kefu.keyboardHMsg"></view>
  </view>
</template>

<script>

export default {
  data() {
    return {
      kf_url: "",
      sysInfo: {
        openUrl: '',
        kf_token: '',
        kefuid: '',
        barH: 0,
      },
      curUser: {
        uid: '',//用户id
        nickName: '',//用户昵称
        phone: '',//手机号
        avatar: '',//用户头像
      },
      //商品/订单
      product: null,
      // {
      //   store_name: '',
      //   sales: '', // 销量
      //   price: '',
      //   image: '',//产品图片
      //   proUrl: '',//产品链接
      //   stock: '',
      //   ficti: '', // 赠送
      // },

      // 订单
      // {
      //   store_name: '',
      //   image: '',//产品图片
      //   order_id:'',//订单号
      //   create_time:'',//订单创建时间
      //   total_num: '',//数量
      //   pay_price: '',//合计
      // },
      option: {},
      keyboardHeight:0,
    }
  },

  onLoad() {
    uni.showLoading();
    setTimeout(() => {
      uni.hideLoading();
    }, 1000)


    // 配置信息
    let customerQuery = uni.getStorageSync('customerQuery');
    this.sysInfo = customerQuery
    // {
    //   kf_token: customerQuery.kf_token,
    //   openUrl: customerQuery.openUrl,
    //   barH: customerQuery.barH,
    // };

    // 用户信息
    let vuex_user = uni.getStorageSync('vuex_user');
    this.curUser = {
      uid: vuex_user.id,
      nickName: vuex_user.nick_name ? vuex_user.nick_name : '',
      phone: vuex_user.nick_name ? vuex_user.mobile : '',
      avatar: vuex_user.head_img && vuex_user.head_img.url ? vuex_user.head_img.url : '',
    }

    // 商品/订单信息
    let customerProd = uni.getStorageSync('customerProd');
    if (customerProd) {
      this.product = customerProd;
    }
    this.changeMsg()
    // onKeyboardHeightChange 仅 App/小程序 实现，H5 下不存在 → 加能力判断避免整页崩溃
    if (typeof uni.onKeyboardHeightChange === 'function') {
      uni.onKeyboardHeightChange(this.changeKeyboardH)
    }
  },

  onUnload() {
    if (typeof uni.offKeyboardHeightChange === 'function') {
      uni.offKeyboardHeightChange(this.changeKeyboardH);
    }
  },
  methods: {
    changeKeyboardH(res){
      this.keyboardHeight = res.height+1;
    },
    // renderjs 接收数据
    changeMsg() {
      this.option = {
        sysInfo: this.sysInfo,
        curUser: this.curUser,
        product: this.product,
      };
    },
    // 接收 renderjs 发送的数据
    receiveSendData(val) {
    },
    back() {
      uni.navigateBack();
    },
  }
};
</script>
<script module="kefu" lang="renderjs">
export default {
  data() {
    return {
      productInfo: null,
      barH: 0,
      openUrl: '',
      kf_token: '',
      kefuid: '',
      productOption: {},
    }
  },
  created() {
  },
  mounted() {

  },
  beforeUnmount() {
    window.removeEventListener("message", this.messageListener);
  },
  unmounted() {
    window.removeEventListener("message", this.messageListener);
  },
  methods: {
    messageListener(e) {
      if (e.data.type == 'closeWindow') {
        window.removeEventListener("message", this.messageListener);
        this.removeScript();
        this.back();
      }
    },
    back() {
      uni.navigateBack();
    },
    addJs() {
      const script = document.createElement('script');
      script.type = 'text/javascript';
      script.src = this.openUrl + '/customerServer.js'; // JS文件的相对或绝对路径
      script.onload = this.kfOnload.bind(this);
      document.body.appendChild(script);
      window.addEventListener("message", this.messageListener);
    },
    // 删除<script>元素
    removeScript() {
      var scripts = document.getElementsByTagName('script');
      var url = this.openUrl + '/customerServer.js'; // JS文件的相对或绝对路径
      for (var i = scripts.length - 1; i >= 0; i--) {
        if (scripts[i].getAttribute('src') === url) {
          scripts[i].parentNode.removeChild(scripts[i]);
        }
      }
    },
    //加载客服
    kfOnload() {
      this.canCustomerServer = new initCustomerServer(this.productOption);
      this.canCustomerServer.init();

      setTimeout(() => {
        //样式设置说明
        this.canCustomerServer.setStyleOfCustomerServer(this.canCustomerServer.iframeLayout, {
          'padding-top': this.barH + 'px',
          'border-radius': 0,
          //background: 'linear-gradient(270deg, #1890ff, #3875ea)',
          transition: 0,
        });
        setTimeout(() => {
          this.addBarDom();
        })
        this.open();
      }, 900)
    },
    addBarDom() {
      let domDiv = document.createElement('div');
      let divSttyle = 'background:linear-gradient(270deg,#1890ff,#3875ea);position:fixed;top:0;right:0;left:0;width:100%;height:' + (this.barH + 54) + 'px';
      let barDiv = `
            <div class="test" style=${divSttyle}></div>
            `;
      domDiv.innerHTML = barDiv;
      let box = document.querySelector('.kefuWrap');
      box.appendChild(domDiv);
    },
    open() {
      this.canCustomerServer.getCustomeServer(); // 点击调取客服弹框
    },
    keyboardHMsg(newValue, oldValue, ownerVm, vm){
      if (newValue) {
          const iframe = this.$el.querySelector('.iframe_contanier');
          if (iframe) {
            // 向iframe发送消息
            iframe.contentWindow.postMessage({ keyboardH: newValue }, '*');
          }
        }
    },

    // 接收 逻辑层发送的数据
    receiveMsg(newValue, oldValue, ownerVm, vm) {
      if (newValue) {
        if (newValue.product) {
          this.productInfo = newValue.product;
        }

        this.barH = newValue.sysInfo.barH;
        this.openUrl = newValue.sysInfo.openUrl;

        this.productOption = {
          openUrl: this.openUrl, // 打开客服聊天框的地址，即：部署后台管理系统的地址，若未填写，则自动获取当前服务器的地址
          token: newValue.sysInfo.kf_token, // token,与后台交互的凭证
          kefuid: newValue.sysInfo.kefuid,//默认为空自动对接客服，可填写指定客服ID

          deviceType: 'Mobile', //pc, Mobile
          //domId: 'customerServerTip',//展示在页面右下角联系客服的dom的id，可根据id获取到dom后自行修改样式, 默认为customerServerTip
          insertDomNode: '.kefu_container', // SPA应用必填，html文件单独引入选填，表示插入客服弹窗的 dom节点，一般为当前界面的根节点，默认为body
          isShowTip: false, // true 展示 false 不展示
          windowStyle: 'center', // center 仅仅pc端有效，在页面中间弹出

          //设置客户信息
          sendUserData: {
            uid: newValue.curUser.uid, // 用户id
            nickName: newValue.curUser.nickName, // 用户昵称
            phone: newValue.curUser.phone, // 用户联系方式
            sex: '', // 用户性别
            avatar: newValue.curUser.avatar, // 用户头像 URL地址
            openid: ''//微信openid
          },
        };
        if (this.productInfo) {
          this.productOption.productInfo = this.productInfo;
        }
      }

      this.addJs();
    },
    // 发送数据到 逻辑层
    sendData(e, ownerVm) {
      //ownerVm.callMethod('receiveSendData', this.name)
    },
  }
}


</script>
