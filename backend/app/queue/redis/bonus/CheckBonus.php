<?php


namespace app\queue\redis\bonus;

use app\common\exceptions\AppException;
use app\common\model\finance\FinanceEarnings;
use app\common\model\mall\MallOrder;
use app\common\model\mall\MallOrderGoods;
use app\common\model\user\UserDistributor;
use app\common\model\user\UserRelation;
use app\common\model\user\UserTotal;
use app\common\model\user\UserUpgrade;
use app\common\model\Users;
use app\common\service\BonusService;
use app\common\service\distributor\ZeroDistributorService;
use app\common\service\GiftPackService;
use app\common\service\mall\MallActivityPointService;
use think\facade\Db;

class CheckBonus
{
    // 常量定义（替代魔术数字）
    const COIN_ID_DEFAULT = 1; //币种id
    const ACTIVE_IMMEDIATE = 1; //状态（1立即结算）
    const BONUS_CLASS_DIRECT = 1; // 推广佣金（1/2市场=推广佣金1；3市场=推广佣金2）
    const BONUS_CLASS_POINT = 2;  // 增量佣金（3市场下1/2市场循环=增量佣金）
    const BONUS_CLASS_REGISTER_DIRECT = 8; // 注册会员推荐收益（推广佣金3）

    // 入账锁定（普通商品三类奖金：签收满7天自动入账）
    const LOCK_DAYS = 7; // 锁定天数
    const LOCK_CLASSES = [self::BONUS_CLASS_DIRECT, self::BONUS_CLASS_POINT, self::BONUS_CLASS_REGISTER_DIRECT]; // [1,2,8]

    // 模型实例
    private $bonusService;
    private $usersModel;
    private $userTotalModel;
    private $userRelationModel;

    // 入账锁定上下文（结算普通商品时启用，避免奖金热路径重复查订单）
    private $lockEnabled = false;
    private $lockRecTime = 0;

    public function __construct()
    {
        $this->bonusService = new BonusService();
        $this->usersModel = new Users();
        $this->userTotalModel = new UserTotal();
        $this->userRelationModel = new UserRelation();
    }

    /**
     * 秒结算奖金
     * @param int $fromId 来源订单id
     * @param int $fromUid 来源用户Uid
     * @param int $type 队列类型(1=商品礼包完整奖金, 3=普通商品PV购买)
     * @return bool|string
     */
    public function startBonus(int $fromId, int $fromUid, int $type)
    {
        // 重置入账锁定上下文（每次结算独立，避免实例复用导致状态泄漏）
        $this->lockEnabled = false;
        $this->lockRecTime = 0;

        if ($type == 3) {
            // 普通商品含PV购买：按买家等级分派
            return $this->processPvProductBonus($fromId, $fromUid);
        }
        if ($type != 1) {
            setErrLog("温馨提示：类型未处理_{$fromId}_{$type}");
            return false;
        }

        // type=1: 商品礼包完整奖金流程
        $shippingArea = (new MallOrder())->where('id', $fromId)->value('shipping_area');
        $pvValue = (new MallOrderGoods())->where(['order_id' => $fromId])->sum('pv_value');
        $money = $pvValue ?: 0;

        $userInfo = $this->usersModel->withJoin([
            'relation' => ['referral_id', 'referral_name', 'dai', 're_path', 'mark_area']
        ])->where(['id' => $fromUid])->find();

        $result = $this->grantBonus($userInfo, $fromId, $shippingArea, $money);

        // 商城活动（买商品送积分）发分：结算内独立步骤，异常不影响奖金结算
        $this->grantActivityPoints($fromId, $fromUid);

        return $result;
    }

    /**
     * 商城活动赠送积分（结算内独立步骤，可补偿）
     * 整体隔离，任何异常仅记录日志，绝不中断/回滚本次奖金结算。
     * @param int $fromId 订单ID
     * @param int $fromUid 买家用户ID
     */
    private function grantActivityPoints(int $fromId, int $fromUid): void
    {
        try {
            (new MallActivityPointService())->grantByOrder($fromId, $fromUid);
        } catch (\Throwable $e) {
            setErrLog('商城活动赠送积分异常(不影响奖金结算)', $e);
        }
    }

