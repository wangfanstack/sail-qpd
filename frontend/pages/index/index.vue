<template>
	<view class="content">
	</view>
</template>

<script>
export default {
	data() {
		return {
		}
	},
	onShow() {
		uni.reLaunch({
			url: "/pages/ai/index"
		});
	},
}
</script>
