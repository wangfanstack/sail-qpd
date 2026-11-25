/**
 * 提现状态文案统一出口（提现记录、提现页账户区共用）
 *
 * 用户侧只有四态：处理中 / 已到账 / 已退回 / 等待审核（旧人工通道）
 *
 * 字段口径（与后端实际返回对齐）：
 *   - 自动通道：remit_status 0~8 + status_text（后端算好的中性文案，优先使用）
 *     0 待打款 / 1 转账中 / 2 待取现 / 4 取现中 / 6 待回冲 / 7 待人工 / 8 待重发 → 处理中
 *     3 转账失败（已退回）                                                     → 已退回
 *     5 取现成功                                                               → 已到账
 *   - 人工通道：无 remit_status，按 active 0/1/2 走旧三态
 *   - 内部调度词（待重发 / 待人工 / 转账中 / 取现中）绝不向用户展示
 */

// 状态色：处理中用主色（与提现页按钮一致），到账绿、退回红
export const STATUS_COLOR = {
	pending: '#FF5500',
	arrived: '#0ECB13',
	returned: '#FF0000',
	manual: '#067a6d'
};

// remit_status → 用户态（后端 9 态全覆盖）
const REMIT_KEY = {
	0: 'pending',
	1: 'pending',
	2: 'pending',
	3: 'returned',
	4: 'pending',
	5: 'arrived',
	6: 'pending',
	7: 'pending',
	8: 'pending'
};

const TEXT = {
	pending: '处理中',
	arrived: '已到账',
	returned: '已退回',
	manual: '等待审核'
};

const SUB = {
	pending: '预计 1 个工作日内到账',
	arrived: '资金已到账，请注意查收',
	returned: '金额已退回账户余额',
	manual: '平台将在 1 个工作日内处理'
};

/**
 * 解析一条提现单的展示状态
 * @param {Object} item 提现记录
 * @returns {{key:String, text:String, color:String, sub:String}}
 */
export function withdrawStatus(item) {
	const row = item || {};

	// ① 退回态优先：任何通道 active=2 都是已退回
	if (Number(row.active) === 2) {
		return {
			key: 'returned',
			text: row.status_text || TEXT.returned,
			color: STATUS_COLOR.returned,
			sub: SUB.returned
		};
	}

	// ② 自动打款单：带 remit_status（含 0，故用 undefined 判断而非真值判断）
	const hasRemit = row.remit_status !== undefined && row.remit_status !== null && row.remit_status !== '';
	if (hasRemit) {
		const rs = Number(row.remit_status);
		const key = REMIT_KEY[rs] || 'pending';
		return {
			key,
			// 后端 status_text 已做中性化（处理中/已到账/已退回），优先使用
			text: row.status_text || row.remit_status_text || TEXT[key],
			color: STATUS_COLOR[key],
			sub: rs === 7 ? '如有疑问请联系客服' : SUB[key]
		};
	}

	// ③ 旧人工通道：沿用 active 三态
	if (Number(row.active) === 1) {
		return { key: 'arrived', text: TEXT.arrived, color: STATUS_COLOR.arrived, sub: SUB.arrived };
	}
	if (Number(row.active) === 0) {
		return { key: 'manual', text: TEXT.manual, color: STATUS_COLOR.manual, sub: SUB.manual };
	}
	return {
		key: 'returned',
		text: TEXT.returned,
		color: STATUS_COLOR.returned,
		sub: SUB.returned
	};
}

/**
 * 提现方式名称（列表展示用）
 * 6 的名称以后台字典为准，这里只做兜底，避免后端未下发时显示空白
 */
export function payTypeName(type) {
	const map = { 1: '微信', 2: '支付宝', 3: '银行卡', 5: '杉德宝', 6: '银行卡(快速到账)' };
	return map[Number(type)] || '银行卡';
}
