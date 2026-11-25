// IM 模块聚合入口：供 App.vue / login 调用 initIM / destroyIM
import store from '../../store';
import ws from './ws';
import token from './token';
import db from './db';
import conversation from './conversation';
import message from './message';
import friend from './friend';
import group from './group';
import upload from './upload';
import cleanup from './cleanup';

export async function initIM() {
  await store.dispatch('im/initIM');
}

export function destroyIM() {
  // 返回 Promise：destroyIM action 现在是 async（含 SQLite 清理），
  // 登出/账号切换时若需等待清理完成可 await（logout mutation 不 await 也可，
  // 因 state 清空是同步的、立即生效；SQLite 清理异步但 B 账号数据会 upsert 覆盖 A 残留）。
  return store.dispatch('im/destroyIM');
}

export {
  ws, token, db, conversation, message, friend, group, upload, cleanup, store,
};
