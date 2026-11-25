<?php


namespace app\common\service\user;

use app\common\model\Stores;
use app\common\model\user\UserSignQualification;
use app\common\model\user\UserSignRecords;
use app\common\model\Users;
use support\Redis;
use think\facade\Db;
use Webman\Config;

class SignQualificationService
{
    /**
     * 添加用户签到资格记录
     * @param $uid
     * @param $order_id
     * @param $store_id
     * @return bool
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\DbException
     * @throws \think\db\exception\ModelNotFoundException
     */
    public function addNew($uid, $order_id, $store_id)
    {
        $sys = sysConfig('signs');
        $sign_days = $sys['sign_days'];
        $sign_reward = $sys['sign_reward'];
        $sInfo = (new Stores())->where('id', $store_id)->find();
        if(empty($sInfo)){
            setErrLog('用户='.$uid.',订单id='.$order_id.'门店信息不存在'.$store_id);
            return false;
        }
        //判断是否还有签到额度
        $sModel = new UserSignQualification();
        $hCount = $sModel->getStoreSignNum($store_id);
        if($hCount >= $sInfo['sign_quota']){
            setErrLog('用户='.$uid.',订单id='.$order_id.'门店签到会员名额已用完'.$store_id.'='.$hCount);
            return false;
        }
        $has = $sModel->where('uid', '=', $uid)->where('status','=', 1)->count();
        if($has){
            setErrLog('用户='.$uid.',订单id='.$order_id.'签到资格还在有效期内');
            return false;
        }
        $data['uid'] = $uid;
        $data['order_id'] = $order_id;
        $data['store_id'] = $store_id;
        $data['start_date'] = date('Y-m-d'); //当天开始
        $sign_days--;
        $data['end_date'] = date('Y-m-d', strtotime('+'.$sign_days.' day')); //签到有效期截止
        $data['sign_last_date'] = date('Y-m-d', strtotime('-1 day'));
        $data['status'] = 1; //进行中
        $data['reward'] = $sign_reward;
        $res = $sModel->insertAuto($data);
        return $res > 0;
    }