    /**
     * 处理普通商品PV购买奖金（仅结算注册会员推荐收益）
     * @param int $fromId 订单ID
     * @param int $fromUid 买家用户ID
     * @return bool
     */
    private function processPvProductBonus(int $fromId, int $fromUid): bool
    {
        // 读取订单信息（退款守卫 + 锁定上下文需要）
        $orderInfo = (new MallOrder())->where('id', $fromId)->find();
        if (empty($orderInfo)) {
            setErrLog("紧急错误：订单不存在_fromId:{$fromId}");
            return false;
        }

        // 退款守卫：订单已退款(status_re=2)则跳过奖金生成，杜绝退款后补发(防漏退)
        if ((int)$orderInfo['status_re'] === 2) {
            setErrLog("订单已退款，跳过奖金结算_fromId:{$fromId}");
            return false;
        }

        // 普通商品奖金启用入账锁定（付款早于签收，先生成记录但不入余额）
        $this->lockEnabled = true;
        $this->lockRecTime = (int)($orderInfo['rec_time'] ?? 0);

        // 读取订单PV总值（注册会员推荐收益的计算基数）
        $pvValue = (new MallOrderGoods())->where(['order_id' => $fromId])->sum('pv_value');

        // 读取用户信息（含等级和关系链）
        $userInfo = $this->usersModel->withJoin([
            'relation' => ['referral_id', 'referral_name', 'dai', 're_path', 'mark_area']
        ])->where(['id' => $fromUid])->find();

        if (empty($userInfo)) {
            setErrLog("紧急错误：用户信息不存在_fromId:{$fromId}");
            return false;
        }

        // 普通商品PV购买：仅发放注册会员推荐收益（隔离独立结算），不再按等级走完整奖金流程
        return $this->calculateRegisterDirectBonusOnly($userInfo, $fromId, $pvValue ?: 0);
    }

    /**
     * 注册会员推荐收益（独立隔离，不参与封顶/老板佣金级联/业绩累计）
     * @param $userInfo 买家用户信息
     * @param int $fromId 订单ID
     * @param float $pvValue 订单PV总值
     * @return bool
     */
    private function calculateRegisterDirectBonusOnly($userInfo, int $fromId, float $pvValue): bool
    {
        $referralId = $userInfo['relation']['referral_id'] ?? 0;
        if ($referralId <= 0 || $pvValue <= 0) {
            return false;
        }

        $sysConfig = sysConfig('bonus');
        $registerDirectPer = ($sysConfig['register_direct_per'] ?? 5) / 100;
        $bonusArr = arrConfig()->getParam('bonus_type');

        $referralInfo = $this->usersModel->field('id,username')
            ->where(['id' => $referralId])
            ->find();
        if (empty($referralInfo)) {
            setErrLog("注册推荐收益：推荐人信息不存在_{$referralId}");
            return false;
        }

        $this->sendBonus([
            'uid' => $referralInfo['id'],
            'username' => $referralInfo['username'],
            'class' => self::BONUS_CLASS_REGISTER_DIRECT,
            'money' => $pvValue,
            'per' => $registerDirectPer,
            'about' => $bonusArr[self::BONUS_CLASS_REGISTER_DIRECT] ?? '注册会员推荐收益',
            'from_id' => $fromId,
            'from_uid' => $userInfo['id'],
            'from_name' => $userInfo['username'] ?? '',
            'top_fire' => 0  // 不参与封顶
        ]);

        return true;
    }

