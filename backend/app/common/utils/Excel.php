<?php
/**
 * 导出导入公共逻辑类
 * +------------------
 * Created by PhpStorm.
 * User: mykee
 * Date: 2020-04-30
 * Time: 16:32
 * +------------------
 */

namespace app\common\utils;


use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use support\Log;
use think\facade\Db;

class Excel
{
    /**
     * 通用导出Excel表格
     * @param array $list /数据列表
     * @param array $titleArr /字段备注 例：['ID','姓名','昵称']
     * @param array $paramArr /字段参数 例：['id','name','nickname']
     * @param array $numArr /数字输出列 例：['number']
     * @param string $fileName /文件名
     */
    public static function outExcel($list, $titleArr, $paramArr, $fileName, $numArr = [],$path = '/template/')
    {
        try {
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $spreadsheet->getDefaultStyle()->getAlignment()->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_TOP);
            $spreadsheet->getDefaultStyle()->getAlignment()->setWrapText(true);
            $chars = array(
                'A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I',
                'J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R',
                'S', 'T', 'U', 'V', 'W', 'X', 'Y', 'Z',
                'AA', 'AB', 'AC', 'AD', 'AE', 'AF', 'AG', 'AH', 'AI',
                'AJ', 'AK', 'AL', 'AM', 'AN', 'AO', 'AP', 'AQ', 'AR',
                'AS', 'AT', 'AU', 'AV', 'AW', 'AX', 'AY', 'AZ'
            );
            foreach ($titleArr as $key => $item) {
                $sheet->setCellValue($chars[$key] . '1', $item);
                $sheet->getColumnDimension($chars[$key])->setAutoSize(true);
            }
            foreach ($list as $k => $v) {
                foreach ($paramArr as $key => $item) {
                    if (!empty($v[$item])) {
                        if (!empty($numArr) && in_array($item, $numArr)) {
                            $sheet->setCellValue($chars[$key] . ($k + 2), $v[$item]);//数字格式输出
                        } else {
                            $sheet->setCellValueExplicit($chars[$key] . ($k + 2), $v[$item], 's');//文本格式输出
                        }
                    }
                }
            }


            //  设置表格格式
            $writer = new Xlsx($spreadsheet);
            //  设置存储路径
            $basePath = public_path();
            $fullPath = $basePath . $path . $fileName . '.xlsx';
            if (!is_dir($basePath . $path)) mkdir($basePath . $path, 0777, true);
            $writer->save($fullPath);
            $filePath = $path . $fileName . '.xlsx';
            //Log::error('地址：'.$fullPath);
            return res()->success(['filePath'=>$filePath],'导入成功');
            /*header('Content-Type: application/vnd.ms-excel');
            header('Content-Disposition: attachment;filename="' . $fileName . '.xlsx"');
            header('Cache-Control: max-age=0');
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');*/
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('导出Excel表格异常');
        }
    }

    /**
     * 直接输出 Excel 文件流（供浏览器下载，用于导出按钮 window.location 跳转场景）
     * 不落盘、不经 JSON，直接以 Response 返回二进制流，前端 window.location 即可触发下载。
     * @param array $list 数据列表
     * @param array $titleArr 表头
     * @param array $paramArr 字段参数
     * @param string $fileName 文件名（不含后缀）
     * @param array $numArr 数字输出列
     * @return \support\Response|\app\common\service\CHttpResponse
     */
    public static function exportDownload($list, $titleArr, $paramArr, $fileName, $numArr = [])
    {
        try {
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $spreadsheet->getDefaultStyle()->getAlignment()->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_TOP);
            $spreadsheet->getDefaultStyle()->getAlignment()->setWrapText(true);
            $chars = array(
                'A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I',
                'J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R',
                'S', 'T', 'U', 'V', 'W', 'X', 'Y', 'Z',
                'AA', 'AB', 'AC', 'AD', 'AE', 'AF', 'AG', 'AH', 'AI',
                'AJ', 'AK', 'AL', 'AM', 'AN', 'AO', 'AP', 'AQ', 'AR',
                'AS', 'AT', 'AU', 'AV', 'AW', 'AX', 'AY', 'AZ'
            );
            foreach ($titleArr as $key => $item) {
                $sheet->setCellValue($chars[$key] . '1', $item);
                $sheet->getColumnDimension($chars[$key])->setAutoSize(true);
            }
            foreach ($list as $k => $v) {
                foreach ($paramArr as $key => $item) {
                    if (isset($v[$item]) && $v[$item] !== '') {
                        if (!empty($numArr) && in_array($item, $numArr)) {
                            $sheet->setCellValue($chars[$key] . ($k + 2), $v[$item]);//数字格式输出
                        } else {
                            $sheet->setCellValueExplicit($chars[$key] . ($k + 2), (string)$v[$item], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);//文本格式输出
                        }
                    }
                }
            }

            ob_start();
            (new Xlsx($spreadsheet))->save('php://output');
            $content = ob_get_clean();

            $response = response($content);
            $response->withHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            $response->withHeader('Content-Disposition', 'attachment; filename="' . $fileName . '.xlsx"');
            $response->withHeader('Cache-Control', 'max-age=0');
            return $response;
        } catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('导出Excel表格异常');
        }
    }

    /**
     * 将Excel表数据导入数据库（列从A开始，第1行为表头，第二行开始为内容）
     * @param $file_url /文件地址
     * @param $table_name /表名
     * @param $paramArr /字段参数 例：['id','name','nickname']
     * @return \app\common\service\CHttpResponse
     */
    public static function inExcel($file_url, $table_name, $paramArr){
        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(TRUE);
            $spreadsheet = $reader->load($file_url); //载入excel表格

            $worksheet = $spreadsheet->getActiveSheet();
            $highestRow = $worksheet->getHighestRow(); // 总行数
            $highestColumn = $worksheet->getHighestColumn(); // 总列数
            $highestColumnIndex = Coordinate::columnIndexFromString($highestColumn); // e.g. 5
            setErrLog('==='.$highestColumnIndex);

            $lines = $highestRow - 1;
            if ($lines <= 0) {
                return res()->fail('Excel表格中没有数据');
            }
            if($highestColumnIndex != count($paramArr)){
                setErrLog($highestColumnIndex);
                setErrLog($paramArr);
                return res()->fail('导入数据列数不一致');
            }

            $newArr = array();
            for ($row = 2; $row <= $highestRow; ++$row) {
                $data = array();
                foreach ($paramArr as $key=>$item) {
                    if(strstr($item, '_time')){//时间参数处理
                        $t = $worksheet->getCellByColumnAndRow($key + 1, $row)->getValue();
                        $time = intval(($t - 25569) * 3600 * 24);
                        $data[$item] = $time * 1000;
                    }else {
                        $data[$item] = $worksheet->getCellByColumnAndRow($key + 1, $row)->getValue();
                    }
                }
                $newArr[] = $data;
            }
            $re = Db::table($table_name)->insertAll($newArr);
            return res()->success(null,'导入成功');
        }catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('导入失败');
        }
    }

    /**
     * 读取Excel表格内容
     * @param $file_url
     * @param $file_type
     * @param $paramArr
     * @return \app\common\service\CHttpResponse
     */
    public static function fromExcel($file_url, $file_type, $paramArr)
    {
        try {
            //首字母转大写
            //$firstCapital = ucfirst($file_type);
            //$reader = IOFactory::createReader($firstCapital);
            /*if($file_type == 'xlsx'){
                $reader = IOFactory::createReader('Xlsx');
            }elseif($file_type == 'xls'){
                $reader = IOFactory::createReader('Xls');
            }elseif($file_type == 'csv'){
                $reader = IOFactory::createReader('Csv');
            }*/
            if ($file_type =='xlsx') {
                $reader = IOFactory::createReader('Xlsx');
            } else if ($file_type =='xls') {
                $reader = IOFactory::createReader('Xls');
            } else if ($file_type=='csv') {
                $reader = IOFactory::createReader('Csv');
                //默认输入字符集
                $reader->setInputEncoding('GBK');
                //默认的分隔符
                $reader->setDelimiter(',');
            }else{
                Log::error('文件格式有误');
                return res()->fail('文件格式有误');
            }
            $reader->setReadDataOnly(TRUE);
            $spreadsheet = $reader->load($file_url); //载入excel表格

            $worksheet = $spreadsheet->getActiveSheet();
            $highestRow = $worksheet->getHighestRow(); // 总行数
            $highestColumn = $worksheet->getHighestColumn(); // 总列数
            $highestColumnIndex = Coordinate::columnIndexFromString($highestColumn); // e.g. 5

            $lines = $highestRow - 1;
            if ($lines <= 0) {
                Log::error('Excel表格中没有数据');
                return res()->fail('Excel表格中没有数据');
            }
            /*if($highestColumnIndex != count($paramArr)){
                setErrLog($highestColumnIndex);
                setErrLog($paramArr);
                return return_fail(-1, '数据列数不一致');
            }*/

            $newArr = array();
            for ($row = 2; $row <= $highestRow; ++$row) {
                $data = array();
                foreach ($paramArr as $key=>$item) {
                    //$data[$item] = $worksheet->getCellByColumnAndRow($key + 1, $row)->getValue();
                    $value = $worksheet->getCell(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($key + 1) . $row)->getValue();
                    $data[$item] = trim($value);
                }
                $newArr[] = $data;
            }
            return res()->success($newArr,'读取成功');
        }catch (\Exception $ex) {
            Log::error($ex->getMessage());
            return res()->fail('读取失败');
        }
    }
}