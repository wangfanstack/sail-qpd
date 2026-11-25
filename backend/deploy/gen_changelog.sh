#!/usr/bin/env bash
# ============================================================================
# 生产部署变更记录生成器（只读工具）
#
# 作用：对比两个提交，自动产出「变更记录骨架」：
#   1) 新增 / 修改 / 删除 / 改名 文件清单（含数量统计）
#   2) sql/ 下变更脚本及其头部说明（直接用作 SQL 清单）
#   3) 依赖 / 配置 / 新增类 的部署提醒
#   4) 可直接粘贴的部署命令与「新增文件落地检查」循环
#
# 用法：
#   ./deploy/gen_changelog.sh <生产当前commit> [目标commit] [-o 输出文件]
#   ./deploy/gen_changelog.sh a3f294b HEAD
#   ./deploy/gen_changelog.sh a3f294b HEAD -o tmp/CR-20261022-01.md
#
#   <生产当前commit> 必传：在服务器执行 `git rev-parse HEAD` 得到。
#   [目标commit]     默认 HEAD。
#
# 安全说明：本脚本只执行 git 只读命令，不修改文件、不连接服务器、不执行 SQL。
# 兼容性：兼容 macOS 自带 bash 3.2（不使用 mapfile / 关联数组）。
# ============================================================================

set -o pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT" || { echo "无法进入项目根目录: $ROOT"; exit 1; }

OUT=""
POSITIONAL=()
while [ $# -gt 0 ]; do
    case "$1" in
        -h|--help)
            sed -n '2,26p' "${BASH_SOURCE[0]}" | sed 's/^# \{0,1\}//'
            exit 0
            ;;
        -o|--output)
            [ -z "${2:-}" ] && { echo "错误：-o 需要文件路径"; exit 1; }
            OUT="$2"
            shift 2
            ;;
        *)
            POSITIONAL+=("$1")
            shift
            ;;
    esac
done

BASE="${POSITIONAL[0]:-}"
HEAD="${POSITIONAL[1]:-HEAD}"

if [ -z "$BASE" ]; then
    echo "错误：必须指定「生产当前 commit」。"
    echo "      在服务器执行 git rev-parse HEAD 获取，例如："
    echo "      ./deploy/gen_changelog.sh a3f294b"
    exit 1
fi

git rev-parse --verify "$BASE" >/dev/null 2>&1 || { echo "错误：提交不存在 -> $BASE"; exit 1; }
git rev-parse --verify "$HEAD" >/dev/null 2>&1 || { echo "错误：提交不存在 -> $HEAD"; exit 1; }

BASE_SHA="$(git rev-parse --short "$BASE")"
HEAD_SHA="$(git rev-parse --short "$HEAD")"
BRANCH="$(git rev-parse --abbrev-ref HEAD)"
NOW="$(date '+%Y-%m-%d %H:%M')"

# ---- 采集差异（-M 启用改名检测）----
NEW_FILES=()
MOD_FILES=()
DEL_FILES=()
REN_FILES=()

while IFS=$'\t' read -r status p1 p2; do
    [ -z "${status:-}" ] && continue
    case "$status" in
        A*) NEW_FILES+=("$p1") ;;
        M*|T*) MOD_FILES+=("$p1") ;;
        D*) DEL_FILES+=("$p1") ;;
        R*|C*)
            REN_FILES+=("$p1 → $p2")
            NEW_FILES+=("$p2")          # 改名后的新路径同样需要落地检查
            ;;
    esac
done < <(git -c core.quotePath=false --no-pager diff --name-status -M "$BASE" "$HEAD")