    /**
     * 分发奖金（主入口）
     * @param $userInfo /用户信息
     * @param int $fromId 订单ID
     * @param string $shippingArea 订单区域
     * @param float $money 结算金额
     * @return bool
     */
    protected function grantBonus($userInfo, int $fromId, string $shippingArea, float $money, bool $skipFirstConsume = false): bool
    {
        if (empty($userInfo)) {
            setErrLog("紧急错误：用户信息不存在_fromId:{$fromId}");
            return false;
        }

        try {
            $fromUid = $userInfo['id'];
            $fromName = $userInfo['username'];
            $referralId = $userInfo['relation']['referral_id'] ?? 0;
            $re_path = $userInfo['relation']['re_path'] ?? '';
            if($referralId > 0){
                $rePath = trim(str_replace(','.$referralId.',', ',', $re_path), ',');
            }else{
                $rePath = trim($re_path, ',');
            }
            $markArea = $userInfo['relation']['mark_area'] ?? 0;
            $storeId = $userInfo['store_id'] ?? 0;

            // 获取配置
            $bonusArr = arrConfig()->getParam('bonus_type');
            $sysConfig = sysConfig('bonus');
            $limitBei = $sysConfig['limit_bei'] ?? 1;
            $limitMoney = $money * $limitBei;

            // 首次消费处理（分销员/老板购买PV商品时跳过）
            // 市场 4（0 元分销员）购礼包同样视为首次消费：必须放行落位 1/2/3，
            // 否则 0 元升级路径整体失效（方案 R6，最高优先回归项）
            $isFirst = ($markArea == 0 || $markArea == 4);
            $newMarkArea = $markArea;
            if ($isFirst && !$skipFirstConsume) {
                $newMarkArea = $this->handleFirstConsume($fromUid, $fromName, $referralId);
            }

            // 累计业绩（事务内执行）
            if (!$this->accumulatePerformance($userInfo, $rePath, $referralId, $money, $limitMoney, $isFirst, $newMarkArea)) {
                return false;
            }

            // 计算各类奖金
            $this->calculateBonuses([
                'user_info' => $userInfo,
                'from_id' => $fromId,
                'from_uid' => $fromUid,
                'from_name' => $fromName,
                'referral_id' => $referralId,
                're_path' => $rePath,
                'mark_area' => $newMarkArea,
                'money' => $money,
                'is_gift_pack' => $this->isGiftPackOrder($fromId), // 礼包流程启用基数烧伤：唯一来源为订单独立标识 is_gift（历史订单走垫片）
                'bonus_arr' => $bonusArr,
                'sys_config' => $sysConfig
            ]);

            // 老板晋级检查：分销员推荐完成1/2市场自动升老板（level_v=2）
            if ($referralId > 0) {
                $this->checkBossUpgrade($referralId, $fromUid);
            }

            return true;
        } catch (\Exception $e) {
            setErrLog('紧急错误：结算奖金', $e);
            return false;
        }
    }

    /**
     * 判定订单是否为礼包流程（奖金基数烧伤口径）
     *
     * 改造计划 §5.4：is_gift_pack 的注入来源统一为订单独立标识 is_gift，
     * 历史订单（goods_type∈{2,3}）经 GiftOrderHelper 垫片识别，
     * 不再依赖 skipFirstConsume（该参数仅表达"是否跳过首次消费处理"，语义不同）。
     *
     * @param int $orderId 订单ID
     * @return bool
     */
    private function isGiftPackOrder(int $orderId): bool
    {
        if ($orderId <= 0) {
            return false;
        }
        try {
            $order = (new \app\common\model\mall\MallOrder())
                ->where('id', $orderId)
                ->field('id,is_gift,goods_type')
                ->find();
            if (empty($order)) {
                return false;
            }
            return \app\common\service\mall\GiftOrderHelper::isGiftOrder($order->toArray());
        } catch (\Exception $e) {
            setErrLog('判定礼包订单失败_orderId:' . $orderId . ' msg:' . $e->getMessage());
            return false;
        }
    }

    /**
     * 处理首次消费
     * @param int $userId 用户ID
     * @param string $userName 用户名称
     * @param int $referralId 推荐人ID
     * @return int 新的市场区域标识
     */
    private function handleFirstConsume(int $userId, string $userName, int $referralId): int
    {
        // 落位计数排除市场 4：0 元下级不占用推荐人 1/2 市场落位名额（C3 已确认）
        $referralCount = $this->userRelationModel->where(['referral_id' => $referralId])
            ->where('mark_area', '>', 0)
            ->where('mark_area', '<>', 4)
            ->count();
        $newMarkArea = $referralCount == 0 ? 1 : ($referralCount == 1 ? 2 : 3);

        // 用户当前级别与 0 元身份（用于防降级写入与落位后兑现判定）
        $userRow = $this->usersModel->where('id', $userId)
            ->field('level_v,is_zero_distributor')->find();
        $curLevelV = (int)($userRow['level_v'] ?? 0);
        $isZero = (int)($userRow['is_zero_distributor'] ?? 0) === 1;

        // 更新用户级别（防降级：仅当 level_v<1 时写 1；max 保护，方案 R10）
        $data['active'] = 1;
        $data['active_time'] = msectime();
        if ($curLevelV < 1) {
            $data['level_v'] = 1;
        }
        Db::startTrans();
        try {
            $this->usersModel->where('id', $userId)->save($data);
            // 写入晋级记录（用户级别：分销员 level_v 0 -> 1，自动晋级），幂等防重复；仅实际升级时写入
            if ($curLevelV < 1) {
                $existsUpgrade = (new UserUpgrade())
                    ->where('uid', $userId)
                    ->where('type', 1)
                    ->where('level', 0)
                    ->where('hlevel', 1)
                    ->count();
                if (!$existsUpgrade) {
                    (new UserUpgrade())->save([
                        'uid' => $userId,
                        'username' => $userName,
                        'level' => 0,
                        'hlevel' => 1,
                        'type' => 1,
                        'act_uid' => $userId,
                        'act_type' => 0,
                        'create_time' => msectime(),
                        'desc' => '首次消费激活分销员',
                    ]);
                }
            }
            Db::commit();
        } catch (\Exception $e) {
            Db::rollback();
            setErrLog('首次消费晋级写入失败', $e);
        }
        // 更新入网市场区域
        $this->userRelationModel->where('uid', $userId)->save([
            'network_time' => msectime(),
            'mark_area' => $newMarkArea,
            'mark_change_time' => msectime()
        ]);

        // 0 元分销员购礼包落位后：入驻状态联动 + 级别条件兑现（仅 0 元转化，N6-c 已确认）
        if ($isZero) {
            $this->settleZeroDistributorAfterFall($userId, $userName);
        }

        return $newMarkArea;
    }

