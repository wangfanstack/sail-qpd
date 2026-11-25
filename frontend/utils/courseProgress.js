/**
 * 课程播放的完课判定与观看增量工具（课程板块 + 分销培训「开班课」共用同一口径）
 *
 * 一、完课判定（对齐接口文档 §3.2 播放进度上报的三条通道）
 *   ① `finish` 事件（`is_finish=1` / `event=finish`）—— 由播放器在**自然结束**时上报；
 *   ② 观看量 ≥ 时长 × 0.95 —— 由服务端按累计 `watched_duration` 判定；
 *   ③ 播放位置到达片尾：**剩余 ≤ min(5 秒, 时长 × 5%)**，只看位置、不校验已观看时长。
 *
 *   前端只做 ③ 的**本地即时判定**（用于进度条/完成态即时反馈），并**立即补报一次真实 position**
 *   交给服务端 ③ 判完课；**不再用 `is_finish` 替服务端下结论**（`is_finish` 语义是「是否自然结束」）。
 *
 *   注意：`min(5, 时长×5%)` 对短视频会更严格（38 秒视频的完成线是剩余 1.9 秒，而不是 5 秒），
 *   所以不能用「固定 5 秒」，否则前端会比服务端提前 2~3 秒认为完成。
 *
 * 二、`duration_delta` 限幅：与服务端一致 **≤60 秒/次**（服务端另有防刷校验）。
 */

// 片尾容差上限（秒）：长视频取 5 秒，短视频取时长 × 5%
const FINISH_GAP_SECONDS = 5;

// `duration_delta` 单次上报上限（秒），与服务端限幅一致
const DELTA_LIMIT = 60;

/**
 * 片尾完成线：剩余多少秒以内算「到达片尾」
 * @param {number} duration 视频总时长（秒）
 * @returns {number} 剩余秒数阈值
 */
function finishLine(duration) {
	const dur = Number(duration) || 0;
	if (dur <= 0) return 0;
	return Math.min(FINISH_GAP_SECONDS, dur * 0.05);
}

/**
 * 是否已达完课线（通道③的本地实现，与服务端逐字一致）
 * @param {number} position 当前播放位置（秒）
 * @param {number} duration 视频总时长（秒）
 * @returns {boolean}
 */
export function isVideoFinished(position, duration) {
	const pos = Number(position) || 0;
	const dur = Number(duration) || 0;
	if (dur <= 0) return false;
	return dur - pos <= finishLine(dur);
}

/**
 * 观看秒数增量限幅（防刷，上限与服务端一致；负数归零）
 * @param {number} seconds 本次待上报的真实观看秒数
 * @returns {number} 取整并限幅后的增量
 */
export function clampDelta(seconds) {
	const s = Math.round(Number(seconds) || 0);
	if (s <= 0) return 0;
	return s > DELTA_LIMIT ? DELTA_LIMIT : s;
}
