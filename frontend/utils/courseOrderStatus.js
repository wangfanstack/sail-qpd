/**
 * 课程订单「展示状态 + 底部按钮」统一推导（列表 pages/course/order.vue 与详情 pages/course/orderDetail.vue 共用）
 *
 * 背景（接口文档 §4.2.1）：
 *   课程订单原始状态机只有 status 0/1/2/3，线下支付（扫码/汇款）凭据的审核状态寄居在 pay_record.status；
 *   接口用 display_status / display_status_name 表达「展示态」，前端直接按它显示文案与样式，列表与详情同一口径。
 *
 * 展示态取值：
 *   0 待支付 / 1 已支付 / 2 已取消 / 3 已关闭 / 10 支付凭据审核中 / 11 审核失败 / 12 待上传支付凭据
 *
 * 兼容（不影响原功能）：
 *   display_status 的 0/1/2/3 与 status 同值同义，因此老接口不下发 display_status 时回退 status，
 *   行为与改造前完全一致；只有后端下发 10/11/12 时才出现新的展示态与按钮规则。
 */

/**
 * 展示态：缺失 display_status 时回退原始 status（两者 0/1/2/3 同值同义）
 * @param {object} item 订单（列表项或详情）
 * @returns {number}
 */
export function displayStatus(item) {
	const s = item || {};
	const v = s.display_status;
	if (v === null || v === undefined || v === '') return Number(s.status) || 0;
	return Number(v);
}

/**
 * 展示态文案：优先 display_status_name，回退 status_name（兑换订单无展示态字段时为「已兑换」）
 * @param {object} item
 * @returns {string}
 */
export function displayStatusText(item) {
	const s = item || {};
	return s.display_status_name || s.status_name || '';
}

/**
 * 展示态配色 class（对应页面 less 中的 .is-pending / .is-done / .is-cancel / .is-auditing / .is-fail / .is-upload）
 * @param {object} item
 * @returns {string}
 */
export function statusThemeClass(item) {
	switch (displayStatus(item)) {
		case 1:
			return 'is-done';
		case 2:
		case 3:
			return 'is-cancel';
		case 10:
			return 'is-auditing';
		case 11:
			return 'is-fail';
		case 12:
			return 'is-upload';
		default:
			return 'is-pending';
	}
}

/**
 * 审核失败原因：仅 audit_status=2 且后端下发 audit_reason 时返回非空
 * @param {object} item
 * @returns {string}
 */
export function auditFailReason(item) {
	const s = item || {};
	if (Number(s.audit_status) !== 2) return '';
	return s.audit_reason || '';
}

/**
 * 是否可取消：待支付 / 待上传支付凭据 / 审核失败
 * 说明：支付凭据审核中（10）后端拦截取消（40210），故不展示取消按钮
 * @param {object} item
 * @returns {boolean}
 */
export function isCancellable(item) {
	return [0, 11, 12].includes(displayStatus(item));
}

/**
 * 是否可支付：待支付 / 待上传支付凭据 / 审核失败，且 can_pay 未明确为 0
 * 说明：待上传支付凭据（12）不强制用户继续上传凭证，统一走「去支付」进收银台自选支付方式
 *      （可继续选择线下支付，也可换成微信/支付宝）
 * @param {object} item
 * @returns {boolean}
 */
export function isPayable(item) {
	const s = item || {};
	if (![0, 11, 12].includes(displayStatus(s))) return false;
	const cp = s.can_pay;
	if (cp === null || cp === undefined || cp === '') return true;
	return Number(cp) !== 0;
}

/**
 * 支付按钮文案：审核失败为「重新支付」（文档 §4.2.1 可执行操作），其余为「去支付」
 * @param {object} item
 * @returns {string}
 */
export function payBtnText(item) {
	return displayStatus(item) === 11 ? '重新支付' : '去支付';
}

/**
 * 是否可删除：已取消（2）/ 已关闭（3）
 * @param {object} item
 * @returns {boolean}
 */
export function isDeletable(item) {
	return [2, 3].includes(displayStatus(item));
}

/**
 * 底部按钮清单（列表与详情共用，顺序即展示顺序）
 * @param {object} item
 * @returns {Array<{key: string, text: string, primary: boolean}>}
 */
export function orderActions(item) {
	const list = [];
	if (isCancellable(item)) list.push({ key: 'cancel', text: '取消订单', primary: false });
	if (isPayable(item)) list.push({ key: 'pay', text: payBtnText(item), primary: true });
	if (isDeletable(item)) list.push({ key: 'delete', text: '删除订单', primary: false });
	return list;
}
