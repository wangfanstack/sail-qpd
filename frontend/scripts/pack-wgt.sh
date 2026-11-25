#!/usr/bin/env bash
# 制作 wgt 资源升级包（热更新用）。
#
# HBuilderX CLI 的 `cli publish wgt` 底层依赖「生成本地打包 App 资源」，本项目未走该 GUI 流程，
# 因此本脚本直接：用 HBuilderX 内置的 Vue3/Vite 编译器产出 app-plus 资源后，自行打包成 .wgt。
# （wgt 本质即 app-plus 编译产物目录的 zip：解压后顶层为 manifest.json / app-service.js ...）
#
# 用法:
#   交互:   bash scripts/pack-wgt.sh
#   非交互: bash scripts/pack-wgt.sh <env> [name]
#     env:  beta | prod | pre   (默认 prod)
#     name: 导出文件名(不含 .wgt)，可选，默认 <环境前缀><versionName>.wgt
#
# 前置条件:
#   1. HBuilderX 已安装（仅需用于定位其内置 uniapp-cli 编译链，路径写死 macOS 默认位置）；
#   2. wgt 的 versionCode 取自 manifest.json（由 vite.config.js 从 config/.env.<env>.json
#      注入），需高于已安装 App 版本才能热更新生效；
#   3. APP_ENV 透传给编译子进程，确保按正确环境改写 manifest。
set -euo pipefail

# 公共：子进程清理（终止命令时自动杀掉对应 node 进程及其派生进程）
source "$(dirname "$0")/_common.sh"

# 交互选择：菜单打印到 stderr，选中项输出到 stdout（供 $(...) 捕获）。
select_one() {
  local prompt="$1"; shift
  local opts=("$@")
  local i
  echo "$prompt" >&2
  for i in "${!opts[@]}"; do echo "  $((i + 1))) ${opts[$i]}" >&2; done
  local choice
  read -r -p "请选择 [1-${#opts[@]}，回车默认 ${opts[0]}]: " choice >&2
  if [[ "$choice" =~ ^[0-9]+$ ]] && [ "$choice" -ge 1 ] && [ "$choice" -le "${#opts[@]}" ]; then
    echo "${opts[$((choice - 1))]}"
  else
    echo "${opts[0]}"
  fi
}

ENV="${1:-}"
NAME="${2:-}"

if [ -z "$ENV" ]; then
  if [ ! -t 0 ]; then
    echo "非交互环境，请指定环境: bash scripts/pack-wgt.sh <beta|prod|pre> [name]" >&2
    exit 1
  fi
  ENV=$(select_one "请选择打包环境:" prod beta pre)
fi

PROJECT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
HX_ROOT="/Applications/HBuilderX.app/Contents/HBuilderX"
HX_PLUGINS="$HX_ROOT/plugins"
UNI_BIN="$HX_PLUGINS/uniapp-cli-vite/node_modules/@dcloudio/vite-plugin-uni/bin/uni.js"

# 版本号自增由 vite.config.js 执行，本脚本通过 YK_BUMP=1 显式声明「本次是打包场景」。
# （uni.sh 的 dev/build 会置 YK_BUMP=0；HBuilderX「发行」不设该变量，走 vite.config.js 的兜底分支。）
# 之所以不在此处直接调 bump-version.js：wgt 编译与 app-service/nvue 两遍构建都读同一份配置，
# 由 vite.config.js 统一处理才能避免重复递增（+2）。

export APP_ENV="$ENV"
export NODE_ENV="production"
export YK_BUMP=1

# ── 环境注入说明 ──
# `__ENV__` 由 vite.config.js 的 define 在**编译期**注入，对主 bundle 与 nvue 编译链
# 同时生效（已实测 app 产物中 `__ENV__` 残留 0 处），因此不再需要临时改写
# config/.build-env.js。该文件仍保留为 HBuilderX 图形界面的环境开关，但脚本构建
# 通过 APP_ENV 显式指定环境（优先级更高），互不干扰。

echo "▶ 制作 wgt: 环境 $ENV"

# ---- 1) Vite(Vue3) 编译 app-plus 资源（产物: unpackage/dist/build/app-plus）----
export UNI_INPUT_DIR="$PROJECT_DIR"
export UNI_OUTPUT_DIR="$PROJECT_DIR/unpackage/dist/build/app-plus"
export UNI_PLATFORM="app"
export UNI_HBUILDERX_PLUGINS="$HX_PLUGINS"
export HX_APP_ROOT="$HX_ROOT"
cd "$HX_PLUGINS/uniapp-cli-vite"
run_tracked node "$UNI_BIN" build -p app

# ---- 2) 将 app-plus 编译产物打包成 .wgt（热更新包）----
# wgt = app-plus 产物目录内容的 zip（解压后顶层为 manifest.json / app-service.js 等）
WGT_DIR="$PROJECT_DIR/unpackage/release"
mkdir -p "$WGT_DIR"

# 读取 bump 后的版本号（vite.config.js 已将其写入根 manifest.json）
VERSION_NAME=$(node -e 'const fs=require("fs");try{const m=JSON.parse(fs.readFileSync(process.argv[1],"utf8"));console.log(m.versionName||"")}catch(e){}' "$PROJECT_DIR/manifest.json" 2>/dev/null || true)

# 环境前缀：beta->b  prod->p  pre->r（与历史 release 命名 b1.1.x / p1.0.x 保持一致）
case "$ENV" in
  beta) PREFIX="b" ;;
  prod) PREFIX="p" ;;
  pre)  PREFIX="r" ;;
  *)    PREFIX="" ;;
esac
WGT_NAME="${NAME:-${PREFIX}${VERSION_NAME}}.wgt"
WGT_PATH="$WGT_DIR/$WGT_NAME"
rm -f "$WGT_PATH"

( cd "$PROJECT_DIR/unpackage/dist/build/app-plus" && zip -r -X -q "$WGT_PATH" . )

echo "✔ wgt 已生成: $WGT_PATH"
echo "  版本: ${VERSION_NAME:-未知}  大小: $(du -h "$WGT_PATH" | cut -f1)"
