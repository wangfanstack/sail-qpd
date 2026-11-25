export function getItem(key) {
    return uni.getStorageSync(key);
}

export function setItem(key, value) {
    uni.setStorageSync(key, value);
}
export function clear() {
    let disclaimer = uni.getStorageSync('disclaimer');
    let platform = uni.getStorageSync('platform');
    let lang = uni.getStorageSync('lang');
    uni.clearStorageSync();

    uni.setStorageSync('disclaimer', disclaimer); //同意购物须知状态保留
    uni.setStorageSync('platform', platform); //安卓/ios系统保留
    uni.setStorageSync('lang', lang); //当前语言保留
}
