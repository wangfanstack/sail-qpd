/**
 * 轻量 uuid（v4 形态），用于提现防重复提交的 client_token。
 * 不引入第三方包：客户端只要求碰撞概率可忽略，不要求密码学强度。
 */
export function uuid() {
	let s = [];
	const hex = '0123456789abcdef';
	for (let i = 0; i < 36; i++) {
		s[i] = hex.substr(Math.floor(Math.random() * 16), 1);
	}
	s[8] = s[13] = s[18] = s[23] = '-';
	return s.join('');
}

/**
 * 提现用 token：同一笔提交复用，成功后重置。
 * 前缀带 uid 便于后端排查（不含任何敏感信息）。
 */
export function withdrawToken(uid) {
	return 'wd' + (uid || '0') + '_' + Date.now() + '_' + uuid().replace(/-/g, '').substr(0, 16);
}
