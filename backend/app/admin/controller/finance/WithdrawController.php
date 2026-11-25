<?php

namespace app\admin\controller\finance;

use app\admin\controller\BaseController;
use app\admin\service\finance\WithdrawService;
use app\admin\traits\CurdController;
use DI\Attribute\Inject;

class WithdrawController extends BaseController
{
    use CurdController;

    #[Inject]
    protected WithdrawService $service;

    public function save()
    {
        $admin = $this->admin;
        $this->checkPostRequest();
        $id = $this->request->get('id');
        $data = $this->request->post();
        if (!isset($data['id'])) {
            $data['id'] = $id;
        }
        // 验证器是否存在
        $class = $this->parseClass('validate', $this->request->parseControllerPath());
        if (class_exists($class)) {
            $this->validate($data, $this->request->parseControllerPath() . '.' . $this->request->action);
        }
        $result = $this->service->save($admin, $data);
        $this->result($result);
    }

    public function edit()
    {
        $id = $this->request->get('id');
        $result = $this->service->getInfo($id);
        if ($result->isFail()) {
            $this->error($result);
        }
        $this->assign($result->getData());
        return $this->fetch();
    }

    public function delete()
    {
        $admin = $this->admin;
        $id = $this->request->input('id');
        $this->checkPostRequest();
        $result = $this->service->withdrawDelete($admin, $id);
        $this->result($result);
    }

    /** 汇付单主动查单（异步通知丢失时补状态） */
    public function sync()
    {
        $this->checkPostRequest();
        $this->result($this->service->syncHuifu((int)$this->request->input('id')));
    }

    /** 汇付单手动重发（待重发/待人工） */
    public function resend()
    {
        $this->checkPostRequest();
        $this->result($this->service->resendHuifu($this->admin, (int)$this->request->input('id')));
    }

    /** 汇付单人工完结（已到账/未打款并退回） */
    public function finish()
    {
        $this->checkPostRequest();
        $this->result($this->service->finishHuifu($this->admin, $this->request->post()));
    }

    /** 自动打款开关状态（止血） */
    public function pauseStatus()
    {
        $this->result($this->service->pauseStatus());
    }

    /** 暂停 / 恢复自动打款 */
    public function pause()
    {
        $this->checkPostRequest();
        $paused = (int)$this->request->post('paused', 1) === 1;
        $this->result($this->service->setPause($this->admin, $paused));
    }

    /**
     * 导出待批量转账列表（银行批量转账 Excel 模板）
     * 仅对前端选中的提现记录生效，仅输出可转账状态（active IN 0,1）且字段完整的记录
     */
    public function exportBatchTransfer()
    {
        $this->checkPostRequest();
        // 1) 接收选中记录 ID 列表（前端以 JSON 形式 POST {ids:[...]}）
        $ids = $this->request->post('ids', []);
        if (!is_array($ids)) {
            $raw = $this->request->rawBody();
            $decoded = !empty($raw) ? json_decode((string)$raw, true) : [];
            $ids = $decoded['ids'] ?? [];
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)$ids))));
        if (empty($ids)) {
            return res()->fail('未选择任何提现记录，请先勾选要导出的记录');
        }
        if (count($ids) > 1000) {
            return res()->fail('单次最多导出 1000 条记录');
        }

        // 2) 查询并映射字段（含状态过滤、字段完整性校验）
        $data = $this->service->getBatchTransferData($ids);
        if ($data === false) {
            return res()->fail('存在记录银行卡信息（收款人/账号/开户行/到账金额）不完整，无法导出，请先补全');
        }
        if (empty($data['list'])) {
            return res()->fail('所选记录中没有可导出的待转账记录（仅支持未处理/审核成功的提现）');
        }

        // 3) 生成 Excel 并直接返回下载流
        $fileName = '批量转账_' . date('Ymd_His') . '_' . count($data['list']) . '条';
        $titleArr = ['收款方名称', '收款方账号', '收款方开户行名称', '收款行联行号', '金额', '附言/用途'];
        $paramArr = ['bank_user', 'bank_card', 'bank_name', 'bank_link', 'finish', 'remark'];
        $numArr   = ['finish'];
        $response = \app\common\utils\Excel::exportDownload($data['list'], $titleArr, $paramArr, $fileName, $numArr);

        // 4) 修正中文文件名乱码：按 RFC 5987 提供 filename*（现代浏览器优先），ASCII 名兜底
        $asciiName = 'batch_transfer_' . date('Ymd_His') . '.xlsx';
        $utfName   = rawurlencode($fileName . '.xlsx');
        $response->withHeader(
            'Content-Disposition',
            'attachment; filename="' . $asciiName . '"; filename*=UTF-8\'\'' . $utfName
        );
        return $response;
    }

}