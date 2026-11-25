// App 端系统文件选择（相机/相册之外的任意文件：文档、压缩包等）
// H5 / 小程序走 uni.chooseFile，App 走原生文件选择器，并把选中的文件
// 复制到应用私有目录 _doc/im_upload/，返回 { path, name, size } 供上传使用。
//
// 说明：uni.chooseFile 在 App 端未实现（调用无反应），因此必须走原生 Intent / DocumentPicker。

// done(f, errMsg)：f 为 {path,name,size}，失败/取消时无 f（errMsg 仅失败时非空）。
// onProgress({pct,done,total})：复制进度，交给上层回填气泡，不再使用全局 loading（避免遮挡）。
//
// 双端统一走原生插件 KeepAlivePlugin.pickAndCopyFile（Android: com.ykmall.keepalive；
// iOS: nativeplugins/keep-alive/ios/KeepAlivePlugin.framework，源码工程
// /Users/hozik/workspace/android/ios/KeepAlivePlugin）。协议完全一致：
//   {type:'progress',done,total} / {type:'success',path,name,size} / {type:'error',message} / {type:'cancel'}
// 历史：iOS 曾用 Native.js（plus.ios 桥接 UIDocumentPickerViewController）实现，在 iOS 26
// 真机上 NJS 运行时兼容问题无法收敛（点语法 alloc 原生崩溃、invoke 类方法返回 null、变参
// NSArray 方法读垃圾栈闪退），uni-app 官方文档亦明确 iOS 端文件选择"需要原生插件"。
// 相关 NJS 实现已整体删除，禁止恢复（红线）。
// IM 媒体管线统一持久化 _doc/... 相对路径（Android 运行时 uni.uploadFile /
// uni.openDocument 均可解析）。但 iOS 上这两个 API 只认 file:// 或 / 开头的
// 绝对路径，_doc/ 相对路径会发不出有效文件 part（OSS 收到缺文件的表单回 400）。
// 故 iOS 调 uni.uploadFile / uni.openDocument 前先转绝对路径；Android 保持
// _doc/（绝对路径在 Android 10+ 分区存储下可能读取失败）。
function docPathToNative(p) {
  if (typeof p !== 'string' || p === '') return p;
  if (p.indexOf('_doc/') !== 0) return p;
  try {
    if (typeof plus !== 'undefined' && plus.io && typeof plus.io.convertLocalFileSystemURL === 'function') {
      var sys = '';
      try { sys = ((typeof uni !== 'undefined' && uni.getSystemInfoSync) ? uni.getSystemInfoSync() : {}).platform || ''; } catch (e) {}
      if (String(sys).toLowerCase() === 'ios') {
        var abs = plus.io.convertLocalFileSystemURL(p);
        if (abs && abs.indexOf('/') === 0) return 'file://' + abs;
        if (abs) return abs;
      }
    }
  } catch (e) {}
  return p;
}

function pickFileApp(done, onProgress) {
  if (typeof plus === 'undefined' || !plus.io) {
    if (done) done(null);
    return;
  }
  pickNative(done, onProgress);
}

// ---------------- Android / iOS 原生插件 ----------------
// 统一走原生插件（KeepAlivePlugin.pickAndCopyFile）：原生后台线程复制，规避 JS 桥
// byte[] 出参不可靠 + 主线程阻塞，且带复制进度。插件不可用时不再回退旧 plus.android
// JS 桥方案（旧方案在部分 ROM/打包后 main.onActivityResult 结果丢失，会“选了却提示
// 未选中文件”），而是明确报错，避免静默复用已知有问题的实现。
// 复制进度统一走 onProgress 回调（由聊天页回填到“发送中”气泡），不使用全局 loading。

