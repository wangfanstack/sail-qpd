/**
 * 开班课（分销员培训）「培训完成 → 引导进入考试」弹窗的跨页去重
 *
 * 背景：学完最后一节开班课后：
 *   - 详情页（pages/my/distributor/studyDetail.vue）在「视频已停」时弹窗引导进入考试；
 *   - 用户若选「稍后再考」返回列表页（pages/my/distributor/study.vue），列表页同样满足
 *     「培训已完成」的条件（入驻状态 3 / 接口 training_finished）→ 会立刻再弹一次。
 * 即同一次完成被弹两遍。这里用一个带时效的**一次性**标记处理：
 *   - 详情页弹过 → markExamTipShown() 打标；
 *   - 列表页进入时 → consumeExamTipShown() 消费标记：返回 true 表示「刚刚已弹过，本次跳过」，
 *     读取即清除（只挡这一次），标记超过 TTL 自动失效，避免误伤后续进入列表页的引导。
 *
 * 注：App 端各页面是不同的 webview 上下文，模块级变量不共享，故用 storage 传递。
 */

// 标记有效期（毫秒）：只用于挡「详情页弹完立刻回到列表页」这一次
const TTL = 60 * 1000;
const KEY = 'open_class_exam_tip_seen_at';

// 打标：引导弹窗已弹出（详情页打开弹窗时调用）
export function markExamTipShown() {
	try {
		uni.setStorageSync(KEY, Date.now());
	} catch (e) { }
}

/**
 * 消费标记
 * @returns {boolean} true = 刚刚（TTL 内）已弹过，本次不再重复弹；标记一次性，读完即清
 */
export function consumeExamTipShown() {
	try {
		const at = parseInt(uni.getStorageSync(KEY)) || 0;
		if (!at) return false;
		uni.removeStorageSync(KEY);
		return Date.now() - at < TTL;
	} catch (e) {
		return false;
	}
}