    /**
     * 0 元分销员购礼包落位后的入驻状态与级别兑现（方案 §3.5/§3.12，N6 已确认）
     *
     * ① 入驻状态：已签署协议（zero_signed=1）者 status:1→2（待培训）；未签者保持 1（先签后训）。
     * ② 级别兑现（仅 0 元转化用户）：按"当时已满足的条件"一次性兑现——
     *    直推下级同时存在市场 1 与市场 2（1/2 布局）→ level_v=2（老板）+ user_upgrade 记录；
     *    否则保持落位基础 level_v=max(现值,1)（N6-d：无正式下级同样给 1）。
     *    口径（N6-a/b）：正式下级 = 直推下级中 mark_area ∈ {1,2,3}（排除市场 4），
     *    不要求下级完成入驻注册；老板条件采用"1/2 市场布局"（与现行制度一致）。
     * 幂等：重复调用不重复推进状态、不重复写晋级记录（level_v 只升不降，max 保护，R10）。
     *
     * @param int $userId
     * @param string $userName
     */
    private function settleZeroDistributorAfterFall(int $userId, string $userName): void
    {
        // 实现已抽取至 ZeroDistributorService::settleAfterFall()，
        // 供「购礼包落位主链路」与「签署链路落位兜底」共用，避免逻辑复制漂移
        // （方案 v3.2 §13.4 约束 4）。
        ZeroDistributorService::settleAfterFall($userId, $userName);
    }

    /**
     * 累计业绩（含事务）
     * @param $userInfo /用户信息
     * @param string $rePath 关系链
     * @param int $referralId 推荐人ID
     * @param float $money 金额
     * @param float $limitMoney 限额金额
     * @param bool $isFirst 是否首次消费
     * @param int $newMarkArea 新市场区域
     * @return bool
     */
    private function accumulatePerformance($userInfo, string $rePath, int $referralId, float $money, float $limitMoney, bool $isFirst, int $newMarkArea): bool
    {
        Db::startTrans();
        try {
            // 累计自身业绩
            $selfResult = $this->userTotalModel->where('uid', $userInfo['id'])->save([
                'self_amount' => Db::raw("self_amount + {$money}"),
                're_team_total' => Db::raw("re_team_total + {$money}"),
                'bonus_limit' => Db::raw("bonus_limit + {$limitMoney}"),
                'total_time' => msectime()
            ]);
            if ($selfResult === false) {
                throw new AppException('累计自身业绩失败');
            }

            if($referralId > 0) {
                // 直推人业绩累计
                $referralResult = $this->userTotalModel->where('uid', $referralId)->save([
                    're_amount' => Db::raw("re_amount + {$money}"),
                    're_team_amount' => Db::raw("re_team_amount + {$money}"),
                    're_team_total' => Db::raw("re_team_total + {$money}"),
                    'total_time' => msectime()
                ]);
                if ($referralResult === false) {
                    throw new AppException('累计直推人业绩失败');
                }
                // 累计团队业绩（如有关系链，排除第一个上级）
                $ruids = $rePath ? explode(',', $rePath) : [];
                if ($ruids) {
                    // 团队累计
                    $teamResult = $this->userTotalModel->where('uid', 'in', $ruids)->save([
                        're_team_amount' => Db::raw("re_team_amount + {$money}"),
                        're_team_total' => Db::raw("re_team_total + {$money}"),
                        'total_time' => msectime()
                    ]);
                    if ($teamResult === false) {
                        throw new AppException('累计团队业绩失败');
                    }
                }
            }

            Db::commit();
            return true;
        } catch (\Exception $e) {
            Db::rollback();
            setErrLog('紧急错误：累计业绩', $e);
            return false;
        }
    }

