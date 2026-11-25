<?php
/**
 * 收款信息（静默开户）接口
 *
 * 路径全部走 /api/withdraw/account/*，对外不出现汇付/开户/入驻字样（方案 §6.7）
 * 响应不返回 apply_no / huifu_id / token_no。
 */

namespace app\api\controller\finance;

use app\api\controller\BaseController;
use app\api\model\Users;
use app\common\service\finance\WithdrawAccountService;
use DI\Attribute\Inject;

class WithdrawAccountController extends BaseController
{
    #[Inject]
    protected WithdrawAccountService $service;

    /** 收款信息状态 */
    public function status()
    {
        $uid = (int)($this->userId ?? 0);
        $this->result(res()->success($this->service->status($uid)));
    }

    /** 提交开户 + 入驻 */
    public function bind()
    {
        $uid = (int)($this->userId ?? 0);
        $data = $this->request->post();

        $pwdErr = $this->checkSafePwd($uid, (string)($data['safe_pwd'] ?? ''));
        if ($pwdErr !== '') {
            $this->result(res()->fail($pwdErr));
            return;
        }
        unset($data['safe_pwd']);

        $r = $this->service->bind($uid, $data);
        $this->result($r['ok']
            ? res()->success($r['data'], $r['msg'])
            : res()->fail($r['msg']));
    }

    /** 审核状态查询（refresh=1 时向汇付查询一次，限流 10s） */
    public function audit()
    {
        $uid = (int)($this->userId ?? 0);
        $refresh = (string)$this->request->get('refresh', '0') === '1';
        $this->result(res()->success($this->service->audit($uid, $refresh)));
    }

    /** 换卡（原地覆盖） */
    public function changeCard()
    {
        $uid = (int)($this->userId ?? 0);
        $data = $this->request->post();

        $pwdErr = $this->checkSafePwd($uid, (string)($data['safe_pwd'] ?? ''));
        if ($pwdErr !== '') {
            $this->result(res()->fail($pwdErr));
            return;
        }
        unset($data['safe_pwd']);

        $r = $this->service->changeCard($uid, $data);
        $this->result($r['ok']
            ? res()->success($r['data'], $r['msg'])
            : res()->fail($r['msg']));
    }

    /** 失败重提（不重新开户） */
    public function retry()
    {
        $uid = (int)($this->userId ?? 0);
        $data = $this->request->post();

        $pwdErr = $this->checkSafePwd($uid, (string)($data['safe_pwd'] ?? ''));
        if ($pwdErr !== '') {
            $this->result(res()->fail($pwdErr));
            return;
        }
        unset($data['safe_pwd']);

        $r = $this->service->retry($uid, $data);
        $this->result($r['ok']
            ? res()->success($r['data'], $r['msg'])
            : res()->fail($r['msg']));
    }

    /** 交易密码校验（与提现保持一致的口径与文案） */
    private function checkSafePwd(int $uid, string $pwd): string
    {
        if ($pwd === '') {
            return '交易密码不能为空';
        }
        $user = (new Users())->find($uid);
        if (empty($user['safe_password'])) {
            return '请到账户中心设置交易密码';
        }
        if (!passwordVerify($pwd, $user['safe_password'])) {
            return '交易密码不正确';
        }
        return '';
    }
}
