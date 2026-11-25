<?php

namespace app\common\service;


class KdniaoService
{
    public function __construct()
    {

    }

    /**
     * Notes:查询订单物流轨迹
     * @param $data
     * @return mixed
     */
    public function getTracesInfo($data){

        $appKey = $data['appKey'] ?? '';
        $EBusinessID = $data['EBusinessID'] ?? '';
        $reqURL = $data['logistic_url'] ?? '';
        $logisticType = $data['orderCode'] ?? '';
        $orderCode = $data['orderCode'] ?? '';
        $shipperCode = $data['shipperCode'] ?? '';
        $logisticCode = $data['logisticCode'] ?? '';
        $customerName = $data['customerName'] ?? '';
        $requestData = "{'OrderCode':'$orderCode','ShipperCode':'$shipperCode','LogisticCode':'$logisticCode','CustomerName':'$customerName'}";
        $data = [
            'EBusinessID' => $EBusinessID, // 商户id
            'RequestType' => $logisticType == 1 ? '8001' : '1002', // 免费账号 1002 付费8001
            'RequestData' => urlencode($requestData),
            'DataType'    => '2',
        ];
        // 获取签名
        $data['DataSign'] = self::encrypt($requestData, $appKey);
        $result           = self::sendPost($reqURL, $data);

        return json_decode($result, true);
    }
    /**
     * Notes:发送请求
     * @param $url  [请求Url]
     * @param $data [提交的数据]
     * @return false|string [url响应返回的html]
     */
    private static function sendPost(string $url, $data){
        $post_data = http_build_query($data);
        $options   = [
            'http' => [
                'method'  => 'POST',
                'header'  => 'Content-type:application/x-www-form-urlencoded',
                'content' => $post_data,
                'timeout' => 15 * 60 // 超时时间（单位:s）
            ]
        ];
        $context   = stream_context_create($options);
        return file_get_contents($url, false, $context);
    }


    /**
     * Notes:数据内容签名
     * @param $data   [内容]
     * @param $appkey [Appkey]
     * @return string [DataSign签名]
     */
    private static function encrypt($data, $appkey): string{
        return urlencode(base64_encode(md5($data.$appkey)));
    }
}