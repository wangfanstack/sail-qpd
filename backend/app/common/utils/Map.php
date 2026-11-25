<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/8/15
 * Time: 16:27
 */

namespace app\common\utils;

class Map
{
    private string $host = 'https://apis.map.qq.com';
    private string $key;

    public function __construct()
    {
        $this->key = sysConfig('map', 'qmap_key');
    }

    public function request(string $uri, array $data)
    {
        $url = $this->host . $uri;
        if (!isset($data['key'])) {
            $data['key'] = $this->key;
        }
        $params = http_build_query($data);
        $http = new \GuzzleHttp\Client();
        $response = $http->get($url . '?' . $params);
        if ($response->getStatusCode() != 200) {
            throw new \RuntimeException('response status code: ' . $response->getStatusCode());
        }
        $data = json_decode($response->getBody()->getContents(), true);
        if ($data['status'] != 0) {
            throw new \RuntimeException('verify request response status code: ' . $data['status']);
        }
        return $data;
    }

    /**
     * 逆地址解析
     * @param string $location 经纬度（GCJ02坐标系） 39.984154,116.307490
     * @param bool $getPoi 是否返回周边地点（POI）列表
     * @param array $poiOptions 周边POI（AOI）列表控制参数 https://lbs.qq.com/service/webService/webServiceGuide/address/Gcoder
     * @return array|string
     */
    public function geoToName(string $location, bool $getPoi = false, array $poiOptions = [])
    {
        $data = [
            'location' => $location,
            'get_poi' => intval($getPoi)
        ];
        if ($poiOptions) {
            $flattenedString = implode(';', array_map(function ($value, $key) {
                return $key . '=' . $value;
            }, $poiOptions, array_keys($poiOptions)));
            $data['poi_options'] = $flattenedString;
        }
        return $this->request('/ws/geocoder/v1/', $data);
    }

    /**
     * 逆地址解析
     * @param string $address 详细地址
     * @return array|string
     */
    public function geoLocation(string $address)
    {
        $data = [
            'address' => $address
        ];
        return $this->request('/ws/geocoder/v1/', $data);
    }
}