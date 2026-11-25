<?php

namespace app\common\service;

use app\common\model\VirtualUser;
use support\Log;
use think\facade\Db;

/**
 * 虚拟用户生成与时段调度服务
 *
 * 用户名规则："X" + 8 位随机数字（randomString(8,3)），全局唯一
 * 昵称规则：三种形式按权重随机（人名20% / 网络昵称35% / "ykid_"+7位随机字符串45%）
 * 头像：后台默认头像列表随机选取
 */
class VirtualUserService
{
    /** 用户名生成最大重试次数，防止唯一性冲突死循环 */
    const MAX_RETRY = 30;

    /** 昵称生成权重：人名占比（2%） */
    const NICK_WEIGHT_PERSON = 2;
    /** 昵称生成权重：网络昵称占比（5%） */
    const NICK_WEIGHT_INTERNET = 5;

    /**
     * 生成一个虚拟用户并写入缓存
     * @return bool
     */
    public function generateOne(): bool
    {
        $model = new VirtualUser();

        // 生成全局唯一的用户名
        $username = '';
        for ($i = 0; $i <= self::MAX_RETRY; $i++) {
            $candidate = 'X' . randomString(8, 3);
            // 含软删除记录一并校验，防止与已删账号撞唯一键
            if (Db::name('virtual_user')->where('username', $candidate)->count() == 0) {
                $username = $candidate;
                break;
            }
        }
        if ($username === '') {
            Log::warning('虚拟用户生成失败：用户名唯一性冲突过多');
            return false;
        }

        $nickName = $this->generateNickName();

        $cache = new UserCacheService();
        $headImg = $cache->getRandomAvatar();

        $now = msectime();
        $data = [
            'username'    => $username,
            'nick_name'   => $nickName,
            'head_img'    => $headImg,
            'create_time' => $now,
            'update_time' => $now,
        ];

        $id = $model->insertAuto($data);
        if (!$id) {
            Log::warning('虚拟用户写入数据库失败：' . $username);
            return false;
        }

        // 写入注册缓存（与真实用户共用）
        $cache->pushUserToCache($username, $nickName, $headImg);
        return true;
    }

    /**
     * 根据当前小时返回所属时段标识
     * 0-8 / 8-10 / 10-22 / 22-24
     * @param int $hour
     * @return string
     */
    public function getBandKey(int $hour): string
    {
        if ($hour >= 8 && $hour < 10) {
            return '8_10';
        }
        if ($hour >= 10 && $hour < 22) {
            return '10_22';
        }
        if ($hour >= 22) {
            return '22_24';
        }
        return '0_8';
    }

    /**
     * 获取当前时段的注册人数区间 [min, max]
     * @param int $hour
     * @return array [int $min, int $max]
     */
    public function getBandRange(int $hour): array
    {
        $service = new SystemService();
        if ($hour >= 8 && $hour < 10) {
            $min = (int)$service->getConfig('vu_8_10_min');
            $max = (int)$service->getConfig('vu_8_10_max');
        } elseif ($hour >= 10 && $hour < 22) {
            $min = (int)$service->getConfig('vu_10_22_min');
            $max = (int)$service->getConfig('vu_10_22_max');
        } elseif ($hour >= 22) {
            $min = (int)$service->getConfig('vu_22_24_min');
            $max = (int)$service->getConfig('vu_22_24_max');
        } else {
            $min = (int)$service->getConfig('vu_0_8_min');
            $max = (int)$service->getConfig('vu_0_8_max');
        }
        if ($min <= 0) {
            $min = 1;
        }
        if ($max < $min) {
            $max = $min;
        }
        return [$min, $max];
    }

    /**
     * 计算当前时段结束的时间戳
     * @param int $hour
     * @return int
     */
    public function getBandEndTime(int $hour): int
    {
        if ($hour >= 8 && $hour < 10) {
            return mktime(10, 0, 0);
        }
        if ($hour >= 10 && $hour < 22) {
            return mktime(22, 0, 0);
        }
        if ($hour >= 22) {
            return mktime(24, 0, 0);
        }
        return mktime(8, 0, 0);
    }

    /**
     * 按权重随机生成虚拟用户昵称
     * 人名 20% / 网络昵称 35% / 原 ykid_ 格式 45%
     * @return string
     */
    private function generateNickName(): string
    {
        $rand = mt_rand(1, 100);
        if ($rand <= self::NICK_WEIGHT_PERSON) {
            return $this->generatePersonName();
        }
        if ($rand <= self::NICK_WEIGHT_PERSON + self::NICK_WEIGHT_INTERNET) {
            return $this->generateInternetName();
        }
        return 'ykid_' . randomString(7, 2);
    }

