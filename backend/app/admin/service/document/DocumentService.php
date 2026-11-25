<?php

namespace app\admin\service\document;

use app\common\model\document\DocumentReadLog;
use app\common\model\Users;
use app\common\service\CHttpResponse;
use support\Log;

class DocumentService
{
    /**
     * 获取文档已读记录列表
     *
     * @param array $data 请求参数
     * @return CHttpResponse
     */
    public function getList(array $data): CHttpResponse
    {
        try {
            $page = max(1, (int)($data['page'] ?? 1));
            $limit = min(100, max(1, (int)($data['limit'] ?? 15)));

            $model = new DocumentReadLog();
            $list = $model
                ->alias('dr')
                ->join(['users' => 'u'], 'u.id = dr.uid', 'left')
                ->field('dr.*, u.username, u.nick_name, u.mobile')
                ->order('dr.create_time', 'desc')
                ->paginate($limit);

            // 处理类型名称
            if ($list && method_exists($list, 'items')) {
                foreach ($list->items() as &$item) {
                    $item['document_type_name'] = DocumentReadLog::TYPE_MAP[(int)$item['document_type']] ?? '未知';
                    $item['mobile'] = hideStr($item['mobile'] ?? '');
                }
            }

            return res()->success($list);
        } catch (\Exception $e) {
            Log::error('获取文档已读记录列表失败: ' . $e->getMessage());
            return res()->fail('操作异常');
        }
    }
}