    /**
     * 计算各类奖金（统一入口）
     * @param array $params 奖金计算参数
     */
    private function calculateBonuses(array $params): void
    {
        $sysConfig = $params['sys_config'];
        $money = $params['money'];
        $markArea = $params['mark_area'];

        // 推广佣金和增量佣金（市场 4 = 0 元分销员买家同样触发：业绩累计 + 上级按推广佣金，C9-B 已确认）
        if (in_array($markArea, [1, 2, 3, 4]) && !empty($params['referral_id'])) {
            $this->calculateDirectAndPointBonus($params, $sysConfig, $money, $markArea);
        }
    }

    /**
     * 计算推广佣金和增量佣金（完整奖金流程）
     * 完整奖金流程定义：
     *  1) 1/2市场推广佣金（推广佣金1，direct_per1）
     *  2) 3市场推广佣金（推广佣金2，direct_per2）
     *  3) 3市场下1/2市场循环增量佣金（增量佣金，point_per）
     * 注：帮扶佣金、老板佣金已改为每日周期结算，见 DayWage.php。
     * @param array $params
     * @param array $sysConfig
     * @param float $money
     * @param int $markArea
     */
    private function calculateDirectAndPointBonus(array $params, array $sysConfig, float $money, int $markArea): void
    {
        // 市场 4（0 元分销员买家）取推广佣金1（对标 1/2 市场推广能力，N2 已确认）
        $directPer = in_array($markArea, [1, 2, 4])
            ? ($sysConfig['direct_per1'] / 100)
            : ($sysConfig['direct_per2'] / 100);
        $pointPer = $sysConfig['point_per'] / 100;

        // 推广佣金（含帮扶佣金触发）
        $this->calculateDirectBonus($params, $money, $directPer);
        if (in_array($markArea, [1, 2])) {
            // 增量佣金（第三及以上市场下的12市场，含帮扶佣金触发）；
            // 市场 4 买家不进入：扫链首轮即命中 0 元截断（C2 已确认）
            $this->calculatePointBonus($params, $money, $pointPer);
        }
    }

    /**
     * 计算推广佣金（发放后触发帮扶佣金）
     * @param array $params
     * @param float $money
     * @param float $directPer
     */
    private function calculateDirectBonus(array $params, float $money, float $directPer): void
    {
        $referralId = $params['referral_id'];
        $referralInfo = $this->usersModel->alias('u')
            ->join(['user_relation' => 'ur'], 'u.id=ur.uid', 'left')
            ->field('u.id,u.username,ur.referral_id')
            ->where(['u.id' => $referralId])
            ->find();

        if (empty($referralInfo)) {
            setErrLog("紧急错误：推荐人信息不存在_{$referralId}");
            return;
        }

        $this->sendBonus([
            'uid' => $referralInfo['id'],
            'username' => $referralInfo['username'],
            'class' => self::BONUS_CLASS_DIRECT,
            'money' => $money,
            'per' => $directPer,
            'about' => $params['bonus_arr'][self::BONUS_CLASS_DIRECT],
            'from_id' => $params['from_id'],
            'from_uid' => $params['from_uid'],
            'from_name' => $params['from_name'],
            'is_gift_pack' => $params['is_gift_pack'] ?? false // 礼包流程启用基数烧伤，普通商品流程保持原逻辑
        ]);
    }

    /**
     * 计算增量佣金（发放后触发帮扶佣金）
     * @param array $params
     * @param float $money
     * @param float $pointPer
     */
    private function calculatePointBonus(array $params, float $money, float $pointPer): void
    {
        $rePath = $params['re_path'] . ',' . $params['referral_id'];
        $ruids = $rePath ? explode(',', $rePath) : [];
        if ($ruids) {
            $list = $this->usersModel->getRePathList($ruids);
            foreach ($list as $item) {
                if ($params['mark_area'] == 3) {
                    // 满足条件：3 市场节点的直接上级（item）获得增量佣金；
                    // 收款方为 0 元分销员（市场 4）时同样发放，金额按烧伤等效口径缩水（C2/§3.8 已确认）
                    $this->sendBonus([
                        'uid' => $item['id'],
                        'username' => $item['username'],
                        'class' => self::BONUS_CLASS_POINT,
                        'money' => $money,
                        'per' => $pointPer,
                        'about' => $params['bonus_arr'][self::BONUS_CLASS_POINT],
                        'from_id' => $params['from_id'],
                        'from_uid' => $params['from_uid'],
                        'from_name' => $params['from_name'],
                        'is_gift_pack' => $params['is_gift_pack'] ?? false // 礼包流程启用基数烧伤，普通商品流程保持原逻辑
                    ]);

                    break;
                }
                // 不满足条件：扫链命中 0 元分销员节点（市场 4）→ 直接截断，不发放、不向上传导
                //（C2 已确认；买家自身为市场 4 时首轮即命中本守卫）
                if ((int)$params['mark_area'] === 4) {
                    break;
                }
                $params['mark_area'] = $item['mark_area'];
            }
        }
    }

