<template>

    <base-layout :title="title1" :showLeft="true" @click-left="back">
        <view class="announcement">
            <div class="announcement_content">
                <h2>{{ title }}</h2>
                <div class="time">{{ getLocalTime(create_time) }}</div>
                <mp-html :content="contxt" :tag-style="tagStyle" class="announcement-rich" />
            </div>
        </view>

    </base-layout>
</template>

<script>import { getRequest } from '@/utils/net'


import {
	articleDetails
} from '../../api/';
export default {
    data() {
        return {
            title: "",
            lang: '',
            id: "",
            create_time: "",
            contxt: "",
            title1: "消息详情",
            tagStyle: {
                p: 'margin-bottom: 30upx; font-size: 28upx; color: #666;',
                img: 'display:block;width:100%;height:auto;'
            }
        }
    },
    onLoad: function (option) {
        this.id = option.type_id;
        // 支持外部传入导航栏标题
        if (option.title) {
            this.title1 = decodeURIComponent(option.title);
        }
    },
    onShow() {
        this.getAnnouncement();
    },
    methods: {

        getAnnouncement() {
            const param = {
                id: this.id,
                lang: "zh-cn"
            }
            getRequest(articleDetails, param).then(res => {
                if (res.data.code == 0) {
                    this.create_time = res.data.data.info.create_time
                    this.title = res.data.data.info.title
                    this.contxt = res.data.data.info.content;
                } else {
                    uni.showToast({ title: res.data.msg, icon: "none" })
                }
            })
        },
        getLocalTime(now) {
            if (now) {
                now = new Date(now);
                const year = now.getFullYear();
                const month = now.getMonth() + 1 > 9 ? now.getMonth() + 1 : "0" + (now.getMonth() + 1);
                const date = now.getDate() > 9 ? now.getDate() : "0" + now.getDate();
                const hour = now.getHours() == 0 ? "00" : now.getHours() > 9 ? now.getHours() : "0" + now.getHours();
                const minute = now.getMinutes() == 0 ? "00" : now.getMinutes() > 9 ? now.getMinutes() : "0" + now.getMinutes();
                const second = now.getSeconds() == 0 ? "00" : now.getSeconds() > 9 ? now.getSeconds() : "0" + now.getSeconds();
                return year + "." + month + "." + date + " " + hour + ":" + minute + ":" + second;
            }
        },
        back() {
            uni.navigateBack({

            })
        }
    },
}
</script>

<style lang="less">

.announcement {
    height: 100%;
    background-color: #FFFFFF !important;
    color: #000000;

    .announcement_content {
        margin-top: 2rpx;
        padding: 20upx 20upx;
        word-break: break-all;
        background: #fff;
        text-align: center;

        h2 {
            display: inline-block;
            box-sizing: border-box;
            max-width: 100%;
            font-weight: normal;
            font-size: 36upx;
            word-break: break-all;
            word-break: break-word;
            text-align: left;
            padding: 10upx;
        }

        .time {
            text-align: center;
        }

        .announcement-rich {
            padding: 5px;
            text-align: left;
            word-break: break-all;
        }

        p {

            color: #999;
            margin-bottom: 30upx;
            font-size: 28upx;
            //text-align: center;

        }

    }
}
</style>
