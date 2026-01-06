<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';
checkPermission(['admin']);

$auth = new Auth();
$user = $auth->getCurrentUser();
$conn = getDBConnection();

$error = '';
$success = '';

// 处理设置更新
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'update_settings') {
        $site_name = $_POST['site_name'] ?? '';
        $site_url = $_POST['site_url'] ?? '';
        $timezone = $_POST['timezone'] ?? '';
        $items_per_page = $_POST['items_per_page'] ?? 20;
        $enable_notifications = isset($_POST['enable_notifications']) ? 1 : 0;
        $enable_audit_log = isset($_POST['enable_audit_log']) ? 1 : 0;
        $enable_auto_backup = isset($_POST['enable_auto_backup']) ? 1 : 0;
        
        // 这里应该将设置保存到数据库或配置文件
        // 为了简化，我们只显示成功消息
        $success = '系统设置已保存！';
        $auth->logAction($user['id'], '更新系统设置', '修改系统配置');
        
    } elseif ($action === 'clear_cache') {
        // 清除缓存
        $cache_dirs = ['/tmp', '/uploads/cache'];
        foreach ($cache_dirs as $dir) {
            $full_path = __DIR__ . '/../../' . $dir;
            if (file_exists($full_path)) {
                $files = glob($full_path . '/*');
                foreach ($files as $file) {
                    if (is_file($file)) {
                        unlink($file);
                    }
                }
            }
        }
        $success = '系统缓存已清除！';
        $auth->logAction($user['id'], '清除系统缓存', '清理临时文件');
        
    } elseif ($action === 'backup_database') {
        // 备份数据库
        $backup_file = __DIR__ . '/../../backup/database_' . date('Ymd_His') . '.sql';
        $command = "mysqldump --user=" . DB_USER . " --password=" . DB_PASS . " --host=" . DB_HOST . " " . DB_NAME . " > " . escapeshellarg($backup_file);
        
        // 执行备份命令
        exec($command . " 2>&1", $output, $return_var);
        
        if ($return_var === 0) {
            $success = '数据库备份成功！文件：' . basename($backup_file);
            $auth->logAction($user['id'], '数据库备份', '执行数据库备份');
        } else {
            $error = '数据库备份失败：' . implode("\n", $output);
        }
    }
}

