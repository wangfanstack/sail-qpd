<template>
  <view class="uni-navbar">
    <view
      :class="{'uni-navbar--fixed': fixed,'uni-navbar--border':border}"
      :style="{'background-color':backgroundColor,'background':background}"
      class="uni-navbar__content"
    >
      <status-bar v-if="statusBar" />
      <view :style="{color:color}" class="uni-navbar__header uni-navbar__content_view">
        <view class="uni-navbar__left" @tap="onClickLeft" v-if="showLeft">
          <view v-if="leftIcon.length" class="uni-navbar__content_view">
            <uni-icon :type="leftIcon" :color="color" size="24" />
          </view>
          <view
            v-if="leftText.length"
            :class="{'uni-navbar-btn-icon-left':!leftIcon.length}"
            class="uni-navbar-btn-text uni-navbar__content_view"
          >{{ leftText }}</view>
          <slot name="left" />
        </view>
        <view class="uni-navbar__header-container uni-navbar__content_view">
          <view
            v-if="title.length"
            class="uni-navbar__header-container-inner uni-navbar__content_view"
            :style="{'color':titleColor}"
          >{{ title }}</view>
          <!-- 标题插槽 -->
          <slot />
        </view>
        <view class="uni-navbar__right" @tap="onClickRight">
          <view v-if="rightIcon.length" class="uni-navbar__content_view">
            <uni-icon :type="rightIcon" :color="color" size="24" />
          </view>
          <!-- 优先显示图标 -->
          <view
            v-if="rightText.length&&!rightIcon.length"
            class="uni-navbar-btn-text uni-navbar__content_view"
            :style="{'color':'#ffffff'}"
          >{{ rightText }}</view>
          <slot name="right" />
        </view>
      </view>
    </view>
    <view v-if="fixed" class="uni-navbar__placeholder">
      <status-bar v-if="statusBar" />
      <view class="uni-navbar__placeholder-view" />
    </view>
  </view>
</template>

<script>
import uniIcon from "../uni-icon/uni-icon.vue";
import theme from "../../styles/theme";
export default {
	emits: [
		'click-left',
		'click-right',
	],

  name: "UniNavBar",
  components: {
    uniIcon
  },
  props: {
    title: {
      type: String,
      default: ""
    },
    titleColor: {
      type: String,
      default: "#232323"
    },
    showLeft: {
      type: Boolean,
      default: true
    },
    leftText: {
      type: String,
      default: ""
    },
    rightText: {
      type: String,
      default: ""
    },
    leftIcon: {
      type: String,
      default: ""
    },
    rightIcon: {
      type: String,
      default: ""
    },
    fixed: {
      type: Boolean,
      default: false
    },
    color: {
      type: String,
      default: "#000"
    },
    backgroundColor: {
      type: String,
      // default: "linear-gradient(to right, #fd434a, #fd7237)"
      default: "#fff"
    },
    background: {
      type: String,
      // default: 'linear-gradient(to right, #fd434a, #fd7237)'
      default: '#ffffff'
    },
	boxshadow: {
      type: String,
      // default: 'linear-gradient(to right, #fd434a, #fd7237)'
      default: ''
    },
    statusBar: {
      type: Boolean,
      default: true
    },
    shadow: {
      type: Boolean,
      default: true
    },
    border: {
      type: Boolean,
      default: true
    }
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

<style scoped>
@charset "UTF-8";

.uni-navbar__content {
  display: block;
  position: relative;
  width: 100%;
  background-color: #fff;
  overflow: hidden;
  background-size: 100% auto !important;
  background-position: bottom !important;
}

.uni-navbar__content .uni-navbar__content_view {
  line-height: 44px;
}

.uni-navbar__header {
  display: flex;
  flex-direction: row;
  width: 100%;
  height: 44px;
  line-height: 44px;
  font-size: 16px;
  position: relative;
}

.uni-navbar__left {
  position: absolute;
  top: 10px;
  left: 10px;
}

.uni-navbar__right {
  position: absolute;
  top: 10px;
  right: 10px;
  color: #232323;
}

.uni-navbar__header-btns {
  display: inline-flex;
  flex-wrap: nowrap;
  flex-shrink: 0;
  width: 120upx;
  padding: 0 12upx;
}

.uni-navbar__header-btns:first-child {
  padding-left: 0;
}

.uni-navbar__header-btns:last-child {
  width: 60upx;
}

.uni-navbar__header-container {
  width: 100%;
  margin: 0 10upx;
}

.uni-navbar__header-container-inner {
  font-size: 34upx;
  text-align: center;
}

.uni-navbar__placeholder-view {
  height: 44px;
}

.uni-navbar--fixed {
  position: fixed;
  z-index: 998;
}

.uni-navbar--shadow {
  box-shadow: 0 1px 6px #ccc;
}

.uni-navbar--border:after {
  position: absolute;
  z-index: 3;
  bottom: 0;
  left: 0;
  right: 0;
  height: 0px;
  content: "";
  -webkit-transform: scaleY(0.5);
  transform: scaleY(0.5);
  background-color: #e5e5e5;
}
</style>
