#!/usr/bin/env bash
# =============================================================
# pack.sh — UniApp 项目侧通用打包包装脚本
# 放置位置：拷贝到你的 UniApp 项目根目录下的 scripts/pack.sh
#
# 用法（在 UniApp 项目根目录执行）：
#   ./scripts/pack.sh --key-alias mykey --key-pass '***' --store-pass '***'
#
# 脚本基于自身位置自动推导本项目资源（无需手写任何路径）：
#   scripts/ 的父目录 = 项目根
#   manifest : <项目根>/manifest.json
#   wgt      : <项目根>/unpackage/release/<appid>/www  (或首个找到的 .wgt)
#   keystore : <项目根>/certs/key.keystore
#
# 图标/启动图由 build.py 直接解析 manifest.json 获取（与云打包一致），
# 本脚本不处理图片路径。仅证书密码等敏感信息通过命令行/环境变量传入。
# 本脚本不含任何资源路径，避免路径拼写错误。
# =============================================================

set -euo pipefail

# 脚本自身所在目录（UniApp 项目的 scripts/）
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# 资源根 = scripts 的父目录，即 UniApp 项目根
PROJECT="$(dirname "$SCRIPT_DIR")"

# ---- 外部离线 SDK 壳工程位置（仅此一处需按实际配置）----
# 默认假设 UniApp 项目与壳工程同级；如不在同级请改为绝对路径，例如：
# SDK_BUILD="/Users/xxx/HBuilder-HelloUniApp/scripts/build.py"
SDK_BUILD="/Users/hozik/workspace/Android-SDK@5.23.82669_20260804/HBuilder-HelloUniApp/scripts/build.py"

# ---- 1. 基于 PROJECT 定位资源（全部推导，零手写）----
MANIFEST="$PROJECT/manifest.json"
KEYSTORE="$PROJECT/certs/key.keystore"

# 优先用 manifest.json 的 appid 定位 WWW，避免 find 匹配到 release 下遗留的其他 appid 目录（防止错包/旧包）。
# 回退：找不到再尝试 .wgt 包。
APPID="$(node -e 'const fs=require("fs");try{const m=JSON.parse(fs.readFileSync(process.argv[1],"utf8"));console.log(m.appid||"")}catch(e){}' "$MANIFEST" 2>/dev/null || true)"
WGT_DIR=""
if [ -n "$APPID" ] && [ -d "$PROJECT/unpackage/release/$APPID/www" ]; then
  WGT_DIR="$PROJECT/unpackage/release/$APPID/www"
else
  WGT_DIR="$(find "$PROJECT/unpackage/release" -maxdepth 2 -type d -name www 2>/dev/null | head -n1)"
fi
WGT_ZIP="$(find "$PROJECT" -maxdepth 3 -type f -name '*.wgt' 2>/dev/null | head -n1)"
if [ -n "$WGT_DIR" ]; then
  WGT="$WGT_DIR"
elif [ -n "$WGT_ZIP" ]; then
  WGT="$WGT_ZIP"
else
  WGT=""
fi

# ---- 2. 校验必要文件 ----
[ -f "$MANIFEST" ] || { echo "[pack][ERROR] 找不到 manifest.json: $MANIFEST" >&2; exit 1; }
[ -n "$WGT" ]      || { echo "[pack][ERROR] 找不到 wgt 资源（$PROJECT/unpackage/release/*/www 或 *.wgt）" >&2; exit 1; }
[ -f "$KEYSTORE" ] || { echo "[pack][ERROR] 找不到证书: $KEYSTORE" >&2; exit 1; }
[ -f "$SDK_BUILD" ]|| { echo "[pack][ERROR] 找不到壳工程 build.py: $SDK_BUILD" >&2; exit 1; }

# ---- 3. 仅收集敏感信息（密码）----
ALIAS="${KEY_ALIAS:-}"
KEY_PASS="${KEY_PASS:-}"
STORE_PASS="${STORE_PASS:-}"
FLAVOR="release"
PLUGINS=""
NO_GRADLE=""

while [ $# -gt 0 ]; do
  case "$1" in
    --key-alias)  ALIAS="$2"; shift 2;;
    --key-pass)   KEY_PASS="$2"; shift 2;;
    --store-pass) STORE_PASS="$2"; shift 2;;
    --flavor)     FLAVOR="$2"; shift 2;;
    --plugins)    PLUGINS="$2"; shift 2;;
    --no-gradle)  NO_GRADLE="1"; shift;;
    *) echo "[pack][WARN] 忽略未知参数: $1"; shift;;
  esac
done

[ -n "$ALIAS" ]     || { echo "[pack][ERROR] 缺少 --key-alias 或环境变量 KEY_ALIAS" >&2; exit 1; }
[ -n "$KEY_PASS" ]  || { echo "[pack][ERROR] 缺少 --key-pass 或环境变量 KEY_PASS" >&2; exit 1; }
[ -n "$STORE_PASS" ]|| { echo "[pack][ERROR] 缺少 --store-pass 或环境变量 STORE_PASS" >&2; exit 1; }

# ---- 4. 调用壳工程 build.py ----
# （TRTC 离线壳补丁已并入 build.py：腾讯 Maven/LiteAVSDK 依赖注入、livepusher 冲突排除、
#   patch_plugins 多 module 声明、patch_permissions 权限全集，见 build.py 相关函数，
#   patch-shell.sh 已退役不再调用）
# 传入 --project 让 build.py 基于项目根解析 manifest 里的图标/启动图相对路径
echo "[pack] 资源已自动定位："
echo "  project  = $PROJECT"
echo "  manifest = $MANIFEST"
echo "  wgt      = $WGT"
echo "  keystore = $KEYSTORE"
echo "  flavor   = $FLAVOR"

EXTRA_ARGS=()
[ -n "$PLUGINS" ]&& EXTRA_ARGS+=(--plugins "$PLUGINS")
[ -n "$NO_GRADLE" ]&& EXTRA_ARGS+=(--no-gradle)

python3 "$SDK_BUILD" \
  --manifest "$MANIFEST" \
  --project "$PROJECT" \
  --wgt "$WGT" \
  --keystore "$KEYSTORE" \
  --key-alias "$ALIAS" \
  --key-pass "$KEY_PASS" \
  --store-pass "$STORE_PASS" \
  --flavor "$FLAVOR" \
  ${EXTRA_ARGS[@]+"${EXTRA_ARGS[@]}"}
