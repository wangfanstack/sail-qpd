<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2023/12/15
 * Time: 11:52
 */

namespace app\common\service\pay;

use think\helper\Str;

class PayUtils
{
    private $xml;

    /**
     * 获取公钥
     * @param $key
     * @param bool $retStr
     * @return false|resource
     */
    public function getPublicKey($key, $retStr = false)
    {
        if (is_file($key)) {
            $pem = file_get_contents($key);
        } else {
            $key = strtr($key, ["\r\n" => '', "\n" => '']);
            $public_key = chunk_split($key, 64, "\n");
            $pem = "-----BEGIN PUBLIC KEY-----\n$public_key-----END PUBLIC KEY-----\n";
        }
        return $retStr ? $pem : openssl_pkey_get_public($pem);
    }

    /**
     * 获取私钥
     * @param $key
     * @param bool $retStr
     * @return false|resource
     */
    public function getPrivateKey($key, $retStr = false)
    {
        if (is_file($key)) {
            $pem = file_get_contents($key);
        } else {
            $key = strtr($key, ["\r\n" => '', "\n" => '']);
            $privateKey = chunk_split($key, 64, "\n");
            $pem = "-----BEGIN RSA PRIVATE KEY-----\n" . wordwrap($privateKey) . "-----END RSA PRIVATE KEY-----";
        }
        return $retStr ? $pem : openssl_pkey_get_private($pem);
    }

    /**
     * 补全路径
     * @param $path
     * @return string
     */
    public function completionPath($path)
    {
        if (Str::contains($path, '/')) {
            $path = strtr($path, ['/' => DIRECTORY_SEPARATOR]);
        }
        if (Str::startsWith($path, DIRECTORY_SEPARATOR)) {
            $path = Str::substr($path, 1, Str::length($path));
        }
        return root_path() . $path;
    }

    /**
     * 数组转xml
     * @param array $data
     * @param $eIsArray
     * @return string|void
     */
    public function arrayToXml(array $data, $eIsArray = FALSE)
    {
        $this->xml = new \XmlWriter();
        if (!$eIsArray) {
            $this->xml->openMemory();
        }
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $this->xml->startElement($key);
                $this->arrayToXml($value, TRUE);
                $this->xml->endElement();
                continue;
            }
            $this->xml->writeElement($key, $value);
        }
        if (!$eIsArray) {
            $this->xml->endElement();
            return $this->xml->outputMemory(true);
        }
    }

    /**
     * xml转数组
     * @param string $data
     * @return mixed
     */
    public function xmlToArray(string $data)
    {
        $xml = simplexml_load_string($data);
        return json_decode(json_encode($xml), true);
    }
}