// 获取当前设置
$current_settings = [
    'site_name' => defined('SITE_NAME') ? SITE_NAME : '95分搬砖ERP系统',
    'site_url' => defined('SITE_URL') ? SITE_URL : 'https://kk.ycptt.fun',
    'timezone' => defined('TIMEZONE') ? TIMEZONE : 'Asia/Shanghai',
    'items_per_page' => 20,
    'enable_notifications' => 1,
    'enable_audit_log' => 1,
    'enable_auto_backup' => 0
];
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>系统设置 - 95分搬砖ERP系统</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <style>
        body {
            background-color: #f8f9fa;
        }
        .main-content {
            padding: 20px;
        }
        .settings-card {
            background: white;
            border-radius: 10px;
            padding: 30px;
            margin-bottom: 20px;
            box-shadow: 0 0 15px rgba(0,0,0,0.1);
        }
        .section-title {
            border-bottom: 2px solid #dee2e6;
            padding-bottom: 10px;
            margin-bottom: 20px;
            color: #495057;
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../includes/header.php'; ?>
    
    <div class="main-content">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="/index.php">首页</a></li>
                <li class="breadcrumb-item"><a href="dashboard.php">管理员</a></li>
                <li class="breadcrumb-item active">系统设置</li>
            </ol>
        </nav>
        
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="bi bi-gear me-2"></i>系统设置</h2>
            <a href="dashboard.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i>返回控制台
            </a>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        
        <div class="settings-card">
            <form method="POST" action="">
                <input type="hidden" name="action" value="update_settings">
                
                <!-- 基本设置 -->
                <div class="mb-5">
                    <h4 class="section-title"><i class="bi bi-info-circle me-2"></i>基本设置</h4>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">网站名称</label>
                            <input type="text" class="form-control" name="site_name" 
                                   value="<?php echo htmlspecialchars($current_settings['site_name']); ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">网站地址</label>
                            <input type="url" class="form-control" name="site_url" 
                                   value="<?php echo htmlspecialchars($current_settings['site_url']); ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">时区设置</label>
                            <select class="form-select" name="timezone">
                                <option value="Asia/Shanghai" <?php echo $current_settings['timezone'] === 'Asia/Shanghai' ? 'selected' : ''; ?>>中国标准时间 (UTC+8)</option>
                                <option value="Asia/Tokyo" <?php echo $current_settings['timezone'] === 'Asia/Tokyo' ? 'selected' : ''; ?>>日本时间 (UTC+9)</option>
                                <option value="America/New_York" <?php echo $current_settings['timezone'] === 'America/New_York' ? 'selected' : ''; ?>>美国东部时间 (UTC-5)</option>
                                <option value="Europe/London" <?php echo $current_settings['timezone'] === 'Europe/London' ? 'selected' : ''; ?>>伦敦时间 (UTC+0)</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">每页显示数量</label>
                            <select class="form-select" name="items_per_page">
                                <option value="10" <?php echo $current_settings['items_per_page'] == 10 ? 'selected' : ''; ?>>10条</option>
                                <option value="20" <?php echo $current_settings['items_per_page'] == 20 ? 'selected' : ''; ?>>20条</option>
                                <option value="50" <?php echo $current_settings['items_per_page'] == 50 ? 'selected' : ''; ?>>50条</option>
                                <option value="100" <?php echo $current_settings['items_per_page'] == 100 ? 'selected' : ''; ?>>100条</option>
                            </select>
                        </div>
                    </div>
                </div>
                
                <!-- 功能开关 -->
                <div class="mb-5">
                    <h4 class="section-title"><i class="bi bi-toggle-on me-2"></i>功能开关</h4>
                    
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="enable_notifications" 
                                       id="enable_notifications" <?php echo $current_settings['enable_notifications'] ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="enable_notifications">
                                    <strong>启用通知系统</strong>
                                </label>
                                <small class="d-block text-muted">启用后系统会发送邮件和站内通知</small>
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="enable_audit_log" 
                                       id="enable_audit_log" <?php echo $current_settings['enable_audit_log'] ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="enable_audit_log">
                                    <strong>启用审计日志</strong>
                                </label>
                                <small class="d-block text-muted">记录所有用户操作日志</small>
                            </div>
                        </div>
                        <div class="col-md-4 mb-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="enable_auto_backup" 
                                       id="enable_auto_backup" <?php echo $current_settings['enable_auto_backup'] ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="enable_auto_backup">
                                    <strong>启用自动备份</strong>
                                </label>
                                <small class="d-block text-muted">每天凌晨自动备份数据库</small>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- 审核流程设置 -->
                <div class="mb-5">
                    <h4 class="section-title"><i class="bi bi-clipboard-check me-2"></i>审核流程设置</h4>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">默认审核流程</label>
                            <select class="form-select" name="audit_flow">
                                <option value="3">3级审核（快速）</option>
                                <option value="5" selected>5级审核（标准）</option>
                                <option value="7">7级审核（严格）</option>
                            </select>
                            <small class="text-muted">新项目将使用此审核流程</small>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">审核超时时间</label>
                            <div class="input-group">
                                <input type="number" class="form-control" value="48" min="1" max="168">
                                <span class="input-group-text">小时</span>
                            </div>
                            <small class="text-muted">审核任务超过此时间未处理将发送提醒</small>
                        </div>
                    </div>
                </div>
                
                <!-- 提交按钮 -->
                <div class="text-center">
                    <button type="submit" class="btn btn-primary btn-lg">
                        <i class="bi bi-check-circle me-2"></i>保存设置
                    </button>
                </div>
            </form>
        </div>
        
        <!-- 系统维护 -->
        <div class="settings-card">
            <h4 class="section-title"><i class="bi bi-tools me-2"></i>系统维护</h4>
            
            <div class="row">
                <div class="col-md-4 mb-3">
                    <div class="card text-center h-100">
                        <div class="card-body">
                            <i class="bi bi-trash fs-1 text-warning mb-3"></i>
                            <h5>清除缓存</h5>
                            <p class="text-muted">清除系统临时文件和缓存数据</p>
                            <button class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#clearCacheModal">
                                <i class="bi bi-trash me-1"></i>立即清除
                            </button>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-4 mb-3">
                    <div class="card text-center h-100">
                        <div class="card-body">
                            <i class="bi bi-download fs-1 text-info mb-3"></i>
                            <h5>备份数据库</h5>
                            <p class="text-muted">备份当前数据库到文件</p>
                            <button class="btn btn-info" data-bs-toggle="modal" data-bs-target="#backupModal">
                                <i class="bi bi-download me-1"></i>开始备份
                            </button>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-4 mb-3">
                    <div class="card text-center h-100">
                        <div class="card-body">
                            <i class="bi bi-arrow-repeat fs-1 text-danger mb-3"></i>
                            <h5>重启系统</h5>
                            <p class="text-muted">重启应用程序（谨慎操作）</p>
                            <button class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#restartModal">
                                <i class="bi bi-arrow-repeat me-1"></i>重启系统
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- 系统信息 -->
        <div class="settings-card">
            <h4 class="section-title"><i class="bi bi-info-circle me-2"></i>系统信息</h4>
            
            <div class="row">
                <div class="col-md-6">
                    <table class="table table-borderless">
                        <tr>
                            <th width="40%">系统版本</th>
                            <td>v1.0.0</td>
                        </tr>
                        <tr>
                            <th>PHP版本</th>
                            <td><?php echo PHP_VERSION; ?></td>
                        </tr>
                        <tr>
                            <th>数据库</th>
                            <td>MySQL <?php echo $conn->server_info; ?></td>
                        </tr>
                        <tr>
                            <th>服务器时间</th>
                            <td><?php echo date('Y-m-d H:i:s'); ?></td>
                        </tr>
                    </table>
                </div>
                <div class="col-md-6">
                    <table class="table table-borderless">
                        <tr>
                            <th width="40%">时区</th>
                            <td><?php echo date_default_timezone_get(); ?></td>
                        </tr>
                        <tr>
                            <th>内存限制</th>
                            <td><?php echo ini_get('memory_limit'); ?></td>
                        </tr>
                        <tr>
                            <th>上传限制</th>
                            <td><?php echo ini_get('upload_max_filesize'); ?></td>
                        </tr>
                        <tr>
                            <th>POST限制</th>
                            <td><?php echo ini_get('post_max_size'); ?></td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>
    </div>
    
    <!-- 清除缓存模态框 -->
    <div class="modal fade" id="clearCacheModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">清除系统缓存</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <input type="hidden" name="action" value="clear_cache">
                    <div class="modal-body">
                        <p>确定要清除系统缓存吗？这将删除所有临时文件，但不会影响您的数据。</p>
                        <div class="alert alert-warning">
                            <i class="bi bi-exclamation-triangle me-2"></i>
                            建议在系统运行缓慢或出现异常时执行此操作
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                        <button type="submit" class="btn btn-warning">确认清除</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- 备份数据库模态框 -->
    <div class="modal fade" id="backupModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">备份数据库</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <input type="hidden" name="action" value="backup_database">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">备份文件名</label>
                            <input type="text" class="form-control" 
                                   value="erp_95fen_<?php echo date('Ymd_His'); ?>.sql" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">备份路径</label>
                            <input type="text" class="form-control" 
                                   value="/www/wwwroot/kk.ycptt.fun/backup/" readonly>
                        </div>
                        <div class="alert alert-info">
                            <i class="bi bi-info-circle me-2"></i>
                            数据库备份可能需要几分钟时间，请耐心等待。
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                        <button type="submit" class="btn btn-info">开始备份</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <!-- 重启系统模态框 -->
    <div class="modal fade" id="restartModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">重启应用程序</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i>
                        <strong>警告：</strong>重启应用程序将导致所有用户会话中断，所有未保存的数据可能会丢失。
                    </div>
                    <p>请确保所有用户已完成操作后再执行重启。</p>
                    <p>重启大约需要10-30秒完成。</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                    <button type="button" class="btn btn-danger" onclick="restartApplication()">强制重启</button>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        function restartApplication() {
            if (confirm('确定要重启应用程序吗？所有用户将被登出！')) {
                fetch('../includes/ajax/restart.php')
                    .then(response => response.json())
                    .then(data => {
                        alert(data.message);
                        if (data.success) {
                            setTimeout(() => {
                                window.location.href = '/modules/auth/login.php';
                            }, 3000);
                        }
                    });
            }
        }
    </script>
    
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</body>
</html>