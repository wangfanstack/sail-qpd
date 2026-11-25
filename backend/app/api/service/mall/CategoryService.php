<?php
namespace app\api\service\mall;

use app\api\model\mall\MallCategory;
use app\api\model\mall\MallGoods;

class CategoryService
{
    public function getList(int $pid,$page = 1,$limit=20){
        $mallCategory = new MallCategory();
        $where = [
            ['pid', '=', $pid],
            ['hide', '=', 0],
        ];
        try {
            $list = $mallCategory->getList($where,$page,$limit); // 这里获取子集分类
            $new_category = array();
            $mallGoods = new MallGoods();
            foreach ($list as &$v) {
                $c_new_list = [];
                $c_list = $mallCategory->getCategoryList($v['id']); // 获取子集分类
                if($c_list){
                    foreach ($c_list as $key => $item) {
                        if($v['pid']==0){
                            //pid=0时需要多查一级
                            $d_list = $mallCategory->getCategoryList($item['id']); // 获取子集分类
                            if($d_list){
                                foreach ($d_list as $d_key => $d_item) {
                                    $c_categoryIds = $mallCategory->getAllCategoryById($d_item['id']);
                                    $c_count = $mallGoods->checkCategoryGoods($c_categoryIds);
                                    $item['count'] = $c_count;
                                    if($c_count > 0){
                                        $exists = true;
                                        foreach ($c_new_list as $c_item) {
                                            if($c_item['id']==$item['id']){
                                                $exists = false;
                                            }
                                        }
                                        if($exists){
                                            $c_new_list[] = $item;
                                        }
                                    }
                                }
                            }
                        }else{
                            $c_categoryIds = $mallCategory->getAllCategoryById($item['id']);
                            $c_count = $mallGoods->checkCategoryGoods($c_categoryIds);
                            $item['count'] = $c_count;
                            if($c_count > 0){
                                $c_new_list[] = $item;
                            }
                        }
                    }
                }
                if(!empty($c_new_list) && count($c_new_list)>0){
                    foreach ($c_new_list as $key => $c_new_item) {
                        $c_new_list[$key]['image'] = getFilesAttr($c_new_item['image']);
                    }
                    $v['list'] = $c_new_list;
                }
            }
            return res()->success($list,'成功');
        } catch (\Exception $ex) {
            setErrLog('查询分类', $ex);
            return res()->fail('操作异常');
        }
    }

    public function getCategoryList(int $pid){
        $mallCategory = new MallCategory();
        try {
            $list = $mallCategory->getCategoryList($pid); // 获取子集分类
            $new_category = array();
            $mallGoods = new MallGoods();
            $num = 0;
            foreach ($list as $v) {
                $categoryIds = $mallCategory->getAllCategoryById($v['id']);
                $c_count = $mallGoods->checkCategoryGoods($categoryIds);
                $v['count'] = $c_count;
                $c_new_list = [];
                if($c_count > 0) {
                    $v['image'] = getFilesAttr($v['image']);
                    $new_category[$num] = $v;
                    $c_list = $mallCategory->getCategoryList($v['id']); // 获取子集分类
                    if ($c_list) {
                        foreach ($c_list as $key => $item) {
                            $categoryIds = $mallCategory->getAllCategoryById($item['id']);
                            $c_count = $mallGoods->checkCategoryGoods($categoryIds);
                            $item['count'] = $c_count;
                            if($c_count > 0){
                                $c_new_list[] = $item;
                            }
                            /*if ($v['pid'] == 0) {
                                //pid=0时需要多查一级
                                $d_list = $mallCategory->getCategoryList($item['id']); // 获取子集分类
                                if ($d_list) {
                                    foreach ($d_list as $d_key => $d_item) {
                                        $c_categoryIds = $mallCategory->getAllCategoryById($d_item['id']);
                                        $c_count = $mallGoods->checkCategoryGoods($c_categoryIds);
                                        $item['count'] = $c_count;
                                        if ($c_count > 0) {
                                            $exists = true;
                                            foreach ($c_new_list as $c_item) {
                                                if ($c_item['id'] == $item['id']) {
                                                    $exists = false;
                                                }
                                            }
                                            if ($exists) {
                                                $c_new_list[] = $item;
                                            }
                                        }
                                    }
                                }
                            } else {
                                $c_categoryIds = $mallCategory->getAllCategoryById($item['id']);
                                $c_count = $mallGoods->checkCategoryGoods($c_categoryIds);
                                $item['count'] = $c_count;
                                if ($c_count > 0) {
                                    $c_new_list[] = $item;
                                }
                            }*/
                        }
                    }
                }
                if(!empty($c_new_list) && count($c_new_list)>0){
                    foreach ($c_new_list as $key => $c_new_item) {
                        $c_new_list[$key]['image'] = getFilesAttr($c_new_item['image']);
                    }
                    $new_category[$num]['list'] = $c_new_list;
                    $num++;
                }
            }
            return res()->success($new_category,'成功');
        } catch (\Exception $ex) {
            setErrLog('查询分类', $ex);
            return res()->fail('操作异常');
        }
    }
}