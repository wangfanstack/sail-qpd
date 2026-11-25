// 客服跳转逻辑
import {dnsLink} from "../api";
import {getRequest} from "./net";

/**
 * 跳转到客服页面
 * @param e 事件对象，用于传递跳转类型
 */
export const goCustomer = (e) => {
    if (!uni.getStorageSync("token")) {
        uni.navigateTo({
            url: "/pages/login/login"
        });
        return
    }
    uni.setStorageSync('customerProd', null)
    getRequest(dnsLink).then(res => {
        if (res.data.code == 0) {
            let url = res.data.data.kf53_url;
            let domain = parseURL(url);

            let barHeight = uni.getSystemInfoSync().statusBarHeight;

            if (e && e.isProduct) {
                uni.setStorageSync('customerProd', e)
            }

            let Query = {
                openUrl: domain.hostname,
                kf_token: domain.query[1],
                barH: barHeight
            }
            uni.setStorageSync('customerQuery', Query)

            uni.navigateTo({url: `/pages/kf/kf`})
        } else {
            uni.showToast({
                title: res.data.msg,
                icon: "none"
            })
        }
    })
}

function parseURL(url) {
    let pattern = /^(?:([A-Za-z]+):)?(\/\/)(?:([^\/\?#:]+)(?::(\d+))?)?([^?#]*)(?:\?([^#]*))?(?:#(.*))?$/;
    let matches = url.match(pattern);
    return {
        hostname: (matches[1] ? (matches[1] + '://') : '') + (matches[3] || '') + (matches[4] ? ':' + matches[4] : ''),
        path: matches[5] || '',
        query: matches[6] ? matches[6].split('token=') : []
    };
}