    /**
     * 发送奖金（通用方法）
     * @param array $bonusData
     * @return float /返回奖金
     * @throws AppException
     */
    private function sendBonus(array $bonusData): float
    {
        $bonus = mul($bonusData['money'], $bonusData['per'], 2);
        if ($bonus <= 0) {
            setErrLog("温馨提示：用户【{$bonusData['uid']}({$bonusData['from_id']})】获得{$bonusData['about']}金额为0=" . $bonusData['money'] . '×' . $bonusData['per']);
            return 0;
        }

        // 计算封顶烧伤（门店奖可手动指定top_fire）
        $topFire = isset($bonusData['top_fire']) ? $bonusData['top_fire'] : $this->getTopFire($bonusData['uid'], $bonus);
        $other = $bonusData['money'] . '×' . $bonusData['per'] . ($topFire > 0 ? '-' . $topFire : '');

        // 礼包等级烧伤（仅礼包/算力礼包流程的推广佣金、增量佣金触发）：
        // 生成奖金时即按 已购礼包PV/本次订单PV 口径计算烧伤差额写入 enter_fire，
        // 入账时（entryBonus/creditUnlockedBonuses）不再重复烧伤，且 finance_earnings.finish
        // 保存烧伤后金额，DayWage 老板/帮扶佣金基数同步采用烧伤后金额（口径统一）。
        $enterFire = 0;
        if (!empty($bonusData['is_gift_pack'])
            && in_array($bonusData['class'], [self::BONUS_CLASS_DIRECT, self::BONUS_CLASS_POINT], true)) {
            $level = BonusService::getUserEffectiveLevel($bonusData['uid']);
            $creditBonus = (new GiftPackService())->calcCreditAmount(
                $bonusData['uid'], $level, $bonus, (float)$bonusData['money']
            );
            $enterFire = sub($bonus, $creditBonus, 2);
            if ($enterFire < 0) {
                $enterFire = 0;
            }
        }

        $data = [
            'uid' => $bonusData['uid'],
            'username' => $bonusData['username'],
            'class' => $bonusData['class'],
            'bonus' => $bonus,
            'other' => $other,
            'about' => $bonusData['about'],
            'from_id' => $bonusData['from_id'],
            'from_uid' => $bonusData['from_uid'],
            'from_name' => $bonusData['from_name'],
            'top_fire' => $topFire,
            'enter_fire' => $enterFire,
            'coin_id' => self::COIN_ID_DEFAULT,
            'active' => self::ACTIVE_IMMEDIATE
        ];

        // 入账锁定（普通商品三类奖金）：付款时订单尚未签收 → 暂不入余额，等待签收满7天
        if ($this->lockEnabled && in_array($bonusData['class'], self::LOCK_CLASSES, true)) {
            $data['active'] = 0; // 暂不入账
            if ($this->lockRecTime > 0) {
                // 已签收：回填锁定起点与可入账时间
                $data['lock_start'] = $this->lockRecTime;
                $data['unlock_time'] = $this->lockRecTime + self::LOCK_DAYS * 86400 * 1000;
            } else {
                // 未签收：无锁定日期，任何定时任务均不可入账
                $data['lock_start'] = 0;
                $data['unlock_time'] = 0;
            }
        }

        $result = $this->bonusService->entryBonus($data);
        if (!$result) {
            setErrLog("紧急错误：结算{$bonusData['about']}失败【{$bonusData['uid']}({$bonusData['from_id']}):{$other}=>{$bonus}】");
            return 0;
        }
        return $bonus;
    }

