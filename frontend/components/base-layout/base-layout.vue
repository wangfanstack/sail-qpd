<template>
  <view style="height: 100%;" class="base-layout">
    <nav-bar
      :title="title"
      :rightText="rightText"
      @click-left="onClickLeft"
      @click-right="onClickRight"
      :showLeft="showLeft"
      :background="background"
	  :titleColor="titleColor"
      class="layout-header"
    >
      <template v-slot:left>
          <image src="/static/components/base-layout/back_black.png" class="leftImg"/>
      </template>
      <template v-slot:right>
        <slot name="right"></slot>
      </template>
    </nav-bar>
    <view class="layout-body" :style="{'padding-top':paddingTop,'background':background2}">
      <view class="layout-box">
        <slot></slot>
      </view>
    </view>
  </view>
</template>

<script>
import theme from "../../styles/theme";
export default {
	emits: [
		'click-left',
		'click-right',
	],

  data() {
    return {
      paddingTop: uni.getSystemInfoSync().statusBarHeight + 44 + "px",
      background2: theme.backgroundColor
    };
  },
  props: {
    title: {
      type: String,
      default: "默认标题"
    },
    rightText: {
      type: String,
      default: ""
    },
    background: {
      type: String,
      //default: 'linear-gradient(to right, #fd434a, #fd7237)',
      default: "#fff",//theme.navBar.backgroundColor
    },
    showLeft: {
      type: Boolean,
      default: true
    },
	titleColor: {
		type: String,
		//default: 'linear-gradient(to right, #3fb7d5, #3f6ed4)',
		default: '#333'
	},
	boxshadow:{
		type: Boolean,
		default: true
	}
  },
  mounted() {
    //#ifdef APP-PLUS || MP
    const wvs = plus.webview.getDisplayWebview();
    wvs.forEach((wv, i) => {
      wv.setStyle({
        scrollIndicator: "none"
      });
    });
    //#endif
  },
  methods: {
    onClickLeft() {
      this.$emit("click-left");
    },
    onClickRight() {
      this.$emit("click-right");
    }
  }
};
</script>

<style lang="less" scoped>
.base-layout {
  .layout-header {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    z-index: 996;
  }
  .layout-body {
    height: 100%;
    box-sizing: border-box;
    //padding-bottom: 30px;
    .layout-box {
      position: relative;
      height: 100%;
    }
  }
}
</style>