    /**
     * 生成中文人名风格昵称（姓氏 + 1~2 字名）
     * @return string
     */
    private function generatePersonName(): string
    {
        $pool = $this->nicknamePool('person');
        $surname = $pool['surnames'][array_rand($pool['surnames'])];
        // 随机取 1~2 个名字用字，避免两字完全相同
        $given = $pool['given'];
        $givenLen = mt_rand(1, 2);
        if ($givenLen === 1) {
            $givenName = $given[array_rand($given)];
        } else {
            $idx1 = array_rand($given);
            $idx2 = array_rand($given);
            $guard = 0;
            while ($idx2 === $idx1 && $guard++ < 10) {
                $idx2 = array_rand($given);
            }
            $givenName = $given[$idx1] . $given[$idx2];
        }
        return $surname . $givenName;
    }

    /**
     * 从网络昵称库随机取一条
     * @return string
     */
    private function generateInternetName(): string
    {
        $pool = $this->nicknamePool('internet');
        return $pool[array_rand($pool)];
    }

    /**
     * 昵称词库统一数据源（集中封装，预留后续迁移至 system_config 配置表的扩展点）
     * 未来改为配置读取时，仅需替换本方法的实现，对调用方透明
     * @param string $type person=人名词库 / internet=网络昵称词库
     * @return array
     */
    private function nicknamePool(string $type): array
    {
        if ($type === 'person') {
            return [
                'surnames' => [
                    '赵', '钱', '孙', '李', '周', '吴', '郑', '王', '冯', '陈',
                    '褚', '卫', '蒋', '沈', '韩', '杨', '朱', '秦', '尤', '许',
                    '何', '吕', '施', '张', '孔', '曹', '严', '华', '金', '魏',
                    '陶', '姜', '戚', '谢', '邹', '喻', '柏', '水', '窦', '章',
                    '云', '苏', '潘', '葛', '奚', '范', '彭', '郎', '鲁', '韦',
                    '昌', '马', '苗', '凤', '花', '方', '俞', '任', '袁', '柳',
                    '唐', '费', '廉', '岑', '薛', '雷', '贺', '倪', '汤', '滕',
                    '罗', '毕', '郝', '邬', '安', '常', '乐', '于', '时', '傅',
                    '康', '伍', '余', '元', '卜', '顾', '孟', '平', '黄', '和',
                    '穆', '萧', '尹', '姚', '邵', '汪', '祁', '毛', '禹', '狄',
                ],
                'given' => [
                    '伟', '芳', '娜', '敏', '静', '磊', '军', '洋', '勇', '艳',
                    '杰', '娟', '涛', '明', '超', '秀', '霞', '平', '刚', '桂',
                    '英', '华', '建', '文', '辉', '力', '志', '兰', '斌', '强',
                    '玲', '燕', '红', '春', '东', '昊', '琪', '睿', '轩', '浩',
                    '雨', '婷', '雪', '楠', '晨', '阳', '欣', '怡', '博', '涵',
                    '泽', '宇', '辰', '萱', '凯', '梓', '诺', '航', '然', '懿',
                ],
            ];
        }
        if ($type === 'internet') {
            return [
                '清风徐来', '山间明月', '落日飞车', '橘子汽水', '一只绵羊', '奶茶三分甜',
                '银河修理员', '逃跑计划', '云朵收藏家', '晚风告白', '深海蓝鲸', '星星不眨眼',
                '半糖去冰', '猫系少女', '追风少年', '月亮邮递员', '西瓜太郎', '宇宙漫游指南',
                '口袋里的阳光', '慢半拍', '汽水味夏天', '路过人间', '治愈系小鹿', '草莓啵啵',
                '风吹过的街道', '柠檬不酸', '奶茶不加糖', '睡不醒的猫', '北海有鱼', '迷路的星星',
                '咸鱼翻身', '快乐星球居民', '小行星撞地球', '山止川行', '鹿见不平', '起风了',
                '慢热鬼', '南巷旧人', '折耳根战神', '猫吃鱼狗吃肉', '土豆炖马铃薯', '芝士就是力量',
                '飞鸟与鱼', '半盏流年', '拾光机', '宇宙第一甜', '熬夜冠军', '干饭魂',

                // 1‑50 简约文艺风
                "晚风叙旧", "山野来信", "雾漫山河", "月色落肩头", "枕星而眠",
                "人间慢步调", "渡川赴月", "风也温柔", "云间寄信", "半盏清梦",
                "晚枫知意", "山海赴约", "拾一缕星光", "秋屿归舟", "星落于野",
                "风栖浅巷", "月下观潮", "迟来晚风", "青衫渡客", "雾里寻川",
                "橘子海落日", "浅夏余温", "赴一场烟火", "枕风听晚", "山野寻风",
                "星河漫渡", "晚风知我意", "闲渡人间", "云边杂货铺", "南巷晚风",
                "雾屿听风", "晚风漫山野", "月落西洲", "人间观客", "风渡星河",
                "秋赴山河", "星垂旷野", "浅梦归期", "清欢渡余生", "晚风叙流年",
                "云间拾月", "山野余欢", "渡月归川", "晚雾归舟", "人间拾光者",
                "风过南堤", "月栖梧桐", "旧巷听风", "山海皆可平", "星子漫衣襟",

                // 51‑100 生活化普通用户昵称（最贴近真实注册用户）
                "爱吃小番茄", "午后喝咖啡", "街角等晚风", "平凡小日子", "人间小过客",
                "夏日冰汽水", "下班看晚霞", "爱吃烤红薯", "橘子味晚风", "闲散的路人",
                "喜欢下雨天", "晚风吃西瓜", "街角小星光", "平淡小欢喜", "慢热的旅人",
                "半杯冰可乐", "山野小闲人", "偷得半日闲", "夜里看月亮", "晚风小记",
                "热爱生活吖", "一杯热奶茶", "秋日拾落叶", "晚风逛人间", "普通小市民",
                "云朵收藏家", "街角拾微光", "周末去散步", "晚风伴清茶", "人间小烟火",
                "爱吃水煮鱼", "月色便利店", "慵懒小日常", "赴人间烟火", "晚风听故事",
                "夏日橘子冰", "闲散观世人", "傍晚吹晚风", "清茶伴晚风", "日子慢慢过",
                "云朵小碎片", "街角看日落", "喜欢吃芒果", "晚风渡人间", "平凡的欢喜",
                "午后晒暖阳", "山野小过客", "夜色漫窗台", "一杯柠檬水", "人间小闲客",

                // 101‑150 清冷氛围感
                "寒江渡客", "雾锁孤城", "月下孤舟", "晚渡寒川", "风月不问归",
                "暮色沉山海", "孤屿听潮", "霜落人间", "风辞旧梦", "寒月渡江",
                "晚雾沉舟", "山河赴暮色", "月下辞客", "孤风远渡", "秋霜覆野",
                "雾隐青山", "寒星落海", "暮色辞川", "风月皆过客", "江月逐行舟",
                "冷雾漫汀洲", "晚川辞月", "孤舟向晚", "山河入暮色", "风辞山海",
                "寒屿观潮", "月下离人", "霜风渡野", "雾尽风来", "暮色归山海",
                "江风辞旧", "星沉寒水", "秋夜渡川", "空山闻晚", "风月寄山河",
                "寒雾归舟", "远风赴月", "暮色漫江", "孤风辞梦", "山河枕月色",
                "雾中归客", "寒夜观星", "晚江听浪", "风落旧川", "霜月渡人间",
                "空山暮雪", "远屿听风", "江月辞晚", "冷山赴雾", "风月赴流年",

                // 151‑200 带数字后缀，模拟平台真实用户（QQ/抖音常见样式）
                "晚风叙旧72", "山野来信09", "雾漫山河36", "枕星而眠21", "人间慢步调58",
                "渡川赴月14", "云间寄信83", "半盏清梦47", "晚枫知意66", "秋屿归舟29",
                "爱吃小番茄33", "午后喝咖啡71", "街角等晚风17", "夏日冰汽水92", "下班看晚霞44",
                "橘子味晚风61", "偷得半日闲25", "夜里看月亮88", "云朵收藏家53", "周末去散步12",
                "寒江渡客77", "雾锁孤城31", "月下孤舟69", "晚渡寒川23", "风月不问归49",
                "暮色沉山海81", "孤屿听潮16", "霜落人间55", "风辞旧梦38", "寒月渡江74",
                "南巷晚风27", "星落于野94", "闲渡人间42", "旧巷听风63", "秋赴山河19",
                "一杯热奶茶86", "秋日拾落叶34", "普通小市民51", "夜色漫窗台79", "午后晒暖阳22",
                "孤舟向晚67", "雾隐青山11", "寒星落海45", "暮色辞川84", "江月逐行舟30",
                "云朵小碎片59", "街角看日落75", "晚风逛人间18", "清茶伴晚风91", "山野小闲人41"
            ];
        }
        return [];
    }
}
