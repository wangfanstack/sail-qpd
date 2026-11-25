请将本地 Android Studio 编译出的 aar 放到此目录，并命名为：

    keep-alive.aar

编译步骤见：android/KeepAlivePlugin/README.md

（云打包时，HBuilderX 会自动读取本目录下的 keep-alive.aar 并合并进 APK。
 缺失该文件会导致云打包失败或插件不生效。）
