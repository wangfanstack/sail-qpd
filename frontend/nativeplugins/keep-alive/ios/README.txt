请将 Xcode 编译出的 KeepAlivePlugin.framework 放到此目录（保持目录结构）：

    ios/KeepAlivePlugin.framework/

编译步骤见 /Users/hozik/workspace/android/ios/KeepAlivePlugin/README.md

（云打包时，HBuilderX 会自动读取本目录下的 KeepAlivePlugin.framework 并链接进 IPA。
 缺失该文件会导致云打包失败或 iOS 端插件不生效——表现同此前 NJS 方案：
 "文件选择组件不可用" 报错。）
