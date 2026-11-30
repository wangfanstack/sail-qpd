# SKILL 技能（ai1）

> 合并后端点以 [api-reference.md](api-reference.md) 为准；本文按当前 Controller 生成。

技能由 `ai1_skill` 与 `ai1_skill_file` 组成，`SKILL.md` 为入口，支持 ZIP 导入、AI 草稿与市场上下架。

## 管理后台 - AI 技能（AiSkillController）

前缀 `/ai1/skill`，共 12 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| DELETE | `/ai1/skill/delete-my` | `ai1:skill:delete` | 删除【我的】技能 |
| GET | `/ai1/skill/my-page` | — | 获得【我的】技能分页 |
| GET | `/ai1/skill/market-page` | — | 获得技能市场分页 |
| GET | `/ai1/skill/simple-list` | — | 获得可用技能精简列表 |
| GET | `/ai1/skill/get` | — | 获得技能 |
| GET | `/ai1/skill/page` | `ai1:skill:query` | 获得技能分页（控制台） |
| POST | `/ai1/skill/create-my` | `ai1:skill:create` | 创建【我的】技能 |
| POST | `/ai1/skill/import-my` | `ai1:skill:create` | ZIP 导入【我的】技能 |
| POST | `/ai1/skill/generate-draft` | `ai1:skill:update` | AI 生成 SKILL.md 草稿 |
| POST | `/ai1/skill/optimize-draft` | `ai1:skill:update` | AI 优化 / 改写 SKILL.md 草稿 |
| PUT | `/ai1/skill/update-my` | `ai1:skill:update` | 更新【我的】技能 |
| PUT | `/ai1/skill/update-public-status` | `ai1:skill:publish` | 上架、下架技能市场 |

## 管理后台 - AI 技能文件（AiSkillFileController）

前缀 `/ai1/skill/file`，共 7 个端点。

| 方法 | 路径 | 权限 | 说明 |
|------|------|------|------|
| DELETE | `/ai1/skill/file/delete` | `ai1:skill:update` | 删除技能目录或文件 |
| GET | `/ai1/skill/file/list` | — | 获得技能文件列表 |
| GET | `/ai1/skill/file/get` | — | 获得技能文件 |
| POST | `/ai1/skill/file/create` | `ai1:skill:update` | 创建技能目录或文件 |
| PUT | `/ai1/skill/file/rename` | `ai1:skill:update` | 重命名技能目录或文件 |
| PUT | `/ai1/skill/file/move` | `ai1:skill:update` | 移动技能目录或文件 |
| PUT | `/ai1/skill/file/update-content` | `ai1:skill:update` | 保存技能文件内容 |

## 相关文档

- [README.md](README.md) — 模块概览与功能索引
- [data-model.md](data-model.md) — 表结构与实体关系
- [code-patterns.md](code-patterns.md) — 代码模式
