<?php


namespace app\admin\service\user;


use app\admin\model\user\UserRelation;
use app\admin\model\Users;
use app\admin\service\BaseService;
use app\admin\traits\CurdService;
use app\common\utils\AccountHelper;
use think\helper\Str;

class RelationService extends BaseService
{
    use CurdService;

    public function __construct()
    {
        $this->model = new UserRelation();
    }

    public function getList($data)
    {
        list($page, $limit, $where) = $this->model->buildTableParames($data);
        //获取模型表名
        $table_name = Str::snake($this->model->getName());
        $whereOr = [];
        if(!empty($where)){
            foreach ($where as $key => $item) {
                if($item[0] == 'username'){
                    $info = $this->model->where([$item])->find();
                    if($info) {
                        $re_path = $info['re_path'] . $info['uid'] . ',';
                        $whereOr[] = [$table_name . '.uid', '=', $info['uid']];
                        $whereOr[] = [$table_name.'.re_path','LIKE',$re_path.'%'];
                    }
                    unset($where[$key]);
                }elseif($item[0] == 'mobile'){
                    // 手机/邮箱合并搜索：单框同时匹配手机号与邮箱号
                    $UsersModel = new Users();
                    $account = trim((string)($item[2] ?? ''), '%');
                    if (AccountHelper::isEmail($account)) {
                        $userList = $UsersModel->alias('u')
                            ->join(['user_relation'=>'r'], 'r.uid = u.id')
                            ->where([['email',$item[1],$item[2]]])
                            ->field('r.uid,r.re_path')
                            ->orderRaw('FIELD(mark_area, 1,2,3,0)')
                            ->select();
                    } else {
                        $userList = $UsersModel->alias('u')
                            ->join(['user_relation'=>'r'], 'r.uid = u.id')
                            ->where([['mobile',$item[1],$item[2]]])
                            ->field('r.uid,r.re_path')
                            ->orderRaw('FIELD(mark_area, 1,2,3,0)')
                            ->select();
                    }
                    if($userList){
                        foreach ($userList as $value) {
                            $re_path = $value['re_path'].$value['uid'].',';
                            $whereOr[] = [$table_name.'.uid','=',$value['uid']];
                            $whereOr[] = [$table_name.'.re_path','LIKE',$re_path.'%'];
                        }
                    }
                    unset($where[$key]);
                }else{
                    $item[0] = $table_name.'.'.$item[0];
                }
            }
        }
        $field = $table_name.'.*,'.$table_name.'.referral_id as pid,'.$table_name.'.uid as id'
            .',u.mobile as mobile,u.email as email,u.is_agent as is_agent'
            .',u.agent_level as agent_level,u.is_distributor as is_distributor'
            .',u.active as active,u.level as level,u.level_v as level_v,u.is_zero_distributor as is_zero_distributor'
            .',ut.self_amount as self_amount,ut.re_team_total as re_team_total';
        $listModel = $this->model->alias($table_name)
            ->leftJoin('users u', 'u.id = '.$table_name.'.uid')
            ->leftJoin('user_total ut', 'ut.uid = '.$table_name.'.uid')
            ->order('uid asc');
        if($where){
            $listModel->where($where);
        }
        if($whereOr){
            $listModel->whereOr($whereOr);
        }
        $list = $listModel->field($field)
            ->select();
        if(!empty($list)){
            $arrConfig = arrConfig()->getParams(['user_level', 'agent_level', 'user_active']);
            $userLevel = $arrConfig['user_level'];
            $agentLevel = $arrConfig['agent_level'];
            $userActive = $arrConfig['user_active'];
            //是否代理【0否、1是】
            foreach ($list as $key => $item) {
                $level = max($item['level'], $item['level_v']);
                $item['level'] = $level;
                $item['level_name'] = $userLevel[$level] ?? '';
                // 0 元分销员标识（前端会员级别列据此展示 0 元徽标/升级中角标，方案 §3.15 v8.1）
                $item['is_zero_distributor'] = (int)($item['is_zero_distributor'] ?? 0);
                //$item['level_v_name'] = $userLevel[$item['level_v']] ?? '';
                $item['agent_level'] = $agentLevel[$item['agent_level']] ?? '';
                $item['is_agent'] = $item['is_agent'] == 1 ? '是' : '否';
                $item['active_name'] = $userActive[$item['active']] ?? '';
                $item['self_amount'] = floatval($item['self_amount']);
                $item['re_team_total'] = floatval($item['re_team_total']);
                $list[$key] = $item;
            }
        }
        return res()->success($list);
    }

}