// 把原生回传结果规整为可直接判断的对象，兼容多种桥接形态，避免“选了却提示未选中文件”：
//  - 标准 Uni 插件：invokeAndKeepAlive(JSONObject) → JS 收到 {type,...}
//  - 个别 ROM/桥接把 JSONObject 序列化成字符串
//  - 部分框架把数据包在 {data:{...}} / {result:{...}}
// 兜底：path 存在即视为 success（不依赖 type 字段名，防止字段取不到就误判“未选中”）
function normalizePickRes(res) {
  if (res == null) return null;
  var o = res;
  try {
    if (typeof o === 'string') {
      try { o = JSON.parse(o); } catch (e) { return { type: 'error', raw: o }; }
    }
    // 个别框架/桥接把回调包成数组（如 [{type:...}]），取首个元素
    if (Array.isArray(o)) {
      o = o.length > 0 ? o[0] : null;
    }
    if (o && typeof o === 'object') {
      if (o.data && typeof o.data === 'object') o = o.data;
      else if (o.result && typeof o.result === 'object') o = o.result;
      if (!o.type && o.path) o = Object.assign({ type: 'success' }, o);
    }
  } catch (e) { /* 保底返回原始对象，交由上层判断 */ }
  return o;
}

function pickNative(done, onProgress) {
  try {
    if (typeof uni !== 'undefined' && typeof uni.requireNativePlugin === 'function') {
      var plugin = uni.requireNativePlugin('KeepAlivePlugin');
      if (plugin && typeof plugin.pickAndCopyFile === 'function') {
        // iOS 插件：传入 plus _doc 真实根目录，保证复制落点与 _doc/ 相对路径的
        // 映射一致（否则 JS 转换出的绝对路径处无文件 → uni.uploadFile 发空 part
        // → OSS 400 空响应体）。Android 插件无 setDocRoot 方法，守卫跳过。
        try {
          if (typeof plugin.setDocRoot === 'function' &&
              typeof plus !== 'undefined' && plus.io &&
              typeof plus.io.convertLocalFileSystemURL === 'function') {
            var docRoot = plus.io.convertLocalFileSystemURL('_doc');
            if (docRoot) plugin.setDocRoot({ docRoot: docRoot });
          }
        } catch (e) { /* setDocRoot 失败时插件回退沙盒 Documents 根，维持原行为 */ }
        plugin.pickAndCopyFile(function (res) {
          var o = normalizePickRes(res);
          if (!o || !o.type) { if (done) done(null, '未选择文件'); return; }
          if (o.type === 'progress') {
            // 复制进度：转交上层回填气泡（不再弹全局 loading 遮挡聊天）
            try {
              var total = Number(o.total) || 0;
              var doneBytes = Number(o.done) || 0;
              var pct = total > 0 ? Math.min(99, Math.floor((doneBytes / total) * 100)) : 0;
              if (onProgress) onProgress({ pct: pct, done: doneBytes, total: total });
            } catch (e) {}
            return;
          }
          if (o.type === 'success') {
            if (done) done({ path: o.path, name: o.name, size: o.size || 0 });
          } else if (o.type === 'error') {
            if (done) done(null, o.message || '所选文件读取失败，请重试');
          } else {
            if (done) done(null); // cancel → 未选择文件
          }
        });
        return;
      }
    }
  } catch (e) {
    console.error('pickAndCopyFile 插件调用失败', e);
  }
  // 插件不可用：明确报错，绝不静默回退旧 JS 桥方案（旧方案有“选了提示未选中”的已知 bug）
  console.error('[filePicker] KeepAlivePlugin.pickAndCopyFile 不可用，请检查插件是否打包');
  if (done) done(null, '文件选择组件不可用，请重启应用或更新客户端');
}

// 旧 JS 桥实现（已废弃，禁止恢复调用）：在部分 ROM/打包后 main.onActivityResult 结果
// 丢失，会“选了却提示未选中文件”。现统一走 KeepAlivePlugin 原生插件，见 pickAndroid。
function pickAndroidLegacy(callback) {
  try {
    var Intent = plus.android.importClass('android.content.Intent');
    var main = plus.android.runtimeMainActivity();
    var intent = new Intent(Intent.ACTION_GET_CONTENT);
    intent.setType('*/*');
    intent.addCategory(Intent.CATEGORY_OPENABLE);
    var REQ = 22011;
    var prev = main.onActivityResult;
    main.onActivityResult = function (requestCode, resultCode, data) {
      if (requestCode === REQ) {
        // 还原，避免重复包装
        main.onActivityResult = prev;
        if (resultCode === -1 && data) {
          var uri = data.getData();
          if (uri) {
            resolveAndroid(uri, main, callback);
            return;
          }
        }
        callback(null);
        return;
      }
      if (typeof prev === 'function') {
        try {
          prev.call(main, requestCode, resultCode, data);
        } catch (e) {}
      }
    };
    main.startActivityForResult(intent, REQ);
  } catch (e) {
    console.error('pickAndroid', e);
    callback(null);
  }
}

