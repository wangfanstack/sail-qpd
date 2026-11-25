#!/usr/bin/env bash
# 统一调用 HBuilderX 内置的 uni CLI 进行 dev / build（VUE3 / Vite 版 uniapp-cli-vite）。
# 与 VUE3 版本对齐：通过参数指定平台与环境，并把 APP_ENV 注入构建链路。
#
# 用法:
#   交互:   bash scripts/uni.sh <dev|build>
#   非交互: bash scripts/uni.sh <dev|build> <platform> <env>
#     platform: h5 | app | mp-weixin
#     env:      beta | prod | pre
#
# 说明：
#   - NODE_ENV 由 dev/build 决定（development / production）；
#   - APP_ENV 通过环境变量注入；环境名在**构建期**由 vite.config.js#resolveEnvName 解析
#     （优先级：APP_ENV > config/.build-env.js > NODE_ENV），并通过 define 以 __ENV__
#     内联进产物，config/env.js 再以 `export default __ENV__` 消费；
#     manifest.json 的 name/appid/description/schemes/version*/sdkConfigs/proxy 等
#     由 vite.config.js 按所选环境改写（旧的 vue.config.js 已随 Vue3 迁移删除）。
#   - 选 app 端且为交互模式时，会枚举本机可用设备/模拟器，可选「运行到设备」。
#     该能力依赖最新版 HBuilderX（5.0+）自带的 `cli launch`（纯 CLI 模式，无需打开 IDE）。
set -euo pipefail

# 交互选择：菜单打印到 stderr，选中项输出到 stdout（供 $(...) 捕获）。
# 用法: select_one "提示语" "选项1" "选项2" ...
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

CMD="${1:?用法: uni.sh <dev|build> [platform] [env]}"
case "$CMD" in
  dev|build) ;;
  *) echo "第一个参数必须是 dev 或 build" >&2; exit 1 ;;
esac

PLATFORM="${2:-}"
ENV="${3:-}"

if [ -z "$PLATFORM" ]; then
  if [ ! -t 0 ]; then
    echo "非交互环境，请显式指定端: bash scripts/uni.sh $CMD <h5|app|mp-weixin> <env>" >&2
    exit 1
  fi
  PLATFORM=$(select_one "请选择运行端:" h5 app mp-weixin)
fi

if [ -z "$ENV" ]; then
  if [ ! -t 0 ]; then
    echo "非交互环境，请显式指定环境: bash scripts/uni.sh $CMD $PLATFORM <beta|prod|pre>" >&2
    exit 1
  fi
  ENV=$(select_one "请选择环境:" beta prod pre)
fi

echo "▶ 运行: $CMD | 端: $PLATFORM | 环境: $ENV"

# ---- 路径 ----
HX_ROOT="/Applications/HBuilderX.app/Contents/HBuilderX"
HX_PLUGINS="$HX_ROOT/plugins"
UNI_BIN="$HX_PLUGINS/uniapp-cli-vite/node_modules/@dcloudio/vite-plugin-uni/bin/uni.js"
PROJECT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
HX_CLI="/Applications/HBuilderX.app/Contents/MacOS/cli"

# 定位 HBuilderX CLI（可被环境变量 HBUILDERX_CLI 覆盖）
detect_hx_cli() {
  if [ -x "$HX_CLI" ]; then return 0; fi
  if [ -n "${HBUILDERX_CLI:-}" ] && [ -x "$HBUILDERX_CLI" ]; then
    HX_CLI="$HBUILDERX_CLI"; return 0
  fi
  return 1
}

# ---- 公共：子进程清理（终止命令时自动杀掉对应 node / cli 进程及其派生进程）----
source "$(dirname "$0")/_common.sh"

# 枚举本机可用设备/模拟器。
# 输出格式（每行）: 显示名|deviceId|platform|iosTarget
#   platform: android | ios
#   iosTarget: device | simulator（仅 ios 需要）
enumerate_devices() {
  # Android 真机（adb）
  if command -v adb >/dev/null 2>&1; then
    while read -r sn state; do
      [ -z "$sn" ] && continue
      [ "$state" != "device" ] && continue
      printf 'Android 真机 (%s)|%s|android|\n' "$sn" "$sn"
    done < <(adb devices 2>/dev/null | grep -v '^List' | grep -v '^$')
  fi
  # iOS 模拟器（xcrun simctl）
  if command -v xcrun >/dev/null 2>&1; then
    while read -r line; do
      [ -z "$line" ] && continue
      local udid name
      udid=$(echo "$line" | grep -oE '[0-9A-Fa-f-]{8,}' | head -1)
      name=$(echo "$line" | sed -E 's/\([0-9A-Fa-f-]{8,}\)//; s/\([A-Za-z]+\)//; s/^[[:space:]-]+//; s/[[:space:]]+$//')
      [ -z "$udid" ] && continue
      printf 'iOS 模拟器: %s|%s|ios|simulator\n' "$name" "$udid"
    done < <(xcrun simctl list devices available 2>/dev/null | grep -E '\([0-9A-Fa-f-]{8,}\)')
  fi
  # iOS 真机（可选：libimobiledevice 的 idevice_id）
  if command -v idevice_id >/dev/null 2>&1; then
    while read -r udid; do
      [ -z "$udid" ] && continue
      printf 'iOS 真机 (%s)|%s|ios|device\n' "$udid" "$udid"
    done < <(idevice_id -l 2>/dev/null)
  fi
}

