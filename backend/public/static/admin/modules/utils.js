layui.define(['element', 'common'], function (exports) {
    const $ = layui.$,
        element = layui.element,
        common = layui.common

    const utils = {
        /**
         * 获取tabitem的下标值
         * @param {Node} elem
         */
        getTabItemIndex: function (elem) {
            // 获取所有的tab items
            const tabItems = Array.from(document.getElementsByClassName('layui-tab-item'));
            // 遍历tab items，找到包含目标元素的item并返回其索引
            for (let i = 0; i < tabItems.length; i++) {
                if (tabItems[i].contains(elem)) {
                    return i;
                }
            }
            return -1; // 如果没有找到，则返回-1表示未找到
        },
        /**
         * 通过elem自动切换tab
         * @param {Node} elem
         * @param {*} filter
         */
        changeTab: function (elem, filter) {
            if (elem instanceof Element && common.empty(filter)) {
                let current = $(elem), firstTabParent = current.parents('.layui-tab:first');
                if (firstTabParent.length) {
                    filter = firstTabParent.attr('lay-filter')
                }
            }
            let i = this.getTabItemIndex(elem), currentTab = $('.layui-tab .layui-tab-title li:eq(' + i + ')')
            if (!currentTab.hasClass('layui-this')) {
                let layId = currentTab.attr('lay-id')
                element.tabChange(filter, layId);
            }
        },
    }
    exports('utils', utils);
});