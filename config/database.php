<?php
// 数据库配置
define('DB_HOST', 'localhost');
define('DB_NAME', 'erp_95fen');
define('DB_USER', 'root');
define('DB_PASS', ''); // 请根据您的MySQL密码修改

// 网站配置
define('SITE_URL', 'https://kk.ycptt.fun');
define('SITE_NAME', '95分搬砖项目ERP系统');
define('TIMEZONE', 'Asia/Shanghai');

// 设置时区
date_default_timezone_set(TIMEZONE);

// 错误报告（开发环境启用，生产环境关闭）
error_reporting(E_ALL);
ini_set('display_errors', 1);

// 创建数据库连接
function getDBConnection() {
    static $conn = null;
    
    if ($conn === null) {
        try {
            $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
            
            if ($conn->connect_error) {
                die("数据库连接失败: " . $conn->connect_error);
            }
            
            $conn->set_charset("utf8mb4");
        } catch (Exception $e) {
            die("数据库连接错误: " . $e->getMessage());
        }
    }
    
    return $conn;
}

// 自动加载类
spl_autoload_register(function ($class_name) {
    $directories = [
        'includes/',
        'modules/',
        'classes/'
    ];
    
    foreach ($directories as $directory) {
        $file = __DIR__ . '/../' . $directory . $class_name . '.php';
        if (file_exists($file)) {
            require_once $file;
            return;
        }
    }
});
?>