// 让出主线程一帧（UI 刷新 / loading 动画转起来，避免"像卡死"）
function yieldMain() {
  return new Promise(function (r) { setTimeout(r, 0); });
}

// 把输入流读取到 fos，返回实际写入字节数；-1 表示流操作彻底失败（异步，可让出主线程）。
// opts.forceByte = true 时强制走逐字节通道（read()/write(int) 全为值传递，绝对可靠），
// 用于"分块 out-param 假成功"（read(byte[]) 返回 len 但 buffer 实为空）后的重试。
// 已知坑：plus.android.invoke 对"未导入类"的实例（尤其抽象类/接口代理对象，
// 如 ContentResolver.openInputStream 返回的 InputStream）调用方法时会静默失败，
// 不抛异常，导致 read 返回 undefined/NaN。因此本函数兼容两种调用方式：
//   1) 对象已 importClass → 直接 obj.read(...)（具体类 FileInputStream 最可靠）
//   2) 未导入 → plus.android.invoke(obj, 'read', ...)（零散调用）
// 性能红线：所有 plus.android Java 调用都是同步的、跑在主线程。逐字节 read() 是灾难
// （每次跨 JNI 一次调用），且 JS 单线程无法真正后台执行。
// 因此采用"分块 + 分片调度"：分块 read(byte[]) 为主（64KB 块，调用次数少），
// 每复制 128KB 就 await yieldMain() 让出主线程 → 大文件也全程 UI 可响应、不卡死。
// byte[] 不可靠时依次降级：一次性复制（transferTo/FileUtils.copy，一次 Java 调用）
// → 逐字节分片（每 512 字节让出一次，上限 2MB：慢但绝不错报，至少能发出去）。
async function drainStream(input, fos, size, onProgress, opts) {
  opts = opts || {};
  var written = 0;
  var lastYield = 0;
  var buffer = null;
  if (!opts.forceByte) {
    try { buffer = plus.android.newObject('byte[]', 65536); } catch (e) {} // 64KB 块
  }

  // ---- 通道1：分块 read(byte[]) + 分片让出 ----
  if (buffer) {
    try {
      var zeroCount = 0;
      while (true) {
        var len;
        try { len = Number(input.read(buffer)); } catch (e) {
          try { len = Number(plus.android.invoke(input, 'read', buffer)); } catch (e2) { len = NaN; }
        }
        if (len > 0) {
          try { fos.write(buffer, 0, len); } catch (e) {
            try { plus.android.invoke(fos, 'write', buffer, 0, len); } catch (e2) {}
          }
          written += len;
          zeroCount = 0;
          // 分片让出：每复制 128KB 交还主线程一次，保证 UI 可响应、loading 正常转动
          if (written - lastYield >= 131072) {
            lastYield = written;
            if (onProgress) onProgress(written);
            await yieldMain();
          }
        } else if (len === -1) {
          return written; // EOF，正常结束
        } else if (len === 0) {
          // 非阻塞流（云盘/网络 provider）可能暂时无数据，多轮重试
          zeroCount += 1;
          if (zeroCount >= 200) {
            if (written > 0) return written;
            break; // 始终无数据：尝试一次性复制通道
          }
        } else {
          break; // NaN/undefined：byte[] 调用不可靠，尝试一次性复制通道
        }
      }
    } catch (e) {}
  }

  // ---- 通道2：一次性复制（一次 Java 调用完成整流，极快）----
  if (!opts.forceByte) {
    // InputStream.transferTo(OutputStream)：Android 13+ / API 33+，default 方法
    try {
      var n = Number(input.transferTo(fos));
      if (isFinite(n) && n >= 0) return written + n;
    } catch (e) {}
    try {
      var n2 = Number(plus.android.invoke(input, 'transferTo', fos));
      if (isFinite(n2) && n2 >= 0) return written + n2;
    } catch (e) {}
    // android.os.FileUtils.copy(InputStream, OutputStream)：Android 11+ / API 30+，静态方法
    try {
      var FileUtils = plus.android.importClass('android.os.FileUtils');
      var n3 = Number(FileUtils.copy(input, fos));
      if (isFinite(n3) && n3 >= 0) return written + n3;
    } catch (e) {}
    try {
      var n4 = Number(plus.android.invoke(plus.android.importClass('android.os.FileUtils'), 'copy', input, fos));
      if (isFinite(n4) && n4 >= 0) return written + n4;
    } catch (e) {}
  }

  // ---- 通道3：逐字节分片兜底（值传递绝对可靠；上限 2MB，慢但绝不错报）----
  var sizeLimit = 2 * 1024 * 1024; // 2MB
  var expect = Number(size) || 0;
  if (expect > sizeLimit) {
    console.error('drainStream chunk/transfer failed and file too large(' + expect + 'B), skip byte-by-byte');
    return -1;
  }
  var perTick = 512; // 每片读 512 字节后让出主线程
  var tick = 0;
  try {
    while (true) {
      var b;
      try { b = Number(input.read()); } catch (e) {
        try { b = Number(plus.android.invoke(input, 'read')); } catch (e2) { b = NaN; }
      }
      if (b === -1) return written;
      if (b >= 0 && b <= 255) {
        try { fos.write(b); } catch (e) {
          try { plus.android.invoke(fos, 'write', b); } catch (e2) {}
        }
        written += 1;
        tick += 1;
        if (tick >= perTick) {
          tick = 0;
          if (onProgress) onProgress(written);
          await yieldMain();
        }
      } else {
        return written > 0 ? written : -1;
      }
    }
  } catch (e) {
    return written > 0 ? written : -1;
  }
}