TOTAL_CHANGED=$(( ${#NEW_FILES[@]} + ${#MOD_FILES[@]} + ${#DEL_FILES[@]} ))

# 运行时相关文件数（docs/ tests/ 等随 git 同步但不参与运行）
RUNTIME_COUNT=0
for f in ${NEW_FILES[@]+"${NEW_FILES[@]}"} ${MOD_FILES[@]+"${MOD_FILES[@]}"} ${DEL_FILES[@]+"${DEL_FILES[@]}"}; do
    case "$f" in
        app/*|config/*|public/*|sql/*|process/*|start.php|composer.json|composer.lock|webman)
            RUNTIME_COUNT=$((RUNTIME_COUNT + 1)) ;;
    esac
done

# ---- 生成输出 ----
emit() {
    cat <<EOF
# 变更记录 CR-$(date '+%Y%m%d')-01

> 本文件由 \`deploy/gen_changelog.sh\` 自动生成（$NOW），**仅作骨架**，
> 请补充「变更说明 / 核对人 / 核对结果 / 回滚方案」后再提交核对。

## 基本信息

| 项目 | 内容 |
|---|---|
| 变更编号 | CR-$(date '+%Y%m%d')-01 |
| 变更标题 | （填写） |
| 关联需求/缺陷 | （填写） |
| 分支 / 提交范围 | \`$BRANCH\` / \`$BASE_SHA..$HEAD_SHA\` |
| 文件数量 | 新增 ${#NEW_FILES[@]}　修改 ${#MOD_FILES[@]}　删除 ${#DEL_FILES[@]}　改名 ${#REN_FILES[@]} |
| 运行时相关 | $RUNTIME_COUNT 个（其余为 docs/ tests/ 等，随 git 同步但不参与运行） |
| 开发 / 核对人 | （填写，核对人不得为开发本人） |

---
EOF

    if [ "$TOTAL_CHANGED" -eq 0 ]; then
        echo
        echo "> ⚠️ 两个提交之间**没有代码差异**。请确认「生产当前 commit」是否正确。"
        return
    fi

    # 1) 新增
    echo
    echo "## 1. 新增文件（${#NEW_FILES[@]} 个）"
    echo
    if [ "${#NEW_FILES[@]}" -eq 0 ]; then
        echo "无。"
    else
        echo "> ⚠️ **历史事故均源于漏传新增文件，必须逐个勾选确认。**"
        echo
        echo "| # | 文件路径 | 已核对 |"
        echo "|---|---|---|"
        local i=1
        for f in "${NEW_FILES[@]}"; do
            echo "| $i | \`$f\` | ☐ |"
            i=$((i + 1))
        done
    fi

    # 2) 修改
    echo
    echo "## 2. 修改文件（${#MOD_FILES[@]} 个）"
    echo
    if [ "${#MOD_FILES[@]}" -eq 0 ]; then
        echo "无。"
    else
        echo "| # | 文件路径 | 已核对 |"
        echo "|---|---|---|"
        local i=1
        for f in "${MOD_FILES[@]}"; do
            echo "| $i | \`$f\` | ☐ |"
            i=$((i + 1))
        done
    fi

    # 3) 删除 / 改名
    echo
    echo "## 3. 删除与改名"
    echo
    if [ "${#DEL_FILES[@]}" -eq 0 ] && [ "${#REN_FILES[@]}" -eq 0 ]; then
        echo "无。"
    else
        if [ "${#DEL_FILES[@]}" -gt 0 ]; then
            echo "**删除（需确认无残留引用）**"
            echo
            for f in "${DEL_FILES[@]}"; do
                echo "- \`$f\`"
            done
            echo
        fi
        if [ "${#REN_FILES[@]}" -gt 0 ]; then
            echo "**改名**"
            echo
            for f in "${REN_FILES[@]}"; do
                echo "- \`$f\`"
            done
        fi
    fi

    # 4) SQL 清单
    echo
    echo "## 4. SQL 清单"
    echo
    SQL_LIST=""
    for f in "${NEW_FILES[@]}" "${MOD_FILES[@]}"; do
        case "$f" in
            sql/*.sql) SQL_LIST="$SQL_LIST$f"$'\n' ;;
        esac
    done
    SQL_LIST="$(printf '%s' "$SQL_LIST" | grep -v '^$' || true)"

    if [ -z "$SQL_LIST" ]; then
        echo "本次**无** SQL 脚本变更。"
    else
        echo "> 按「执行顺序」重排后逐条执行；每条执行完立即勾选。"
        echo
        echo "| 顺序 | 脚本 | 类型 | 幂等 | 回滚方式 | 已执行 |"
        echo "|---|---|---|---|---|---|"
        local i=1
        while IFS= read -r f; do
            [ -z "$f" ] && continue
            echo "| $i | \`$f\` | ☐DDL ☐DML | ☐是 ☐否 | （填写） | ☐ |"
            i=$((i + 1))
        done <<< "$SQL_LIST"
        echo
        echo "**脚本头部说明（供撰写变更说明参考）**"
        echo
        while IFS= read -r f; do
            [ -z "$f" ] && continue
            [ -f "$f" ] || continue
            echo "<details><summary><code>$f</code></summary>"
            echo
            echo '```'
            grep -m 6 -E '^--' "$f" | sed 's/^--[[:space:]]*//' || true
            echo '```'
            echo
            echo "</details>"
            echo
        done <<< "$SQL_LIST"
    fi

    # 5) 提醒
    echo
    echo "## 5. 部署提醒（由脚本自动识别）"
    echo
    REMIND=0

    if printf '%s\n' "${MOD_FILES[@]}" "${NEW_FILES[@]}" "${DEL_FILES[@]}" 2>/dev/null | grep -qE '^composer\.(json|lock)$'; then
        REMIND=1
        echo "- 🔴 **依赖变更**：服务器需执行 \`composer install --no-dev\`，之后必须 \`php start.php restart -d\`（不能只 reload）。"
    fi

    if printf '%s\n' "${MOD_FILES[@]}" "${NEW_FILES[@]}" 2>/dev/null | grep -qE '^(config/|process/|start\.php$)'; then
        REMIND=1
        echo "- 🔴 **配置/进程定义变更**：必须 \`php start.php restart -d\`（\`reload\` 不会重载 config）。"
    fi

    if printf '%s\n' "${MOD_FILES[@]}" "${NEW_FILES[@]}" 2>/dev/null | grep -qE '^config/'; then
        echo "- 🟡 新增 \`config/*.php\` 时，确认生产 \`.env\` 已补齐对应变量（\`.env\` 被 gitignore，不会随 git 过去）。"
    fi

    if printf '%s\n' "${NEW_FILES[@]}" 2>/dev/null | grep -qE '^app/.*\.php$'; then
        REMIND=1
        echo "- 🔴 **新增 PHP 类**：部署后必须验证文件落地与类可加载（见下方检查命令），否则会 \`Class not found\`。"
    fi

    if printf '%s\n' "${NEW_FILES[@]}" "${MOD_FILES[@]}" 2>/dev/null | grep -qE 'menu.*\.sql$|system_menus|system_admin_rule'; then
        echo "- 🟡 涉及后台菜单/权限：执行 SQL 后需「后台 → 权限管理 → 刷新缓存」并**重新登录**管理员。"
    fi

    if printf '%s\n' "${NEW_FILES[@]}" "${MOD_FILES[@]}" 2>/dev/null | grep -qE '^app/admin/view/|^public/'; then
        echo "- 🟡 含模板/静态资源：确认服务器目录权限正确（\`runtime/\`、\`public/\` 需可写）。"
    fi

    if [ "$REMIND" -eq 0 ]; then
        echo "无特殊提醒（仍建议按规范执行 reload 与验证）。"
    fi

    # 6) 执行命令
    echo
    echo "## 6. 部署命令（可直接粘贴，逐段执行）"
    echo
    cat <<'EOF'
```bash
# ---------- 阶段 0：记录生产现场（回滚基准） ----------
cd /www/wwwroot/mall-2601.com
git rev-parse HEAD          # ← 存档到变更记录
git status --short          # 必须为空！非空先查清原因

# ---------- 阶段 1：备份 ----------
git tag -f pre_deploy_$(date +%Y%m%d_%H%M)

# ---------- 阶段 2：代码对齐（严禁逐文件上传） ----------
git fetch origin && git checkout new_permission && git pull --ff-only
git status --short          # 应无输出
git rev-parse HEAD          # 应与预期提交一致

# ---------- 阶段 3：执行 SQL（按第 4 节顺序，逐条） ----------
# mysql -u<user> -p<db> < sql/patch_xxx.sql

# ---------- 阶段 4：重载进程（必做） ----------
php start.php reload        # 仅代码变更
# php start.php restart -d  # 依赖/配置/进程定义变更时用这个

# ---------- 阶段 5：验证 ----------
php start.php status
tail -f runtime/logs/default-$(date +%F).log | grep -E "ERROR|not found|SQLSTATE"
```
EOF

    # 7) 新增文件落地检查
    echo
    echo "## 7. 新增文件落地检查（部署后执行）"
    echo
    if [ "${#NEW_FILES[@]}" -eq 0 ]; then
        echo "无新增文件。"
    else
        echo '```bash'
        echo "cd /www/wwwroot/mall-2601.com"
        echo "while IFS= read -r f; do [ -e \"\$f\" ] && echo \"OK   \$f\" || echo \"缺失 \$f\"; done <<'FILELIST'"
        for f in "${NEW_FILES[@]}"; do
            echo "$f"
        done
        echo "FILELIST"
        echo '```'
    fi

    # 8) 回滚
    echo
    echo "## 8. 回滚信息"
    echo
    echo "| 项目 | 内容 |"
    echo "|---|---|"
    echo "| 部署前生产 commit | \`$BASE_SHA\` |"
    echo "| 回滚命令 | \`git checkout $BASE_SHA && php start.php reload\`（改配置用 restart -d） |"
    echo "| 回滚 SQL | （逐条填写，或指向脚本内回滚段） |"
}

if [ -n "$OUT" ]; then
    mkdir -p "$(dirname "$OUT")"
    emit > "$OUT"
    echo "已生成：$OUT"
    echo "提示：请补全「变更说明 / 核对人 / 回滚 SQL」后交由核对人复审。"
else
    emit
fi
