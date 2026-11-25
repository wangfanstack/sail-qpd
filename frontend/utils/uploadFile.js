/*
 *上传文件到阿里云oss,客户端获取STS临时访问凭证并生成签名
 *@param - filePath :图片的本地资源路径
 *@param - successc:成功回调
 *@param - failc:失败回调
 */
import {aliyunSts} from "../api/";
import {getRequest} from "./net";


import crypto from 'crypto-js';
import {Base64} from 'js-base64';

// 计算签名。
function computeSignature(accessKeySecret, canonicalString) {
    return crypto.enc.Base64.stringify(crypto.HmacSHA1(canonicalString, accessKeySecret));
}

// 每次上传重新生成 policy，避免模块加载时固定的 expiration 过期（app 运行超 1h 后所有上传都 403）。
function buildPolicy() {
    const date = new Date();
    date.setMinutes(date.getMinutes() + 30); // 有效期 30 分钟，留出足够上传时间
    return {
        expiration: date.toISOString(),
        conditions: [
            ["content-length-range", 0, 1024 * 1024 * 1024],
        ],
    };
}

export const uploadFile = function (filePath, area, type, successc, failc, ext, onProgress) {
    // {'area':'adv','type':0}
    // area: "hd": "头像", "adv": "广告资讯", "cts": "凭证", "gds": "商品"
    // type: "0": "picture", "1": "video", "2": "audio", "3": "other"
    getRequest(aliyunSts, {
        area: area || 'hd',
        type: type || 0,
    }).then(res => {
        if (res.data.code === 0) {
            const credentials = res.data.data.credentials
            const policy = Base64.encode(JSON.stringify(buildPolicy())) // policy必须为base64的string。
            const signature = computeSignature(credentials.AccessKeySecret, policy)
            const formData = {
                OSSAccessKeyId: credentials.AccessKeyId,
                signature,
                policy,
                SecurityToken: credentials.SecurityToken
            }
            //图片名字 可以自行定义，这里是采用当前的时间戳 + 150内的随机数来给图片命名的
            // ext 由调用方传入（文件类型保留原始后缀）；缺省按图片 .png 处理
            let aliyunFileKey = res.data.data.bucketPath + '/' + new Date().getTime() + Math.floor(Math.random() * 150) + (ext || '.png');

            let host = res.data.data.bucketHost;
            const uploadTask = uni.uploadFile({
                url: host,//开发者服务器 url
                filePath: filePath,//要上传文件资源的路径
                name: 'file',//必须填file
                formData: {
                    'key': aliyunFileKey,
                    'policy': formData.policy,
                    'OSSAccessKeyId': formData.OSSAccessKeyId,
                    'signature': formData.signature,
                    'success_action_status': '200',// 指定成功上传时，服务端返回状态码200，默认返回204。
                    'x-oss-security-token': formData.SecurityToken
                },
                success: function (response) {
                    if (response.statusCode != 200) {
                        uni.showToast({title: '上传错误' + response.statusCode, icon: "none"})
                        return;
                    }
                    let allpath = host + '/' + aliyunFileKey; //全路径
                    let path = '/' + aliyunFileKey;  //后端存储路径
                    successc(allpath, path);
                },
                fail: function (err) {
                    err.wxaddinfo = res.data.data.bucketHost;
                    uni.showToast({title: '上传失败', icon: "none"})
                },
            });
            // 上传进度回调（微信式占位 + 进度条）：uni.uploadFile 返回的 uploadTask 支持 onProgressUpdate
            if (onProgress && typeof uploadTask.onProgressUpdate === 'function') {
                uploadTask.onProgressUpdate(function (e) { onProgress(typeof e.progress === 'number' ? e.progress : 0); });
            }
        } else {
            uni.showToast({
                title: res.data.msg,
                icon: "none"
            });
        }
    });
}