async function resolveAndroid(uri, main, callback) {
  // 复制通过分片调度让出主线程（UI 可响应），先给用户"处理中"反馈并随进度更新
  var finished = false;
  var finish = function (res, errMsg) {
    if (finished) return;
    finished = true;
    try { uni.hideLoading(); } catch (e) {}
    callback(res, errMsg);
  };
  try { uni.showLoading({ title: '处理中...', mask: true }); } catch (e) {}
  // 进度回调：每复制 128KB 更新一次标题百分比
  var onProg = function (done) {
    try {
      if (size > 0) {
        var pct = Math.min(99, Math.floor((done / size) * 100));
        uni.showLoading({ title: '处理中 ' + pct + '%', mask: true });
      }
    } catch (e) {}
  };
  try {
    // 关键：ContentResolver / android.net.Uri / Cursor 都是抽象类或接口，
    // plus.android.invoke 对这类"未导入类的代理实例"调用方法会静默失败（不抛异常）。
    // 正确做法是 plus.android.importClass(实例对象) 导入其实际实现类，
    // 之后直接 对象.方法() 调用（社区大量验证的可靠模式）。
    plus.android.importClass(main.getContentResolver());
    var resolver = main.getContentResolver();
    plus.android.importClass(uri);

    var name = '';
    var size = 0;

    try {
      var cursor = resolver.query(uri, null, null, null, null);
      if (cursor) {
        plus.android.importClass(cursor); // Cursor 是接口，同样必须先导入
        cursor.moveToFirst();
        var nameIdx = cursor.getColumnIndex('_display_name');
        if (nameIdx >= 0) {
          var dn = cursor.getString(nameIdx);
          if (dn) name = dn.toString();
        }
        var sizeIdx = cursor.getColumnIndex('_size');
        if (sizeIdx >= 0) {
          size = Number(cursor.getLong(sizeIdx)) || 0;
        }
        cursor.close();
      }
    } catch (e) {
      console.error('resolveAndroid query', e);
    }

    // 拿不到 _display_name 时，从 URI 最后一段兜底文件名（保留真实扩展名，
    // 否则 OSS 上传会误用 .png，导致打开内容为空/损坏）。
    if (!name) {
      try {
        var seg = uri.getLastPathSegment();
        if (seg) name = String(seg);
      } catch (e) {}
    }
    if (!name) name = 'file_' + Date.now() + '.bin';
    // 清洗非法字符（路径分隔符等），防止 new File(dir, name) 创建子目录或失败
    name = String(name).replace(/[\\/:*?"<>|\u0000-\u001f]/g, '_').trim();
    if (!name) name = 'file_' + Date.now() + '.bin';

    var File = plus.android.importClass('java.io.File');
    var FileOutputStream = plus.android.importClass('java.io.FileOutputStream');

    // convertLocalFileSystemURL 返回 file:// 形式的 URL，需去掉协议头才能作为 java.io.File 路径
    var rootURL = plus.io.convertLocalFileSystemURL('_doc/im_upload');
    var rootPath = rootURL.indexOf('file://') === 0 ? rootURL.slice(7) : rootURL;
    var dir = new File(rootPath);
    if (!dir.exists()) dir.mkdirs();

    var target = new File(dir, name);

    // 通过 ParcelFileDescriptor 复制（FileInputStream 是具体类，最可靠）
    var copyViaPfd = async function (forceByte) {
      var pfd = null;
      try { pfd = resolver.openFileDescriptor(uri, 'r'); } catch (e) { return -1; }
      if (!pfd) return -1;
      var ret = -1;
      try {
        plus.android.importClass(pfd);
        var fd = pfd.getFileDescriptor();
        if (fd) {
          var FileInputStream = plus.android.importClass('java.io.FileInputStream');
          var fis = new FileInputStream(fd);
          var fos = new FileOutputStream(target);
          ret = await drainStream(fis, fos, size, onProg, { forceByte: !!forceByte });
          try { fos.close(); } catch (e) {}
          try { fis.close(); } catch (e) {}
        }
      } catch (e) {}
      try { pfd.close(); } catch (e) {}
      return ret;
    };
    // 通过 openInputStream 复制（备选）
    var copyViaStream = async function (forceByte) {
      var input = null;
      try { input = resolver.openInputStream(uri); } catch (e) { return -1; }
      if (!input) return -1;
      var ret = -1;
      try {
        plus.android.importClass(input);
        var fos = new FileOutputStream(target);
        ret = await drainStream(input, fos, size, onProg, { forceByte: !!forceByte });
        try { fos.close(); } catch (e) {}
        try { input.close(); } catch (e) {}
      } catch (e) {}
      return ret;
    };

    var realLen = await copyViaPfd(false);
    var copyErr = realLen < 0 ? 'pfd失败' : '';
    if (realLen < 0) {
      realLen = await copyViaStream(false);
      if (realLen < 0) copyErr += ' / stream失败';
    }

    var fileLen = 0;
    try { fileLen = Number(target.length()) || 0; } catch (e) {}
    // 假成功检测：written>0 但文件为空 → read(byte[]) 出参未真正写入。
    // 删除空文件，重新打开流，强制逐字节重试（值传递，绝对可靠）。
    if (size > 0 && fileLen <= 0 && realLen > 0) {
      console.error('resolveAndroid chunk fake-success, retry byte-by-byte, expect=' + size + ' actual=' + fileLen);
      try { target.delete(); } catch (e) {}
      realLen = await copyViaPfd(true);
      if (realLen < 0) realLen = await copyViaStream(true);
      fileLen = 0;
      try { fileLen = Number(target.length()) || 0; } catch (e) {}
    }

    // 完整性校验：以实际复制结果为准，不比对 _size 元数据（云盘/文件管理器上
    // _size 可能是逻辑大小或估算值，与实际字节数不一致，等大校验会误报）。
    // 仅拦截：复制流彻底失败（realLen < 0）、源文件非空但复制出 0 字节。
    if (realLen < 0 || (size > 0 && fileLen <= 0)) {
      try { target.delete(); } catch (e) {}
      console.error('resolveAndroid copy failed, expect=' + size + ' actual=' + fileLen + ' stream=' + realLen + ' err=' + copyErr + ' uri=' + uri);
      finish(null, '所选文件读取失败，请重试');
      return;
    }

    // 返回 _doc/... 相对路径（与 iOS 一致）：uni.uploadFile / uni.openDocument
    // 在 App 端对 _doc/ 相对路径支持最稳定；绝对路径在 Android 10+ 分区存储下
    // 可能无法被读取（OSS 会收到空文件 → "有大小但内容为空"）。
    var path = '_doc/im_upload/' + name;
    finish({ path: path, name: name, size: size });
  } catch (e) {
    console.error('resolveAndroid', e);
    finish(null, '无法读取所选文件');
  }
}

export {
  pickFileApp,
  docPathToNative
};

export default {
  pickFileApp,
  docPathToNative
};