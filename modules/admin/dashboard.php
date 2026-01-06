<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';
checkPermission(['admin']);

$auth = new Auth();
$user = $auth->getCurrentUser();
$conn = getDBConnection();

// 获取统计数据
$stats = [];
$queries = [
    'total_users' => "SELECT COUNT(*) as count FROM users",
    'total_items' => "SELECT COUNT(*) as count FROM purchase_items",
    'pending_audits' => "SELECT COUNT(*) as count FROM purchase_items WHERE status LIKE 'audit_%'",
    'sold_items' => "SELECT COUNT(*) as count FROM purchase_items WHERE status = 'sold'",
    'today_logs' => "SELECT COUNT(*) as count FROM system_logs WHERE DATE(created_at) = CURDATE()",
    'unread_notifications' => "SELECT COUNT(*) as count FROM notifications WHERE is_read = 0",
    'total_profit' => "
        SELECT COALESCE(SUM(
            CASE WHEN fr.record_type = '销售收入' THEN fr.amount 
                 WHEN fr.record_type IN ('采购支出', '修复支出') THEN -fr.amount 
                 ELSE 0 END
        ), 0) as profit
        FROM financial_records fr
        WHERE fr.payment_status = '已支付'
    ",
    'monthly_sales' => "
        SELECT COUNT(*) as count, COALESCE(SUM(sr.sale_price), 0) as total
        FROM sales_records sr
        WHERE sr.sales_status = '已售出' 
        AND MONTH(sr.sale_date) = MONTH(CURRENT_DATE())
        AND YEAR(sr.sale_date) = YEAR(CURRENT_DATE())
    "
];

foreach ($queries as $key => $sql) {
    $result = $conn->query($sql);
    if ($result) {
        $row = $result->fetch_assoc();
        $stats[$key] = $row['count'] ?? $row['profit'] ?? $row['total'] ?? 0;
    } else {
        $stats[$key] = 0;
    }
}

