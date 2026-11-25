<?php

namespace app\command;

use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use think\helper\Str;
use Webman\Console\Commands\MakeModelCommand;
use Webman\Console\Util;


class DbModelMake extends MakeModelCommand
{
    protected static $defaultName = 'make:model:all';
    protected static $defaultDescription = '生成数据库模型文件';

    /**
     * @return void
     */
    protected function configure()
    {
        $this->addArgument('name', InputArgument::IS_ARRAY, '数据表名称');
        $this->addOption('type', 't', InputOption::VALUE_OPTIONAL, 'Type');
        $this->addOption('connection', 'c', InputOption::VALUE_OPTIONAL, 'Select database connection. ');
        $this->addOption('all', 'a', InputOption::VALUE_NONE, '生成全部数据模型');
        $this->addOption('force', 'f', InputOption::VALUE_NONE, '强制生成');
        $this->addOption('dir', 'd', InputOption::VALUE_OPTIONAL, '生成目录', 'app/common/model');
    }

    /**
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return int
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $config = config('thinkorm');
        $table = $config['connections'][$config['default']]['database'] ?? '';

        $name = $input->getArgument('name');
        $dir = $input->getOption('dir');
        $all = $input->getOption('all');
        $force = $input->getOption('force');
        $connection = $input->getOption('connection');

        $tables = [];
        $dir = strtr($dir, '/', DIRECTORY_SEPARATOR);
        if ($all) {
            $sql = "SELECT TABLE_NAME,ENGINE,TABLE_ROWS,TABLE_COLLATION,TABLE_COMMENT FROM information_schema.TABLES WHERE table_schema = '{$table}'";
            $res = \think\facade\Db::query($sql);
            foreach ($res as $item) {
                $tables[] = $item['TABLE_NAME'];
            }
        } else {
            $tables = $name;
        }
        $rows = [];
        foreach ($tables as $ta) {
            // 是否驼峰
            if (preg_match('/^[A-Z][a-zA-Z]*([A-Z][a-z]*)*$/', $ta) || preg_match('/^[a-z]+([A-Z][a-z]*)*$/', $ta)) {
                $ta = Str::snake($ta); // 驼峰转下划线
            }

            $matches = [];
            preg_match('/^([^_]+)/', $ta, $matches);
            $prefix = $matches[1];

            // 转大驼峰
            $fileName = Str::studly($ta) . '.php';
            $file = $dir . DIRECTORY_SEPARATOR . $fileName;
            $namespace = $dir;

            if ($prefix != $ta) {
                $file = $dir . DIRECTORY_SEPARATOR . $prefix . DIRECTORY_SEPARATOR . $fileName;
                $namespace = $dir . DIRECTORY_SEPARATOR . $prefix;
            }
            $namespace = strtr($namespace, '/', '\\');

            if ($force || !file_exists($file)) {
                if ($force) {
                    $state = '<fg=red>覆盖</>';
                } else {
                    $state = '<fg=green>写入</>';
                }
                $this->createTpModel(Str::studly($ta), $namespace, base_path($file), $connection);
            } else {
                $state = '忽略';
            }
            $rows[] = [$state, $prefix, $ta, $file];
        }
        $headers = ['status', 'prefix', 'table', 'file'];

        $table = new Table($output);
        $table->setHeaders($headers);
        $table->setRows($rows);
        $table->render();
        return self::SUCCESS;
    }

    /**
     * @param $class
     * @param $namespace
     * @param $file
     * @param string|null $connection
     * @return void
     */
    protected function createTpModel($class, $namespace, $file, $connection = null)
    {
        $path = pathinfo($file, PATHINFO_DIRNAME);
        if (!is_dir($path)) {
            mkdir($path, 0777, true);
        }
        $table = Util::classToName($class);
        $table_val = 'null';
        $pk = 'id';
        $createTime = 'false'; //是否有添加时间字段
        $updateTime = 'false'; //是否有修改时间字段
        $deleteTime = 'false'; //是否有删除时间字段
        $properties = '';
        $connection = $connection ?: 'mysql';
        try {
            $prefix = config("thinkorm.connections.$connection.prefix") ?? '';
            $database = config("thinkorm.connections.$connection.database");
            $con = \think\facade\Db::connect($connection);
            if ($con->query("show tables like '{$prefix}{$table}'")) {
                $table = "{$prefix}{$table}";
                $table_val = "'$table'";
            } else if ($con->query("show tables like '{$prefix}{$table}s'")) {
                $table = "{$prefix}{$table}s";
                $table_val = "'$table'";
            }
            $tableComment = $con->query('SELECT table_comment FROM information_schema.`TABLES` WHERE table_schema = ? AND table_name = ?', [$database, $table]);
            if (!empty($tableComment)) {
                $comments = $tableComment[0]['table_comment'] ?? $tableComment[0]['TABLE_COMMENT'];
                $properties .= " * {$table} {$comments}" . PHP_EOL;
            }
            foreach ($con->query("select COLUMN_NAME,DATA_TYPE,COLUMN_KEY,COLUMN_COMMENT from INFORMATION_SCHEMA.COLUMNS where table_name = '$table' and table_schema = '$database' ORDER BY ordinal_position") as $item) {
                if ($item['COLUMN_KEY'] === 'PRI') {
                    $pk = $item['COLUMN_NAME'];
                    $item['COLUMN_COMMENT'] .= "(主键)";
                }
                if ($item['COLUMN_NAME'] === 'create_time') {
                    $createTime = "'create_time'";
                }
                if ($item['COLUMN_NAME'] === 'update_time') {
                    $updateTime = "'update_time'";
                }
                if ($item['COLUMN_NAME'] === 'del_time') {
                    $deleteTime = "'del_time'";
                }
                $type = $this->getType($item['DATA_TYPE']);
                $properties .= " * @property $type \${$item['COLUMN_NAME']} {$item['COLUMN_COMMENT']}\n";
            }
        } catch (\Throwable $e) {
            echo $e->getMessage() . PHP_EOL;
        }
        $properties = rtrim($properties) ?: ' *';
        $model_content = <<<EOF
<?php

namespace $namespace;

use app\common\model\BaseModel;

/**
$properties
 */
class $class extends BaseModel
{
    /**
     * The connection name for the model.
     * @var string|null
     */
    protected \$connection = '$connection';
    
    /**
     * The table associated with the model.
     * @var string
     */
    protected \$table = $table_val;

    /**
     * The primary key associated with the table.
     * @var string
     */
    protected \$pk = '$pk';
    
    protected \$createTime = $createTime;
    
    protected \$updateTime = $updateTime;
    
    protected \$deleteTime = $deleteTime;
    
}

EOF;
        file_put_contents($file, $model_content);
    }
}