    /**
     * 老板晋级检查（分销员推荐完成1/2市场自动升老板）
     * 判定：用户为分销员（is_distributor=1 或 level_v>=1），且其直推下级中
     * mark_area=1 与 mark_area=2 同时存在（即完成1/2市场布局），升级为老板(level_v=2)。
     * 注：分销员身份仍由人工入驻流程（购礼包→签署→培训→考试→注册）设置，本方法仅负责老板晋级。
     * @param int $referralId 直推上级用户ID
     * @param int $fromUid 当前用户ID
     */
    private function checkBossUpgrade(int $referralId, int $fromUid): void
    {
        if ($referralId <= 0) {
            return;
        }
        $referralUser = $this->usersModel->field('id,username,level_v,is_distributor')
            ->where('id', $referralId)
            ->find();
        if (empty($referralUser) || (int)$referralUser['level_v'] >= 2) {
            return; // 不存在或已是老板
        }
        // 仅分销员（已购礼包落位/后台设级）可晋级老板。
        // 0 元分销员未购礼包（level_v=0）在此冻结：即使下级已完成 1/2 布局也不晋级，
        // 待其购礼包落位时由 settleZeroDistributorAfterFall 按当时条件一次性兑现
        //（方案 §3.12/N6，v5.0 更正：0 元不可直接升老板）
        if (empty($referralUser['is_distributor']) && (int)$referralUser['level_v'] < 1) {
            return;
        }
        // 完成1/2市场：直推下级同时存在市场1与市场2
        $hasArea1 = $this->userRelationModel->where(['referral_id' => $referralId, 'mark_area' => 1])->count();
        $hasArea2 = $this->userRelationModel->where(['referral_id' => $referralId, 'mark_area' => 2])->count();
        if ($hasArea1 > 0 && $hasArea2 > 0) {
            Db::startTrans();
            try {
                $this->usersModel->where('id', $referralId)->save(['level_v' => 2]);
                // 写入晋级记录（用户级别：老板 level_v 1 -> 2，自动晋级），幂等防重复
                $existsUpgrade = (new UserUpgrade())
                    ->where('uid', $referralId)
                    ->where('type', 1)
                    ->where('level', 1)
                    ->where('hlevel', 2)
                    ->count();
                if (!$existsUpgrade) {
                    (new UserUpgrade())->save([
                        'uid' => $referralId,
                        'username' => $referralUser['username'],
                        'level' => 1,
                        'hlevel' => 2,
                        'type' => 1,
                        'act_uid' => $fromUid,
                        'act_type' => 0,
                        'create_time' => msectime(),
                        'desc' => '完成1/2市场布局晋级老板',
                    ]);
                }
                Db::commit();
            } catch (\Exception $e) {
                Db::rollback();
                setErrLog('老板晋级写入失败', $e);
            }
        }
    }

    /**
     * 计算封顶烧伤数额
     * @param int $uid 用户ID
     * @param float $bonus 奖金金额
     * @return float
     */
    protected function getTopFire(int $uid, float $bonus): float
    {
        // limit_bei=0 时跳过封顶计算
        $sysConfig = sysConfig('bonus');
        $limitBei = $sysConfig['limit_bei'] ?? 1;
        if ($limitBei <= 0) {
            return 0;
        }

        $userTotal = $this->userTotalModel->where('uid', $uid)->find();
        if (empty($userTotal)) {
            setErrLog("紧急错误：封顶数据不存在_{$uid}");
            return 0;
        }

        $allBonus = $bonus + $userTotal['has_bonus_limit'];
        if ($allBonus <= $userTotal['bonus_limit']) {
            return 0;
        }

        return $allBonus - $userTotal['bonus_limit'];
    }

    /**
     * 订单签收触发：回填该订单下所有待入账锁定奖金的锁定日期
     * 幂等：仅更新 lock_start 为 0 或 NULL 的待入账(active=0)记录，重复签收不覆盖已计算的锁定时间。
     * @param int $orderId 订单ID
     * @param int $recTime 签收时间(毫秒)
     */
    public function onOrderSigned(int $orderId, int $recTime): void
    {
        if ($recTime <= 0) {
            return;
        }
        $unlockTime = $recTime + self::LOCK_DAYS * 86400 * 1000;
        (new FinanceEarnings())->where(['from_id' => $orderId])
            ->where('active', '=', 0)
            ->where(function ($query) {
                $query->where('lock_start', 0)->whereOr('lock_start', null);
            })
            ->save([
                'lock_start' => $recTime,
                'unlock_time' => $unlockTime
            ]);
    }

