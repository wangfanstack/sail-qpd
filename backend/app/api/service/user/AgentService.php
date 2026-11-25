<?php


namespace app\api\service\user;

use app\api\model\Region;
use app\api\model\user\UserAgent;
use app\api\model\user\UserRelation;
use app\common\exceptions\AppException;
use app\common\model\Users;
use think\facade\Db;

class AgentService
{
    /**
     * 区域代理模型
     * 显式声明属性：PHP 8.2+ 对未声明属性赋值会触发 Deprecated，
     * error_reporting=E_ALL 时会被转成 ErrorException 导致接口 500。
     * @var UserAgent
     */
    protected $model;

    public function __construct()
    {
        $this->model = new UserAgent();
    }

    public function getList(int $uid, $page = 1, $limit=20){
        $dai = (new UserRelation())->where(['uid'=>$uid])->value('dai') ?? 0;
        $where = [
            ['user_agent.status', '=', 1],
            ['user.is_agent', '=', 1],
            ['relation.re_path', 'like', '%,'.$uid.',%'],
        ];
        $result = [];
        $list = $this->model
            ->withJoin(['user' => ['nick_name', 'true_name', 'head_img'], 'relation' => ['dai', 're_path']])
            ->where($where)->order('dai')->page($page, $limit)->select()
            ->each(function ($item) use($dai, &$result){
                /** @var UserAgent $item */
                $info = [
                    'id' => $item['id'],
                    'uid' => $item['uid'],
                    'username' => $item['username'],
                    'nick_name' => ($item['true_name'] ?: $item['nick_name']) ?: $item['username'],
                    'dai' => $item['dai'] - $dai,
                    'head_img' => $item['head_img'],
                    'agent_per' => $item['agent_per']
                ];
                $result[] = $info;
            });
        return res()->success($result);
    }

    public function addAgent($uid, $data)
    {
        $user_model = new Users();
        $u_info = $user_model->find($uid);
        if (!$u_info) {
            return res()->fail('登录用户信息有误');
        }
        //判断区域是否存在
        $region = new Region();
        $area_arr = $region->getAreaName($data['area_code']);
        if (empty($area_arr)) {
            return res()->fail('选择的地区码不存在');
        }
        $count = count($area_arr);
        if($count == 2){
            $data['area_name'] = $area_arr[0]['area_name'] . $area_arr[1]['area_name'];
        }elseif ($count == 3){
            $data['area_name'] = $area_arr[0]['area_name'] . $area_arr[1]['area_name'] . $area_arr[2]['area_name'];
        }else{
            return res()->fail('只能选择市级或县级区域');
        }
        $uaModel = new UserAgent();
        //判断区域是否被申请(代理商需要验证)
        $areaArr = $uaModel->getHasAreaList();
        if (in_array($data['area_code'], $areaArr)) {
            return res()->fail('选择的地区已被申请');
        }
        /*if($uaModel->isHasAgent($uid)){
            return res()->fail('您已提交申请，请勿重复提交');
        }*/
        $info = $uaModel->where('uid', $uid)->find();
        if ($info) {
            if ($info['active'] >= 0) {
                return res()->fail('您已提交申请，请勿重复提交');
            }
        }
        $data['uid'] = $uid;
        $data['username'] = $u_info['username'];

        if ($info) {
            $data['active'] = 0;
            $re = $this->model->where('uid', $uid)->save($data);
        } else {
            $re = $this->model->insertAuto($data);
        }
        if (!$re) {
            return res()->fail('申请代理失败');
        }
        return res()->success(null, '申请代理成功');
    }

    public function getInfo(int $uid){
        $where = [
            ['uid', '=', $uid],
            //['active', '>=', 0],
        ];
        $activeArr = arrConfig()->getParam('agent_active');
        $levelArr = arrConfig()->getParam('agent_level');
        $info = $this->model->where($where)->find();
        if($info) {
            $info['active_name'] = $activeArr[$info['active']];
            $info['level_name'] = $levelArr[$info['level']];
        }
        $result['info'] = $info;
        unset($levelArr[0]);
        $result['level_arr'] = $levelArr;
        return res()->success($result);
    }

    public function editAgent($uid, $data, $is_cancel = 0)
    {
        if ($uid == $data['uid']) {
            return res()->fail('不能对自己进行操作');
        }
        $user_model = new Users();
        $u_info = $user_model->find($uid);
        if (!$u_info) {
            return res()->fail('登录用户信息有误');
        }
        if ($u_info['status'] != 1 || $u_info['is_agent'] != 1) {
            return res()->fail('您不是代理身份，无法进行操作');
        }
        $info = $this->model->where(['uid'=>$data['uid'], 'status'=>1])->find();
        if (empty($info)) {
            return res()->fail('下级代理数据不存在');
        }

        $u_where = [
            ['id', '=', $info['uid']]
        ];
        $a_info = $user_model->with('relation')->where($u_where)->find();
        if ( ! $a_info) {
            return res()->fail('设置用户信息有误');
        }
        $re_path = $a_info['re_path'] ?? ',';
        if ( ! in_array($uid, explode(',', $re_path))) {
            return res()->fail('所设置用户不在您的推荐网体下');
        }
        if ($a_info['status'] != 1) {
            return res()->fail('所设置用户已被冻结');
        }

        if($is_cancel == 1){
            $str = '撤销代理';
            $e_data = [
                'status' => 2,
                'cancel_type' => 1,
                'cancel_uid' => $uid,
                'cancel_username' => $u_info['username'],
                'cancel_time' => time()
            ];
        }else{
            $str = '设置比例';
            $agent_per = (new UserAgent())->where(['uid' => $uid, 'status' => 1])->value('agent_per') ?? 0;
            if ($data['agent_per'] <= 0) {
                return res()->fail('代理收益比例必须大于0');
            }
            if ($data['agent_per'] > $agent_per) {
                return res()->fail('代理收益比例不能大于可分配收益比例');
            }
            if ($data['agent_per'] == $info['agent_per']) {
                return res()->success(null, $str.'成功');
            }
            $e_data = [
                'agent_per' => $data['agent_per']
            ];
        }
        try {
            Db::transaction(function () use ($info, $str, $is_cancel, $user_model, $e_data) {
                $result = $info->save($e_data);
                if(!$result){
                    throw new AppException($str.'失败');
                }
                if ($is_cancel == 1) {
                    $re = $user_model->where(['id' => $info['uid'], 'is_agent' => 1])->save(['is_agent' => 0, 'agent_level' => 0]);
                    if ( ! $re) {
                        throw new AppException('取消用户代理身份失败');
                    }
                }
            });
        } catch (\Throwable $e) {
            setErrLog($str.'提交事务异常', $e);
            return res()->fail($str.'异常');
        }
        return res()->success(null, $str.'成功');
    }
}