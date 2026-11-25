/**
 * 运行期环境配置（浏览器/App 共用）
 *
 * 该对象由构建期注入：vite.config.js 读取 config/.env.<env>.json 后，通过
 * `define: { __ENV__: JSON.stringify(config) }` 以【对象字面量】形式内联，
 * 因此：
 *   - 浏览器端零环境推断、零 require；
 *   - 只有"当前构建所选环境"的一份配置会进入产物（旧实现会把 beta/pre/prod 全打进包）。
 *
 * Node 侧（vite.config.js / scripts/*.sh / bump-version.js）请直接读取 config/.env.<env>.json。
 */
export default __ENV__