    /**
     * 锁定奖金到期自动入账（每日定时任务调用）
     * 扫描 active=0 且已锁定(lock_start>0) 且到可入账时间(unlock_time<=now) 的记录，逐条入账至用户余额。
     * 事务行锁 + active 状态位保证幂等，多消费者/重复触发不会重复入账；单条失败仅记日志跳过。
     */
    public function creditUnlockedBonuses(?array $repurchaseConfig = null): void
    {
        $now = msectime();
        if ($repurchaseConfig === null) {
            $repurchaseConfig = BonusService::getRepurchaseConfig();
        }
        // PHPDoc 泛型标注：协助 IDE 识别 select() 返回 Collection、遍历元素为 FinanceEarnings 模型
        /** @var \think\Collection<int, FinanceEarnings> $list */
        $list = (new FinanceEarnings())->where('active', '=', 0)
            ->where('lock_start', '>', 0)
            ->where('unlock_time', '<=', $now)
            ->select();
        if ($list->isEmpty()) {
            setErrLog('锁定奖金入账跳过(无可入账记录)');
            return;
        }

        $earningsModel = new FinanceEarnings();
        foreach ($list as $item) {
            Db::startTrans();
            try {
                // 行锁单条，防止并发/重复触发重复入账
                /** @var FinanceEarnings|null $record */
                $record = $earningsModel->where(['id' => $item['id']])
                    ->where('active', '=', 0)
                    ->lock(true)
                    ->find();
                if (empty($record)) {
                    Db::commit();
                    continue;
                }
                $record = $record->toArray();
                $finish = (float)$record['finish'];

                $ex = !empty($record['ex_type']) ? '_' . $record['ex_type'] : '';
                $typeArr = arrConfig()->getParam('bonus_flow_id' . $ex);
                $typeCode = $typeArr[$record['class']] ?? 0;

                // 礼包等级烧伤已在奖金生成时（CheckBonus::sendBonus）按 已购礼包PV/本次订单PV 口径
                // 计算并写入 enter_fire，finance_earnings.finish 即烧伤后金额；此处直接按 finish 入账，
                // 不再重复烧伤。存量锁定记录（旧口径生成）按 finish（未烧伤原始金额）全额入账（口径切换接受历史差异）。
                $creditBonus = $finish;

                // 阶梯式复销扣除（入账前基于已入账收益判断）
                // 已入账收益 = income - wait_income（wait_income 为尚未入账的锁定奖金），
                // 避免未入账锁定奖金提前触发扣复销
                $utRow = $this->userTotalModel->where('uid', $record['uid'])->field('income, wait_income')->find();
                $creditedBefore = $utRow ? ((float)$utRow['income'] - (float)$utRow['wait_income']) : 0.0;
                // 可入账金额为 0（烧伤归零或复销扣完）：
                // 跳过余额写入与 wait_income 扣减，保持 active=0 留待后续处理，避免
                // send(0) 产生脏流水、账户缺失时抛"更新余额失败"，以及 wait_income 被误扣导致奖金账不平。
                if ($creditBonus <= 0) {
                    setErrLog('锁定奖金入账跳过(可入账金额为0) id=' . ($record['id'] ?? 0)
                        . ' uid=' . ($record['uid'] ?? 0) . ' finish=' . $finish);
                    Db::commit();
                    continue;
                }

                $repurchase = BonusService::calcRepurchase($creditedBefore, $creditBonus, $repurchaseConfig);
                $mainAmount = sub($creditBonus, $repurchase, 2);

                // 主入账金额因复销扣除后可能为 0，仍跳过 send 避免脏流水
                if ($mainAmount > 0) {
                    account($record['uid'])
                        ->typeCode($typeCode)
                        ->coinId($record['coin_id'])
                        ->fromId($record['id'])
                        ->fromUid($record['from_uid'])
                        ->about($record['about'])
                        ->send($mainAmount);
                }

                // 复销部分入账至复销账户（动态 coin_id）
                if ($repurchase > 0) {
                    account($record['uid'])
                        ->typeCode($typeCode)
                        ->coinId($repurchaseConfig['coin_id'])
                        ->fromId($record['id'])
                        ->fromUid($record['from_uid'])
                        ->about($record['about'] . '-复销')
                        ->send($repurchase);
                }

                // 资金已实际入账，扣减对应的 wait_income（与记录时计入的金额一致）
                $this->userTotalModel->where('uid', $record['uid'])
                    ->save(['wait_income' => Db::raw("wait_income - {$finish}")]);

                $earningsModel->where(['id' => $record['id']])->save([
                    'active' => 1,
                    'pass_time' => msectime()
                ]);

                Db::commit();

                // 佣金入账成功后同步扣减积分（旁路，异常不影响入账结果）
                if ($mainAmount > 0) {
                    (new \app\common\service\PointDeductService())->deductOnBonusCredit($record['uid'], $mainAmount);
                }
            } catch (\Exception $e) {
                Db::rollback();
                setErrLog('锁定奖金入账失败 id=' . ($item['id'] ?? 0) . ': ' . $e->getMessage());
            }
        }
    }
}