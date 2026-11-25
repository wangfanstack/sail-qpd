//
//  KeepAlivePlugin.h
//  KeepAlivePlugin
//
//  IM 文件选择插件（iOS 侧），与 Android 端 com.ykmall.keepalive.KeepAlivePlugin 的
//  pickAndCopyFile 协议完全一致。前端统一经 uni.requireNativePlugin('KeepAlivePlugin')
//  调用，双端无需区分。
//

#import <Foundation/Foundation.h>
#import "DCUniModule.h"

@interface KeepAlivePlugin : DCUniModule

@end
