#!/usr/bin/env bash
# 去掉「圆圆形象」素材的纯色/浅绿背景，输出带透明通道的版本（AI 形象用）。
# 单帧图片与多帧动图（GIF）都支持：动图逐帧抠图后重新组装，保留每帧延时与循环次数。
#
# 抠图原理（踩过坑后的结论）：
#   1) 一开始用「偏绿判定 + 洪泛」的硬阈值 —— GIF 是调色板图、背景带抖动噪点，
#      阈值会把噪点当成人像，结果背景残留成一块块花纹，脸上还被戳出小孔。
#   2) 改为 ImageMagick 的 fuzz 容差洪泛（从左上角把与背景相近的连通区域一次性涂透明），
#      对渐变/抖动的背景非常稳：背景干净、人像完整，只在边缘留一圈很淡的浅色描边。
#   3) fuzz 越大边缘越干净，但过大会啃到手掌、白衬衫这类浅色部分；实测 13% 左右最稳，
#      可用 FUZZ=xx 覆盖（例：FUZZ=10 bash scripts/key-avatar-bg.sh in.gif out.gif）。
#
# 用法:
#   bash scripts/key-avatar-bg.sh <源图> [输出图]
#   单帧: bash scripts/key-avatar-bg.sh ~/Downloads/圆圆.png static/ai/xxx.png
#   动图: bash scripts/key-avatar-bg.sh ~/Downloads/圆圆动图.gif static/ai/avatar-anim.gif
#
# 依赖 ImageMagick（默认用本机 ServBay 的 magick，可用 MAGICK 环境变量覆盖）
set -euo pipefail

MAGICK="${MAGICK:-/Applications/ServBay/bin/magick}"
SRC="${1:?用法: bash scripts/key-avatar-bg.sh <源图> [输出图]}"
OUT="${2:-${SRC%.*}-alpha.png}"
FUZZ="${FUZZ:-13}"
# MODE=transparent（默认）：背景抠成透明；MODE=fill：背景填充成与 AI 页背景一致的渐变
# （GIF 只有 1 位透明，缩放后边缘发糊，若 UI 背景色已知，用 fill 反而更干净融合）
MODE="${MODE:-transparent}"
FILL_TOP="${FILL_TOP:-#DEFAEE}"
FILL_BOTTOM="${FILL_BOTTOM:-#EEFDF6}"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

# 单帧处理：$1 输入帧  $2 输出
key_one() {
  if [ "$MODE" = "fill" ]; then
    # 先把背景洪泛成透明，再盖到「页面同款渐变」上，输出不透明帧（边缘与底色自然融合）
    local w h
    w="$("$MAGICK" identify -format "%w" "$1")"
    h="$("$MAGICK" identify -format "%h" "$1")"
    "$MAGICK" "$1" -alpha set -fuzz "${FUZZ}%" -fill none -draw "alpha 0,0 floodfill" "$TMP/_a.png"
    "$MAGICK" -size "${w}x${h}" gradient:"${FILL_TOP}-${FILL_BOTTOM}" "$TMP/_a.png" \
      -compose over -composite -strip "$2"
  else
    "$MAGICK" "$1" -alpha set -fuzz "${FUZZ}%" -fill none \
      -draw "alpha 0,0 floodfill" -strip "$2"
  fi
}

FRAMES_ALL="$("$MAGICK" identify -format "%n\n" "$SRC")"
FRAMES="${FRAMES_ALL%%$'\n'*}"   # 注意：不能接 `| head -1`，set -o pipefail 下会被 SIGPIPE 打断

if [ "${FRAMES:-1}" -le 1 ]; then
  key_one "$SRC" "$OUT"
  echo "✓ 单帧已输出透明底素材: $OUT （fuzz ${FUZZ}%）"
  exit 0
fi

echo "▶ 检测到动图：${FRAMES} 帧，逐帧抠图（fuzz ${FUZZ}%）…"
"$MAGICK" "$SRC" -coalesce "$TMP/f_%03d.png"                     # 合并成整幅帧，逐帧独立处理
"$MAGICK" identify -format "%T\n" "$SRC" > "$TMP/delays.txt"     # 每帧延时（单位 1/100s）
LOOP="$("$MAGICK" identify -format "%[iterations]" "$SRC[0]" 2>/dev/null || true)"
LOOP="${LOOP:-0}"   # 0 = 无限循环

i=0
ARGS=""
while read -r d; do
  [ -z "$d" ] && continue
  f="$(printf '%s/f_%03d.png' "$TMP" "$i")"
  k="$(printf '%s/k_%03d.png' "$TMP" "$i")"
  key_one "$f" "$k"
  ARGS="$ARGS -delay $d $k"
  i=$((i + 1))
done < "$TMP/delays.txt"

# 透明模式：-layers Optimize 会把「与上一帧相同」的区域涂成透明，依赖 dispose=none 还原，
#   主流浏览器都正确处理，且能明显压体积。
# 填充模式：底色是不透明的，若同样做透明优化，个别解码器处理 dispose 不一致时会露出底下的页面背景，
#   出现花斑 —— 所以填充模式不做该优化，每帧都保留完整底色，稳一点（体积会稍大）。
if [ "$MODE" = "fill" ]; then
  eval "\"$MAGICK\" -loop $LOOP $ARGS \"$OUT\""
  echo "✓ 动图已输出「底色填充」素材: $OUT （${i} 帧，循环 $LOOP，fuzz ${FUZZ}%，底色 ${FILL_TOP}）"
else
  eval "\"$MAGICK\" -loop $LOOP $ARGS -layers Optimize \"$OUT\""
  echo "✓ 动图已输出「透明底」素材: $OUT （${i} 帧，循环 $LOOP，fuzz ${FUZZ}%）"
fi
