<template>
	<view class="promise" >
		<nav-bar :title="title"  style="position: fixed;top:0;width: 100%;z-index: 99"  background="#fff" @click-left="$back">
		    <template v-slot:left>
		        <image src="/static/components/base-layout/back_black.png" class="leftImg" />
		    </template>
		</nav-bar>
		<view class="gap-bar" :style="{'padding-top':top}"></view>
		<view class="agreement" >
			<mp-html :content="license" class="view" />
		</view>
	</view>
</template>

<script>
	import {articleText} from "../../api/";
import { getRequest } from '@/utils/net'
	export default {
		data() {
				return {
					top: uni.getSystemInfoSync().statusBarHeight+44+'px',
					license:"",
					title: '',
					time: '',
					subhead: '',
					type: 1,
				}
			},
			onLoad(e) {
				if(e.type){
					this.type = e.type;
				}
				this.getInfo()
			},
			methods: {
				getInfo(){
				    getRequest(articleText,{id:this.type}).then(res => {
				      if(res.data.code==0){
                if(res.data.data&&res.data.data.details){
                  let details = res.data.data.details;
                  this.subhead = details.title;
                  this.time = details.time;
                  this.title = details.title?details.title:this.title;
                  this.license = details.content||'';
                }
				      }else{
				        uni.showToast({title:res.data.message,icon:'none'})
				      }

				    })
				},
				back() {
				    uni.navigateBack()
				},
			}
		}
</script>

<style lang="less">
	page{background: #fff!important;}
	.promise{
		background-color: #fff!important;
	    .agreement {
	      box-sizing: border-box;
        padding: 10rpx 30rpx 20rpx;
	      .view{
	        word-break: break-all;
	      }
		  .title-text{
		      padding-top: 24rpx;
		      font-size: 34rpx;
		      font-weight: bold;
		      line-height: 110rpx;
		  }
		  .time-text{
		      margin-bottom: 14rpx;
		      color: #9aa2b7!important;
		  }
	    }
	}
</style>