    /**
     * 生成签到二维码内容
     * @param int $uid 用户ID
     * @return array
     */
    public function generateSignQrcode(int $uid): array
    {
        try {
            // 1. 验证用户是否有有效签到资格
            $qArr = $this->checkUserQualification($uid);
            if (empty($qArr)) {
                throw new \Exception('用户无有效签到资格');
            }

            // 2. 验证今日是否已签到
            if ($qArr['sign_last_date'] == date('Y-m-d')) {
                throw new \Exception('今日已签到，请勿重复操作');
            }

            // 3. 生成令牌数据
            $tokenData = $this->generateToken($uid);

            // 4. 生成二维码内容
            $qrcodeContent = $this->buildQrcodeContent($tokenData);

            // 5. 生成二维码图片
            //$qrcodeImage = $this->generateQrcodeImage($qrcodeContent);

            // 6. 缓存令牌数据（用于验证）
            $this->cacheToken($tokenData['token'], $uid);

            return [
                'success' => true,
                'qrcode' => $qrcodeContent,
                'expire_time' => $tokenData['expire_time'],
                'message' => '二维码生成成功'
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * 解析并验证签到二维码
     * @param string $qrcodeContent 二维码内容
     * @param int $storeId 门店ID
     * @return array
     */
    public function verifySignQrcode(string $qrcodeContent, int $storeId): array
    {
        try {
            // 1. 解析二维码内容
            $tokenData = $this->parseQrcodeContent($qrcodeContent);
            if (!$tokenData) {
                throw new \Exception('二维码格式错误');
            }

            $token = $tokenData['token'];
            $timestamp = $tokenData['timestamp'];

            // 2. 验证时效性（8秒有效期）
            $currentTime = time();
            $expireTime = Config::get('sign.qrcode_expire', 8);

            if ($currentTime - $timestamp > $expireTime) {
                throw new \Exception('二维码已过期，请刷新');
            }

            // 3. 从缓存获取用户ID
            $uid = $this->getUserIdByToken($token);
            if (!$uid) {
                throw new \Exception('二维码无效或已使用，签到失败');
            }
            // 4、验证用户
            $uArr = (new Users())->where('id', $uid)->field('id,store_id')->find()->toArray();
            if(empty($uArr)){
                throw new \Exception('用户不存在，签到失败');
            }
            if($uArr['store_id'] != $storeId){
                throw new \Exception('非本门店用户，签到失败');
            }
            // 4. 验证用户资格
            $qArr = $this->checkUserQualification($uid);
            if (empty($qArr)) {
                throw new \Exception('用户无有效签到资格');
            }

            // 5. 验证今日是否已签到
            if ($qArr['sign_last_date'] == date('Y-m-d')) {
                throw new \Exception('今日已签到，请勿重复操作');
            }
            $reward = $qArr['reward'];

            // 6. 执行签到逻辑
            $this->processSign($uid, $qArr['id'], $storeId, $reward, $token);

            // 7. 清除已使用的令牌
            $this->clearToken($token);

            return [
                'success' => true,
                'user_id' => $uid,
                'amount' => $reward,
                'message' => '签到成功！'
            ];

        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * 生成令牌
     * @param int $uid
     * @return array
     */
    private function generateToken(int $uid): array
    {
        $timestamp = time();
        $randomStr = bin2hex(random_bytes(8)); // 16位随机字符串
        $token = md5($uid . $timestamp . $randomStr . Config::get('sign.encrypt_key'));

        return [
            'token' => $token,
            'timestamp' => $timestamp,
            'expire_time' => $timestamp + Config::get('sign.qrcode_expire', 8)
        ];
    }

    /**
     * 构建二维码内容
     * @param array $tokenData
     * @return string
     */
    private function buildQrcodeContent(array $tokenData): string
    {
        $data = [
            'token' => $tokenData['token'],
            'timestamp' => $tokenData['timestamp']
        ];

        $jsonData = json_encode($data);
        // 可选：对数据进行加密
        return base64_encode($jsonData);
    }

    /**
     * 解析二维码内容
     * @param string $content
     * @return array|null
     */
    private function parseQrcodeContent(string $content): ?array
    {
        try {
            $decoded = base64_decode($content);
            $data = json_decode($decoded, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                return null;
            }

            if (!isset($data['token']) || !isset($data['timestamp'])) {
                return null;
            }

            return [
                'token' => $data['token'],
                'timestamp' => (int)$data['timestamp']
            ];

        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * 缓存令牌
     * @param string $token
     * @param int $userId
     * @return bool
     */
    private function cacheToken(string $token, int $userId): bool
    {
        $expireTime = Config::get('sign.qrcode_expire', 8) + 10; // 比二维码有效期稍长
        return Redis::setEx('sign_token:'.$token, $expireTime, $userId);
    }

    /**
     * 根据令牌获取用户ID
     * @param string $token
     * @return int|null
     */
    private function getUserIdByToken(string $token): ?int
    {
        $userId = Redis::get('sign_token:' . $token);
        return $userId ? (int)$userId : null;
    }

    /**
     * 清除令牌
     * @param string $token
     * @return bool
     */
    private function clearToken(string $token): bool
    {
        return Redis::del('sign_token:' . $token);
        //return Cache::delete('sign_token:' . $token);
    }

    /**
     * 检查获取用户签到资格
     * @param int $uid
     * @return array
     */
    private function checkUserQualification(int $uid): array
    {
        // 这里实现检查用户是否有有效签到资格的逻辑
        $sModel = new UserSignQualification();
        $where = [
            ['uid', '=', $uid],
            ['status', '=', 1],
            ['start_date', '<=', date('Y-m-d')],
            ['end_date', '>=', date('Y-m-d')]
        ];
        $info = $sModel->where($where)->find();
        return $info ? $info->toArray() : [];
    }

    /**
     * 检查今日是否已签到(作废)
     * @param int $uid
     * @return bool
     */
    private function checkSignedToday(int $uid): bool
    {
        // 这里实现检查今日是否已签到的逻辑
        $rModel = new UserSignRecords();
        return $rModel->where('uid', $uid)
                ->where('sign_date', date('Y-m-d'))->count() > 0;
    }

    /**
     * 处理签到逻辑
     * @param int $uid
     * @param int $sign_id
     * @param int $storeId
     * @param float $reward
     * @param string $token
     * @return bool
     */
    private function processSign(int $uid, int $sign_id, int $storeId, float $reward, string $token): bool
    {
        // 使用事务确保数据一致性
        return Db::transaction(function () use ($uid, $sign_id, $storeId, $reward, $token) {
            // 1. 创建签到记录
            $rData['sign_id'] = $sign_id;
            $rData['uid'] = $uid;
            $rData['store_id'] = $storeId;
            $rData['amount'] = $reward;
            $rData['sign_date'] = date('Y-m-d');
            $rData['sign_time'] = date('Y-m-d H:i:s');
            $reId = (new UserSignRecords())->insertAuto($rData);
            if (!$reId) {
                throw new \Exception('签到记录创建失败');
            }

            // 2. 更新签到资格
            $sData['sign_last_date'] = date('Y-m-d');
            $sData['sign_times'] = Db::raw('`sign_times`+1');
            $where = [
                ['id', '=', $sign_id],
                ['sign_last_date', '<>', date('Y-m-d')]
            ];
            $res = (new UserSignQualification())->where($where)->save($sData);
            if(!$res){
                setErrLog((new UserSignQualification())->getLastSql());
                throw new \Exception('更新资格签到失败');
            }

            // 3. 更新用户余额
            account($uid)->typeCode('signReward')->coinId(1)->fromId($reId)
                ->about('签到入账')->send($reward);
            return true;
        });
    }
}