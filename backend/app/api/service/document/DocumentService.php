<?php

namespace app\api\service\document;

use app\common\model\document\DocumentReadLog;
use app\common\service\CHttpResponse;

class DocumentService
{
    private $model;

    public function __construct()
    {
        $this->model = new DocumentReadLog();
    }

    /**
     * 获取文档类型列表
     */
    public function getTypeList(): array
    {
        return DocumentReadLog::TYPE_MAP;
    }

    /**
     * 提交文档已读状态
     * @param int $uid 用户ID
     * @param int $documentType 文档类型
     * @return CHttpResponse
     */
    public function submitReadStatus(int $uid, int $documentType): CHttpResponse
    {
        if (!isset(DocumentReadLog::TYPE_MAP[$documentType])) {
            return res()->fail('无效的文档类型');
        }

        $record = $this->model->where([
            'uid' => $uid,
            'document_type' => $documentType
        ])->find();

        $now = msectime();
        if ($record) {
            // 已存在记录，更新时间
            $record->save([
                'status' => 1,
                'update_time' => $now
            ]);
        } else {
            // 新记录
            $this->model->insert([
                'uid' => $uid,
                'document_type' => $documentType,
                'status' => 1,
                'create_time' => $now,
                'update_time' => $now
            ]);
        }

        return res()->success(null, '提交成功');
    }

    /**
     * 查询用户指定文档的已读状态
     * @param int $uid 用户ID
     * @param int|null $documentType 文档类型（null则返回所有）
     * @return CHttpResponse
     */
    public function queryReadStatus(int $uid, ?int $documentType = null): CHttpResponse
    {
        $query = $this->model->where('uid', $uid);

        if ($documentType !== null && $documentType > 0) {
            $query->where('document_type', $documentType);
        }

        $records = $query->select()->toArray();

        // 构建结果：对所有文档类型返回状态
        $result = [];
        foreach (DocumentReadLog::TYPE_MAP as $type => $name) {
            $found = false;
            foreach ($records as $record) {
                if ($record['document_type'] == $type) {
                    $result[] = [
                        'document_type' => $type,
                        'document_name' => $name,
                        'is_read' => $record['status'] == 1,
                        'read_time' => $record['update_time']
                    ];
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $result[] = [
                    'document_type' => $type,
                    'document_name' => $name,
                    'is_read' => false,
                    'read_time' => 0
                ];
            }
        }

        if ($documentType !== null && $documentType > 0) {
            // 只返回指定类型
            foreach ($result as $item) {
                if ($item['document_type'] == $documentType) {
                    return res()->success($item, '查询成功');
                }
            }
            return res()->success([
                'document_type' => $documentType,
                'document_name' => DocumentReadLog::TYPE_MAP[$documentType] ?? '',
                'is_read' => false,
                'read_time' => 0
            ], '查询成功');
        }

        return res()->success($result, '查询成功');
    }
}
