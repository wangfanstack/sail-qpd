<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2023/10/30
 * Time: 12:17
 */

namespace app\common\service;

use AlibabaCloud\SDK\Sts\V20150401\Models\AssumeRoleRequest;
use AlibabaCloud\SDK\Sts\V20150401\Sts;
use AlibabaCloud\Tea\Exception\TeaError;
use AlibabaCloud\Tea\Utils\Utils\RuntimeOptions;
use Darabonba\OpenApi\Models\Config;
use support\exception\BusinessException;
use support\Log;
use support\Redis;
use think\helper\Str;

class AliyunStsService
{
    /**
     * @var array
     */
    private array $config;
    /**
     * 角色会话名称
     * @var string
     */
    protected string $roleSessionName = '';
    /**
     * 缓存前缀
     * @var string
     */
    protected string $CACHE_PREFIX = 'aliyun_sts';

    protected string $defaultEndpoint = 'sts.cn-hangzhou.aliyuncs.com';

    /**
     * @param string|null $roleSessionName 角色会话名称
     * @throws BusinessException
     */
    public function __construct(string $roleSessionName = '')
    {
        $oss = sysConfig('oss');
        $this->config = [
            'aliyun_bucket' => $oss['aliyun_bucket'], // OSS Bucket
            'aliyun_bucket_host' => $oss['aliyun_bucket_host'], // OSS Bucket
            'aliyun_accessKeyId' => $oss['aliyun_accessKeyId'], // RAM 角色 AccessKey
            'aliyun_accessKeySecret' => $oss['aliyun_accessKeySecret'], // RAM 角色 AccessKeySecret
            'aliyun_roleArn' => $oss['aliyun_roleArn'], // RAM 角色 ARN
            'aliyun_endpoint' => null, // Endpoint 请参考 https://api.aliyun.com/product/Sts
            'aliyun_seconds' => null,
            'aliyun_oss_region' => $oss['aliyun_oss_region'],
            'aliyun_bucket_path' => $oss['aliyun_bucket_path'] ?: '',
        ];

        if (
            empty($this->config['aliyun_bucket'])
            || empty($this->config['aliyun_oss_region'])
            || empty($this->config['aliyun_accessKeyId'])
            || empty($this->config['aliyun_accessKeySecret'])
            || empty($this->config['aliyun_roleArn'])
        ) {
            throw new  BusinessException('aliyun sts config not found');
        }

        $this->config['aliyun_seconds'] = $this->config['aliyun_seconds'] ?: 3600;
        $this->config['aliyun_endpoint'] = $this->config['aliyun_endpoint'] ?: $this->defaultEndpoint;
        $this->roleSessionName = $roleSessionName;
    }

    /**
     * @param $area /模块("hd": "头像", "adv": "广告资讯", "cts": "凭证", "gds": "商品","shop": "商家")
     * @param string $type /文件类型
     * @return CHttpResponse|array|mixed
     * @throws BusinessException
     */
    public function sts($area, $type = '')
    {
        $bucketArea = arrConfig()->getParam('file_area');
        //判断模块是否合法
        if (!isset($bucketArea[$area])) {
            return res()->fail('选择的模块不合法');
        }
        if (Redis::exists($this->CACHE_PREFIX)) {
            $res = Redis::get($this->CACHE_PREFIX);
            $result = unserialize($res);
        } else {
            $bucket = $this->config['aliyun_bucket'];
            $bucketHost = $this->config['aliyun_bucket_host'];
            $bucketPath = $this->config['aliyun_bucket_path'];
            $endpoint = $this->config['aliyun_endpoint'];
            $seconds = $this->config['aliyun_seconds'];
            $region = $this->config['aliyun_oss_region'];
            if (!Str::startsWith($region, 'oss-')) {
                $region = 'oss-' . $region;
            }
            if (empty($bucketHost)) {
                $bucketHost = '//' . $bucket . '.oss-' . $region . '.' . 'aliyuncs.com';
            }
            $credentials = $this->makeStsCredentials();
            if (empty($credentials) || !is_array($credentials)) {
                throw new BusinessException('获取阿里云Sts临时访问凭据失败');
            }
            $result = compact('credentials', 'bucket', 'endpoint', 'region', 'seconds', 'bucketHost', 'bucketPath');
            Redis::set($this->CACHE_PREFIX, serialize($result), 'ex',
                strtotime($credentials['Expiration']) - time() - 5);
        }
        $bucketType = arrConfig()->getParam('file_type');
        if (isset($bucketType[$type])) {
            $area .= '_' . $type;
        } else {
            $area .= '_';
            $result['bucketType'] = $bucketType;
        }
        $result['bucketPath'] = $result['bucketPath'] . '/' . $area;
        // bucketHost 保持 OSS 源站域名不变：上传（STS 直传/PUT）必须直连 OSS，且该结果被 Redis 缓存、语义勿改；
        // 新增 cdnHost：前端构建「上传完成后回填/展示的访问 URL」必须优先使用它，确保返回 CDN 加速域名。
        $result['cdnHost'] = ossCdnHost();
        return res()->success($result);
    }

    /**
     * 生成凭据
     * @return array|null
     */
    public function makeStsCredentials(): ?array
    {
        $config = $this->config;
        $name = $this->CACHE_PREFIX . '_' . md5((string)($this->roleSessionName ?: ($this->config['aliyun_roleArn'] ?? '')));

        $assumeRoleRequest = new AssumeRoleRequest([
            "durationSeconds" => $config['aliyun_seconds'], // Token有效期
            "roleArn" => $this->config['aliyun_roleArn'], // 扮演的RAM角色ARN
            "roleSessionName" => $name, // 角色会话名称 长度为2~64个字符，可包含英文字母、数字和特殊字符.@-_。
        ]);
        $runtime = new RuntimeOptions([]);

        $client = $this->createClient(
            $config['aliyun_accessKeyId'],
            $config['aliyun_accessKeySecret'],
            $config['aliyun_endpoint']
        );

        try {
            $response = $client->assumeRoleWithOptions($assumeRoleRequest, $runtime);
            return $response->body->credentials->toMap();
        } catch (\Exception $error) {
            if (!($error instanceof TeaError)) {
                $error = new TeaError([], $error->getMessage(), $error->getCode(), $error);
            }
            Log::error($error);
            return null;
        }
    }

    /**
     * 使用AK&SK初始化账号Client
     * @param string $accessKeyId
     * @param string $accessKeySecret
     * @param string|null $endpoint
     * @return Sts Client
     */
    public function createClient(string $accessKeyId, string $accessKeySecret, string $endpoint = null): Sts
    {
        $config = new Config([
            'accessKeyId' => $accessKeyId,
            'accessKeySecret' => $accessKeySecret
        ]);
        // Endpoint 请参考 https://api.aliyun.com/product/Sts
        $config->endpoint = $endpoint ?: 'sts.cn-shenzhen.aliyuncs.com';
        return new Sts($config);
    }

    function matchEndpoint($url)
    {
        $pattern = '/^([a-zA-Z0-9]+)\.([a-zA-Z0-9-]+)\.aliyuncs\.com$/';
        if (preg_match($pattern, $url, $matches)) {
            $productCode = $matches[1];
            $regionId = $matches[2];
            return array('product_code' => $productCode, 'region_id' => $regionId);
        } else {
            return null;
        }
    }

}