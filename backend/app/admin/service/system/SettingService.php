<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/6/13
 * Time: 12:11
 */

namespace app\admin\service\system;

use app\admin\model\system\SystemParameter;
use app\admin\model\system\SystemParameterGroup;
use app\admin\service\BaseService;
use app\common\service\CHttpResponse;
use think\db\exception\DataNotFoundException;
use think\db\exception\DbException;
use think\db\exception\ModelNotFoundException;
use think\db\Query;

class SettingService extends BaseService
{
    public function __construct()
    {
        $this->sort = ['sort' => 'desc', 'id' => 'asc'];
    }

    /**
     * 获取配置信息
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function getGroup($type = null)
    {
        $sort = $this->sort;
        $model = new SystemParameterGroup();
        $group = $model->with(['params' => function (Query $query) use ($sort) {
            $query->where('status', 1)->order($sort);
        }])->where('status', 1)->where('type', $type)->order($sort)->select();

        foreach ($group as $item) {
            /** @var \think\model\Collection $params */
            $params = $item['params'];
            if (!$params->isEmpty()) {
                foreach ($params as $param) {
                    $data = $this->parseUtilParams($param);

                    $html = $this->buildHtml($param['type'], $param['name'], $param['field'], $data, $param['value'], $param['tips']);
                    $param['html_content'] = $html;
                }
            }
        }

        return res()->success(compact('group'));
    }

    /**
     * 保存配置
     * @param array $data
     * @return CHttpResponse
     * @throws DataNotFoundException
     * @throws DbException
     * @throws ModelNotFoundException
     */
    public function saveConfig(array $data)
    {
        $model = new SystemParameter();
        $list = $model->whereIn('field', array_keys($data))->select();

        $model->startTrans();
        try {
            foreach ($list as $item) {
                if (!isset($data[$item['field']])) {
                    continue;
                }
                $value = $data[$item['field']];
                switch ($item['type']) {
                    case 'switch':
                        $value = $value === 'on' ? 1 : 0; // 重写value
                        break;
                }
                if ($value != $item['value']) {
                    $item->save(['value' => $value]);
                }
            }
            $model->commit();
        } catch (\Exception $exception) {
            $model->rollback();
            setErrLog($exception);
            return res()->fail('保存失败');
        }
        return res()->success(null, '保存成功');
    }

    /**
     * 解析组件参数
     * @param $param
     * @return array|array[]|string[]
     */
    public function parseUtilParams($param)
    {
        $data = [];
        $setup = $param['setup'] ?: [];
        if ($param['setup']) {
            $setup = explode("\n", trim($param['setup'], PHP_EOL));
        }
        switch ($param['type']) {
            case in_array($param['type'], ['radio', 'switch']):
                if ($setup) {
                    foreach ($setup as $i => $v) {
                        // 脏数据（缺少 "=>"）跳过而不是抛错：
                        // 一条坏配置不应让整个配置页 500（见 2026-11-03 故障复盘）
                        $opt = $this->splitOption((string)$v);
                        if ($opt === null) {
                            unset($setup[$i]);
                            continue;
                        }
                        [$value, $title] = $opt;

                        $attr = [];
                        if ($value !== null && $value === $param['value']) {
                            $attr['checked'] = true;
                        }

                        $setup[$i] = [
                            'title' => $title,
                            'value' => $value,
                            'attr' => $attr
                        ];
                    }
                    $data = array_values($setup);
                }
                break;
            case 'select':
                if ($setup) {
                    foreach ($setup as $i => $v) {
                        $opt = $this->splitOption((string)$v);
                        if ($opt === null) {
                            unset($setup[$i]);
                            continue;
                        }
                        [$value, $title] = $opt;

                        $attr = [];
                        if ($value !== null && $value === $param['value']) {
                            $attr['selected'] = true;
                        }
                        $setup[$i] = [
                            'title' => $title,
                            'value' => $value,
                            'attr' => $attr
                        ];
                    }
                    $data = array_values($setup);
                }
                break;
            case in_array($param['type'], ['text', 'textarea']):
                $data = [
                    [
                        'title' => trim((string)($param['name'] ?? '')),
                        'value' => $param['value'],
                        'attr' => [
                            'lay-verify' => $param['validate_rule']
                        ]
                    ]
                ];
                break;
            default:
                $data = [];
        }
        return $data;
    }

    /**
     * 拆分选项行 "value=>title"
     *
     * 返回 null 表示该行无效（空行 / 缺少分隔符），调用方跳过即可。
     * value 保持原样（不 trim），title 去首尾空白，与历史行为一致。
     */
    private function splitOption(string $line): ?array
    {
        if (trim($line) === '' || strpos($line, '=>') === false) {
            return null;
        }
        $parts = explode('=>', $line, 2);
        return [$parts[0], trim($parts[1])];
    }

    public function buildHtml(string $type, string $title, string $name, array $data, $value = null, string $tips = null)
    {
        foreach ($data as $index => &$item) {
            if (!isset($item['name'])) {
                $item['name'] = $name;
            }
            $item['attr'] = $item['attr'] ?? [];
        }
        unset($item);

        $html = '';
        switch ($type) {
            case 'text':
                $content = $this->buildText($title, $name, $data, $value);
                $html = $this->formItem($title, $content, $tips, true);
                break;
            case 'textarea':
                $content = $this->buildTextarea($title, $name, $data, $value, $tips);
                $html = $this->formItem($title, $content, null, true);
                break;
            case 'radio':
                $content = $this->buildRadio($title, $name, $data, $value);
                $html = $this->formItem($title, $content, $tips, true);
                break;
            case 'checkbox':
                break;
            case 'select':
                $content = $this->buildSelect($title, $name, $data, $value);
                $html = $this->formItem($title, $content, '', true);
                break;
            case 'switch':
                $content = $this->buildSwitch($title, $name, $data, $value);
                $html = $this->formItem($title, $content, $tips, true);
                break;
            default:
        }
        return $html;
    }

    public function buildCheckbox(string $title, array $data, $value = null, string $tips = null)
    {
        $type = 'checkbox';
        $data = [
            [
                'name' => 'sex',
                'title' => 'name',
                'value' => '男',
                'attr' => [
                    'disabled' => true,
                    'checked' => true,
                ]
            ],
            [
                'name' => 'sex',
                'title' => 'name',
                'value' => '男',
            ],
            [
                'name' => 'sex',
                'title' => 'name',
                'value' => '男',
            ]
        ];
    }

    public function buildSwitch(string $title, string $name, array $data, $value = null)
    {
        $type = 'checkbox';
        $checked = $value == 1 ? 'checked' : '';
        $attrStr = '';
        foreach ($data as $item) {
            unset($item['attr']['checked']); // 将选中的attr属性移除
            $attrStr .= $this->renderAttr($item['attr']) . ' ';
        }
        $switchTitle = array_column($data, 'title');

        $content = sprintf('<input type="hidden" name="%s" value="0">', $name); // https://blog.csdn.net/u012819495/article/details/107626161
        $content .= sprintf('<input type="%s" name="%s" title="%s" %s lay-skin="switch"%s>',
            $type, $name, implode('|', $switchTitle), $checked, $attrStr);
        return $content;
    }

    public function buildText(string $title, string $name, array $data, $value = null)
    {
        $type = 'text';
        $content = '';
        foreach ($data as $item) {
            $attr = $this->renderAttr($item['attr']);
            $content .= sprintf('<input type="%s" name="%s" value="%s" title="%s" %s class="layui-input">', $type, $item['name'], $item['value'], $item['title'], $attr);
        }
        return $content;
    }

    public function buildTextarea(string $title, string $name, array $data, $value = null, $tips = null)
    {
        $item = array_pop($data);
        $attr = $this->renderAttr($item['attr']);
        $tips = $tips ?: '请输入...';
        return sprintf('<textarea name="%s" placeholder="%s" class="layui-textarea" %s>%s</textarea>', $item['name'], $tips, $attr, $item['value']);
    }

    public function buildSelect(string $title, string $name, array $data, $value = null)
    {
        $content = sprintf('<select name="%s">', $name);
        foreach ($data as $item) {
            $attr = $this->renderAttr($item['attr']);
            $content .= sprintf('<option value="%s" %s>%s</option>', $item['value'], $attr, $item['title']);
        }
        $content .= '</select>';
        return $content;
    }

    public function buildRadio(string $title, string $name, array $data, $value = null)
    {
        $type = 'radio';
//        $data = [
//            [
//                'name' => 'sex',
//                'title' => '男',
//                'value' => '0',
//                'attr' => [ // attr直接输出在html
//                    'checked' => true,
//                    'disable' => true
//                ]
//            ],
//            [
//                'name' => 'sex',
//                'title' => '女',
//                'value' => '1',
//            ],
//        ];
        $content = '';
        foreach ($data as $item) {
            $attr = $this->renderAttr($item['attr']);
            $content .= sprintf('<input type="%s" name="%s" value="%s" title="%s" %s>', $type, $item['name'], $item['value'], $item['title'], $attr);
        }
        return $content;
    }

    public function formItem(string $title, string $content, $tips = null, $isBlock = false, $isWrap = false)
    {
        $label = sprintf('<label class="layui-form-label">%s</label>', $title);

        $class = 'layui-input-inline';
        if ($isBlock) {
            $class = 'layui-input-block';
        }
        if ($isWrap) {
            $class .= ' layui-input-wrap';
        }

        $block = sprintf('<div class="%s">%s</div>', $class, $content);
        $tips = $tips ? sprintf('<div class="layui-form-mid layui-text-em">%s</div>', $tips) : '';

        $html = <<<EOT
<div class="layui-form-item">
            {$label}
            {$block}
            {$tips}
</div>
EOT;
        return $html;
    }

    public function renderAttr($attr)
    {
        $html = [];
        foreach ($attr as $k => $v) {
            if (is_bool($v)) {
                $html[] = "{$k}='{$k}'";
            } else {
                $html[] = "{$k}='{$v}'";
            }
        }
        return implode(' ', $html);
    }

}