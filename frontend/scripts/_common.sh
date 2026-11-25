#!/usr/bin/env bash
# 公共片段：子进程清理。
# 被 uni.sh / pack-app.sh / pack-wgt.sh source，统一处理「命令终止时自动杀掉对应进程」。
#
# 机制：把子命令放进独立进程组后台运行，脚本退出/中断时对整个进程组发
# SIGINT 再兜底 SIGTERM，连带杀掉其 fork 的 worker / 派生进程，避免残留。
CHILD_PID=""

cleanup() {
  if [ -n "$CHILD_PID" ] && kill -0 "$CHILD_PID" 2>/dev/null; then
    kill -INT "-$CHILD_PID" 2>/dev/null || true   # 先优雅中断
    sleep 0.3
    kill -TERM "-$CHILD_PID" 2>/dev/null || true  # 兜底强杀
  fi
}
trap cleanup EXIT INT TERM

# 启动一个子命令并纳入清理跟踪（在独立进程组运行，便于整组终止）。
# 用法: run_tracked <cmd> [args...]
run_tracked() {
  set -m                                  # 开启作业控制：后台命令成为新进程组 leader
  "$@" &
  CHILD_PID=$!
  set +m
  wait "$CHILD_PID"
  local rc=$?
  CHILD_PID=""                            # 正常结束即清空，避免后续 PID 复用误杀
  return $rc
}