// 获取最近活动
$activity_stmt = $conn->prepare("
    SELECT sl.*, u.username, u.realname
    FROM system_logs sl
    LEFT JOIN users u ON sl.user_id = u.id
    ORDER BY sl.created_at DESC
    LIMIT 10
");
$activity_stmt->execute();
$activities = $activity_stmt->get_result();

// 获取系统性能信息
$performance = [
    'php_version' => PHP_VERSION,
    'mysql_version' => $conn->server_info,
    'server_time' => date('Y-m-d H:i:s'),
    'timezone' => date_default_timezone_get(),
    'memory_usage' => round(memory_get_usage(true) / 1024 / 1024, 2) . ' MB',
    'upload_max' => ini_get('upload_max_filesize'),
    'post_max' => ini_get('post_max_size')
];
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>管理员仪表板 - 95分搬砖ERP系统</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <style>
        body {
            background-color: #f8f9fa;
        }
        .main-content {
            padding: 20px;
        }
        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
            transition: transform 0.3s;
        }
        .stat-card:hover {
            transform: translateY(-5px);
        }
        .stat-icon {
            font-size: 2.5rem;
            margin-bottom: 10px;
        }
        .stat-number {
            font-size: 2rem;
            font-weight: bold;
            margin: 10px 0;
        }
        .stat-title {
            color: #6c757d;
            font-size: 0.9rem;
        }
        .card-primary { border-left: 4px solid #3b82f6; }
        .card-success { border-left: 4px solid #10b981; }
        .card-warning { border-left: 4px solid #f59e0b; }
        .card-danger { border-left: 4px solid #ef4444; }
        .card-info { border-left: 4px solid #06b6d4; }
        .card-purple { border-left: 4px solid #8b5cf6; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../includes/header.php'; ?>
    
    <div class="main-content">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="/index.php">首页</a></li>
                <li class="breadcrumb-item active">管理员仪表板</li>
            </ol>
        </nav>
        
        <h2 class="mb-4"><i class="bi bi-speedometer2 me-2"></i>管理员控制台</h2>
        
        <!-- 统计卡片 -->
        <div class="row mb-4">
            <div class="col-xl-3 col-md-6">
                <div class="stat-card card-primary">
                    <div class="stat-icon text-primary">
                        <i class="bi bi-people"></i>
                    </div>
                    <div class="stat-number"><?php echo $stats['total_users']; ?></div>
                    <div class="stat-title">总用户数</div>
                </div>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="stat-card card-success">
                    <div class="stat-icon text-success">
                        <i class="bi bi-box"></i>
                    </div>
                    <div class="stat-number"><?php echo $stats['total_items']; ?></div>
                    <div class="stat-title">总项目数</div>
                </div>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="stat-card card-warning">
                    <div class="stat-icon text-warning">
                        <i class="bi bi-hourglass-split"></i>
                    </div>
                    <div class="stat-number"><?php echo $stats['pending_audits']; ?></div>
                    <div class="stat-title">待审核项目</div>
                </div>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="stat-card card-info">
                    <div class="stat-icon text-info">
                        <i class="bi bi-cash-coin"></i>
                    </div>
                    <div class="stat-number"><?php echo $stats['sold_items']; ?></div>
                    <div class="stat-title">已售出项目</div>
                </div>
            </div>
        </div>
        
        <div class="row mb-4">
            <div class="col-xl-3 col-md-6">
                <div class="stat-card card-purple">
                    <div class="stat-icon text-purple">
                        <i class="bi bi-graph-up"></i>
                    </div>
                    <div class="stat-number">¥<?php echo number_format($stats['total_profit'], 2); ?></div>
                    <div class="stat-title">总利润</div>
                </div>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="stat-card card-success">
                    <div class="stat-icon text-success">
                        <i class="bi bi-calendar-month"></i>
                    </div>
                    <div class="stat-number">¥<?php echo number_format($stats['monthly_sales'], 2); ?></div>
                    <div class="stat-title">本月销售额</div>
                </div>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="stat-card card-warning">
                    <div class="stat-icon text-warning">
                        <i class="bi bi-bell"></i>
                    </div>
                    <div class="stat-number"><?php echo $stats['unread_notifications']; ?></div>
                    <div class="stat-title">未读通知</div>
                </div>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="stat-card card-danger">
                    <div class="stat-icon text-danger">
                        <i class="bi bi-journal-text"></i>
                    </div>
                    <div class="stat-number"><?php echo $stats['today_logs']; ?></div>
                    <div class="stat-title">今日日志</div>
                </div>
            </div>
        </div>
        
        <div class="row">
            <!-- 系统活动 -->
            <div class="col-xl-8">
                <div class="stat-card">
                    <h4 class="mb-4"><i class="bi bi-activity me-2"></i>系统活动</h4>
                    
                    <?php if ($activities->num_rows > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>时间</th>
                                        <th>用户</th>
                                        <th>操作</th>
                                        <th>详情</th>
                                        <th>IP地址</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($activity = $activities->fetch_assoc()): ?>
                                    <tr>
                                        <td>
                                            <small><?php echo date('H:i:s', strtotime($activity['created_at'])); ?></small>
                                        </td>
                                        <td>
                                            <small>
                                                <?php if ($activity['user_id']): ?>
                                                    <?php echo htmlspecialchars($activity['realname'] ?? $activity['username'] ?? '用户#' . $activity['user_id']); ?>
                                                <?php else: ?>
                                                    <span class="text-muted">系统</span>
                                                <?php endif; ?>
                                            </small>
                                        </td>
                                        <td>
                                            <span class="badge bg-primary"><?php echo htmlspecialchars($activity['action']); ?></span>
                                        </td>
                                        <td>
                                            <small class="text-muted"><?php echo htmlspecialchars(mb_substr($activity['details'] ?? '', 0, 50)); ?></small>
                                        </td>
                                        <td>
                                            <small class="text-muted"><?php echo htmlspecialchars($activity['ip_address']); ?></small>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p class="text-muted text-center py-3">暂无系统活动记录</p>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- 系统信息与快捷操作 -->
            <div class="col-xl-4">
                <!-- 系统状态 -->
                <div class="stat-card mb-4">
                    <h4 class="mb-4"><i class="bi bi-heart-pulse me-2"></i>系统状态</h4>
                    
                    <div class="list-group list-group-flush">
                        <?php foreach ($performance as $key => $value): ?>
                            <div class="list-group-item d-flex justify-content-between align-items-center">
                                <span><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $key))); ?></span>
                                <span class="badge bg-info"><?php echo htmlspecialchars($value); ?></span>
                            </div>
                        <?php endforeach; ?>
                        
                        <div class="list-group-item d-flex justify-content-between align-items-center">
                            <span>数据库连接</span>
                            <span class="badge bg-success">正常</span>
                        </div>
                        
                        <div class="list-group-item d-flex justify-content-between align-items-center">
                            <span>会话状态</span>
                            <span class="badge bg-success">活跃</span>
                        </div>
                    </div>
                </div>
                
                <!-- 快捷操作 -->
                <div class="stat-card">
                    <h4 class="mb-4"><i class="bi bi-lightning me-2"></i>快捷操作</h4>
                    
                    <div class="d-grid gap-2">
                        <a href="users.php" class="btn btn-primary">
                            <i class="bi bi-people me-1"></i>用户管理
                        </a>
                        <a href="logs.php" class="btn btn-info">
                            <i class="bi bi-journal-text me-1"></i>查看日志
                        </a>
                        <a href="settings.php" class="btn btn-secondary">
                            <i class="bi bi-gear me-1"></i>系统设置
                        </a>
                        <a href="../dashboard/index.php" class="btn btn-warning">
                            <i class="bi bi-speedometer2 me-1"></i>返回仪表板
                        </a>
                        <button class="btn btn-danger" onclick="clearCache()">
                            <i class="bi bi-trash me-1"></i>清除缓存
                        </button>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- 月度销售统计 -->
        <div class="row mt-4">
            <div class="col-12">
                <div class="stat-card">
                    <h4 class="mb-4"><i class="bi bi-bar-chart me-2"></i>月度销售统计</h4>
                    
                    <?php
                    // 获取最近6个月的销售数据
                    $sales_stmt = $conn->prepare("
                        SELECT 
                            DATE_FORMAT(sr.sale_date, '%Y-%m') as month,
                            COUNT(*) as count,
                            COALESCE(SUM(sr.sale_price), 0) as total
                        FROM sales_records sr
                        WHERE sr.sales_status = '已售出'
                        AND sr.sale_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                        GROUP BY DATE_FORMAT(sr.sale_date, '%Y-%m')
                        ORDER BY month DESC
                    ");
                    $sales_stmt->execute();
                    $monthly_sales = $sales_stmt->get_result();
                    ?>
                    
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>月份</th>
                                    <th>销售数量</th>
                                    <th>销售总额</th>
                                    <th>平均单价</th>
                                    <th>趋势</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $previous_total = 0;
                                while ($row = $monthly_sales->fetch_assoc()): 
                                    $avg_price = $row['count'] > 0 ? $row['total'] / $row['count'] : 0;
                                    $trend = '';
                                    $trend_class = '';
                                    if ($previous_total > 0) {
                                        $change = (($row['total'] - $previous_total) / $previous_total) * 100;
                                        if ($change > 10) {
                                            $trend = '↑' . round($change, 1) . '%';
                                            $trend_class = 'text-success';
                                        } elseif ($change < -10) {
                                            $trend = '↓' . round(abs($change), 1) . '%';
                                            $trend_class = 'text-danger';
                                        } else {
                                            $trend = '→' . round($change, 1) . '%';
                                            $trend_class = 'text-warning';
                                        }
                                    }
                                    $previous_total = $row['total'];
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($row['month']); ?></td>
                                    <td><?php echo $row['count']; ?></td>
                                    <td class="text-success fw-bold">¥<?php echo number_format($row['total'], 2); ?></td>
                                    <td>¥<?php echo number_format($avg_price, 2); ?></td>
                                    <td class="<?php echo $trend_class; ?>"><?php echo $trend; ?></td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        function clearCache() {
            if (confirm('确定要清除系统缓存吗？这不会影响您的数据。')) {
                fetch('../includes/ajax/clear_cache.php')
                    .then(response => response.json())
                    .then(data => {
                        alert(data.message);
                        if (data.success) {
                            location.reload();
                        }
                    });
            }
        }
    </script>
    
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</body>
</html>