# 运行 App 到指定设备（纯 CLI 模式，无需打开 HBuilderX IDE）。
launch_to_device() {
  local deviceId="$1" platform="$2" iosTarget="${3:-}"
  if ! detect_hx_cli; then
    echo "未找到 HBuilderX CLI，无法运行到设备。" >&2
    echo "  期望路径: /Applications/HBuilderX.app/Contents/MacOS/cli" >&2
    echo "  或通过环境变量 HBUILDERX_CLI 指定。" >&2
    return 1
  fi
  # 尽量把当前环境注入 HBuilderX CLI 编译链路（VUE2 下运行时是否生效见 README 限制说明）
  export APP_ENV="$ENV"
  echo "▶ 运行 App 到设备: platform=$platform${iosTarget:+ iosTarget=$iosTarget} deviceId=$deviceId"
  if [ "$platform" = "ios" ]; then
    run_tracked "$HX_CLI" launch app-ios --project "$PROJECT_DIR" --iosTarget "$iosTarget" --deviceId "$deviceId"
  else
    run_tracked "$HX_CLI" launch app-android --project "$PROJECT_DIR" --deviceId "$deviceId"
  fi
}

# ---- App 端（仅 dev）：可选运行到设备（真机/模拟器调试）----
# build app 只生成离线打包资源，不安装运行，故不在此弹设备菜单。
if [ "$PLATFORM" = "app" ] && [ "$CMD" = "dev" ] && [ -t 0 ]; then
  DEVICES=()
  while IFS= read -r line; do
    [ -z "$line" ] && continue
    DEVICES+=("$line")
  done < <(enumerate_devices || true)
  if [ "${#DEVICES[@]}" -gt 0 ]; then
    echo "" >&2
    echo "检测到以下可用设备/模拟器:" >&2
    for i in "${!DEVICES[@]}"; do
      IFS='|' read -r dname _ _ _ <<< "${DEVICES[$i]}"
      echo "  $((i + 1))) $dname" >&2
    done
    echo "  $((${#DEVICES[@]} + 1))) 仅编译资源（不运行到设备）" >&2
    read -r -p "是否运行到设备？[1-$((${#DEVICES[@]} + 1))，回车默认仅编译]: " dc >&2
    if [[ "$dc" =~ ^[0-9]+$ ]] && [ "$dc" -ge 1 ] && [ "$dc" -le "${#DEVICES[@]}" ]; then
      IFS='|' read -r dname dId dplat dios <<< "${DEVICES[$((dc - 1))]}"
      if launch_to_device "$dId" "$dplat" "$dios"; then
        exit 0
      fi
      echo "运行到设备失败，回退到仅编译资源。" >&2
    fi
  else
    echo "未检测到可用设备/模拟器（安卓请确认 adb 已连接；iOS 模拟器请先启动），仅执行编译。" >&2
  fi
fi

# ---- 默认：Vite(Vue3) 编译（产出 unpackage/dist/build/<platform>）----
# 说明：Vue3 编译器（uniapp-cli-vite）只需 `-p <platform>`；构建命令为 `build -p <platform>`。
# app 端平台参数用 `app`（编译器内部等价 app-plus），但产物目录沿用 app-plus 以兼容打包脚本。
export NODE_ENV="$([ "$CMD" = "build" ] && echo production || echo development)"
export APP_ENV="$ENV"
# 版本号自增策略（vite.config.js §2 读取）：
#   dev / build 一律**不**递增；只有 pack:app、pack:wgt 脚本与 HBuilderX「发行」才递增。
#   这里显式置 0，dev 与 build 都适用；用 :-0 是为了不覆盖上层调用者的显式声明。
export YK_BUMP="${YK_BUMP:-0}"
export UNI_INPUT_DIR="$PROJECT_DIR"
if [ "$PLATFORM" = "app" ]; then
  export UNI_OUTPUT_DIR="$PROJECT_DIR/unpackage/dist/build/app-plus"
else
  export UNI_OUTPUT_DIR="$PROJECT_DIR/unpackage/dist/build/$PLATFORM"
fi
export UNI_PLATFORM="$PLATFORM"
export UNI_HBUILDERX_PLUGINS="$HX_PLUGINS"
export HX_APP_ROOT="$HX_ROOT"

# 优先使用 HBuilderX 内置 node（与 IDE 编译环境一致，避免系统 Node 版本差异）
HX_NODE="$HX_ROOT/plugins/node18/bin/node"
NODE_BIN="${UNI_NODE:-$([ -x "$HX_NODE" ] && echo "$HX_NODE" || echo node)}"

cd "$HX_PLUGINS/uniapp-cli-vite"
if [ "$CMD" = "build" ]; then
  run_tracked "$NODE_BIN" "$UNI_BIN" build -p "$PLATFORM"
else
  run_tracked "$NODE_BIN" "$UNI_BIN" -p "$PLATFORM"
fi
