<?php
/**
 * Created by PhpStorm
 * User: Nermif
 * Date: 2024/7/31
 * Time: 10:52
 */

namespace app\common\service\user;

use app\common\model\BaseModel;
use think\helper\Str;

class UserPlatformService
{
    protected string|int $uid;
    protected BaseModel $user;
    /**
     * @var BaseModel
     */
    protected $class;

    protected string $field = 'openid';

    public function __construct($platform)
    {
        $class = 'app\\common\\model\\user\\' . Str::studly(sprintf('user_%s', $platform));
        if (!class_exists($class)) {
            throw new \RuntimeException($class . 'not found.');
        }
        $this->class = new $class;
    }

    public function setField(string $field)
    {
        $this->field = $field;
        return $this;
    }

    public function bind($uid, $openId)
    {
        $this->uid = $uid;
        /** @var BaseModel $model */
        $model = $this->class;
        $res = $model::create(['uid' => $this->uid, $this->field => $openId]);
        if ($res->isEmpty()) {
            return false;
        }
        $this->user = $res;
        return true;
    }

    public function getUser($uid = null)
    {
        if (isset($this->user)) {
            return $this->user;
        }
        /** @var BaseModel $model */
        $model = $this->class;
        $found = $model->where('uid', $uid)->find();
        // $user 声明为非空 BaseModel，查无记录时 find() 返回 null，直接赋值会抛 TypeError；
        // 仅在命中时缓存，未命中则原样返回 null，由各调用方自行判空。
        if ($found !== null) {
            $this->user = $found;
        }
        return $found;
    }
}