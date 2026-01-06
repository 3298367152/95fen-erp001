<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';
checkPermission(['admin']);

$auth = new Auth();
$user = $auth->getCurrentUser();
$conn = getDBConnection();

// 搜索参数
$search = $_GET['search'] ?? '';
$action_type = $_GET['action_type'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

// 构建查询条件
$where = [];
$params = [];
$types = '';

if (!empty($search)) {
    $where[] = "(sl.action LIKE ? OR sl.details LIKE ? OR u.username LIKE ? OR u.realname LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $types .= 'ssss';
}

if (!empty($action_type)) {
    $where[] = "sl.action LIKE ?";
    $params[] = "$action_type%";
    $types .= 's';
}

if (!empty($date_from)) {
    $where[] = "DATE(sl.created_at) >= ?";
    $params[] = $date_from;
    $types .= 's';
}

if (!empty($date_to)) {
    $where[] = "DATE(sl.created_at) <= ?";
    $params[] = $date_to;
    $types .= 's';
}

$where_sql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// 获取日志总数
$count_sql = "SELECT COUNT(*) as total FROM system_logs sl LEFT JOIN users u ON sl.user_id = u.id $where_sql";
$count_stmt = $conn->prepare($count_sql);
if ($params) {
    $count_stmt->bind_param($types, ...$params);
}
$count_stmt->execute();
$total = $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total / $limit);

// 获取日志数据
$sql = "
    SELECT sl.*, u.username, u.realname
    FROM system_logs sl
    LEFT JOIN users u ON sl.user_id = u.id
    $where_sql
    ORDER BY sl.created_at DESC
    LIMIT ? OFFSET ?
";

// 添加分页参数
$params[] = $limit;
$params[] = $offset;
$types .= 'ii';

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$logs = $stmt->get_result();

// 获取不同的操作类型用于筛选
$action_types_stmt = $conn->prepare("
    SELECT DISTINCT SUBSTRING_INDEX(action, ' ', 1) as action_type
    FROM system_logs 
    ORDER BY action_type
");
$action_types_stmt->execute();
$action_types = $action_types_stmt->get_result();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>系统日志 - 95分搬砖ERP系统</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <style>
        body {
            background-color: #f8f9fa;
        }
        .main-content {
            padding: 20px;
        }
        .logs-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
        }
        .log-item {
            border-left: 4px solid #dee2e6;
            padding-left: 15px;
            margin-bottom: 15px;
            transition: all 0.3s;
        }
        .log-item:hover {
            border-left-color: #3b82f6;
            background-color: #f8f9fa;
        }
        .log-item.info { border-left-color: #3b82f6; }
        .log-item.success { border-left-color: #10b981; }
        .log-item.warning { border-left-color: #f59e0b; }
        .log-item.danger { border-left-color: #ef4444; }
        .log-time {
            font-size: 0.8rem;
            color: #6c757d;
        }
        .log-user {
            font-weight: 500;
            color: #495057;
        }
        .log-action {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 0.85rem;
            margin-right: 5px;
        }
        .action-login { background-color: #dbeafe; color: #1d4ed8; }
        .action-create { background-color: #dcfce7; color: #047857; }
        .action-update { background-color: #fef3c7; color: #92400e; }
        .action-delete { background-color: #fee2e2; color: #b91c1c; }
        .action-audit { background-color: #e0e7ff; color: #3730a3; }
        .action-finance { background-color: #f0f9ff; color: #0369a1; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../includes/header.php'; ?>
    
    <div class="main-content">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="/index.php">首页</a></li>
                <li class="breadcrumb-item"><a href="dashboard.php">管理员</a></li>
                <li class="breadcrumb-item active">系统日志</li>
            </ol>
        </nav>
        
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="bi bi-journal-text me-2"></i>系统日志</h2>
            <div>
                <span class="badge bg-info me-2">总共 <?php echo $total; ?> 条记录</span>
                <button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#clearLogsModal">
                    <i class="bi bi-trash me-1"></i>清空日志
                </button>
            </div>
        </div>
        
        <!-- 搜索表单 -->
        <div class="logs-card mb-4">
            <form method="GET" action="">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">关键词搜索</label>
                        <input type="text" class="form-control" name="search" 
                               value="<?php echo htmlspecialchars($search); ?>" 
                               placeholder="搜索操作、详情或用户...">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">操作类型</label>
                        <select class="form-select" name="action_type">
                            <option value="">全部类型</option>
                            <?php while ($type = $action_types->fetch_assoc()): ?>
                            <option value="<?php echo htmlspecialchars($type['action_type']); ?>" 
                                <?php echo $action_type === $type['action_type'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($type['action_type']); ?>
                            </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">开始日期</label>
                        <input type="date" class="form-control" name="date_from" 
                               value="<?php echo htmlspecialchars($date_from); ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">结束日期</label>
                        <input type="date" class="form-control" name="date_to" 
                               value="<?php echo htmlspecialchars($date_to); ?>">
                    </div>
                    <div class="col-md-1 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-search"></i>
                        </button>
                    </div>
                </div>
            </form>
        </div>
        
        <!-- 日志列表 -->
        <div class="logs-card">
            <?php if ($logs->num_rows > 0): ?>
                <div class="log-list">
                    <?php while ($log = $logs->fetch_assoc()): 
                        // 确定日志类型
                        $log_class = 'info';
                        $action_class = 'action-info';
                        
                        if (strpos($log['action'], '登录') !== false) {
                            $action_class = 'action-login';
                        } elseif (strpos($log['action'], '创建') !== false) {
                            $action_class = 'action-create';
                        } elseif (strpos($log['action'], '更新') !== false || strpos($log['action'], '修改') !== false) {
                            $action_class = 'action-update';
                        } elseif (strpos($log['action'], '删除') !== false || strpos($log['action'], '清空') !== false) {
                            $action_class = 'action-delete';
                            $log_class = 'danger';
                        } elseif (strpos($log['action'], '审核') !== false) {
                            $action_class = 'action-audit';
                        } elseif (strpos($log['action'], '财务') !== false || strpos($log['action'], '支付') !== false) {
                            $action_class = 'action-finance';
                        }
                    ?>
                    <div class="log-item <?php echo $log_class; ?>">
                        <div class="d-flex justify-content-between align-items-start mb-1">
                            <div>
                                <span class="log-action <?php echo $action_class; ?>">
                                    <?php echo htmlspecialchars($log['action']); ?>
                                </span>
                                <?php if ($log['user_id']): ?>
                                    <span class="log-user">
                                        <?php echo htmlspecialchars($log['realname'] ?? $log['username'] ?? '用户#' . $log['user_id']); ?>
                                    </span>
                                <?php else: ?>
                                    <span class="log-user text-muted">系统</span>
                                <?php endif; ?>
                            </div>
                            <div class="log-time">
                                <?php echo date('Y-m-d H:i:s', strtotime($log['created_at'])); ?>
                            </div>
                        </div>
                        
                        <?php if ($log['details']): ?>
                            <div class="log-details mt-2">
                                <small class="text-muted"><?php echo htmlspecialchars($log['details']); ?></small>
                            </div>
                        <?php endif; ?>
                        
                        <div class="log-meta mt-2">
                            <small class="text-muted">
                                IP: <?php echo htmlspecialchars($log['ip_address']); ?>
                            </small>
                        </div>
                    </div>
                    <?php endwhile; ?>
                </div>
                
                <!-- 分页 -->
                <?php if ($total_pages > 1): ?>
                <nav aria-label="日志分页" class="mt-4">
                    <ul class="pagination justify-content-center">
                        <?php if ($page > 1): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?php echo $page-1; ?>&search=<?php echo urlencode($search); ?>&action_type=<?php echo urlencode($action_type); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>">
                                    <i class="bi bi-chevron-left"></i>
                                </a>
                            </li>
                        <?php endif; ?>
                        
                        <?php 
                        $start_page = max(1, $page - 2);
                        $end_page = min($total_pages, $page + 2);
                        
                        if ($start_page > 1) {
                            echo '<li class="page-item"><a class="page-link" href="?page=1&search=' . urlencode($search) . '&action_type=' . urlencode($action_type) . '&date_from=' . urlencode($date_from) . '&date_to=' . urlencode($date_to) . '">1</a></li>';
                            if ($start_page > 2) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                        }
                        
                        for ($i = $start_page; $i <= $end_page; $i++): ?>
                            <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&action_type=<?php echo urlencode($action_type); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>">
                                    <?php echo $i; ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                        
                        if ($end_page < $total_pages) {
                            if ($end_page < $total_pages - 1) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                            echo '<li class="page-item"><a class="page-link" href="?page=' . $total_pages . '&search=' . urlencode($search) . '&action_type=' . urlencode($action_type) . '&date_from=' . urlencode($date_from) . '&date_to=' . urlencode($date_to) . '">' . $total_pages . '</a></li>';
                        }
                        
                        if ($page < $total_pages): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?php echo $page+1; ?>&search=<?php echo urlencode($search); ?>&action_type=<?php echo urlencode($action_type); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>">
                                    <i class="bi bi-chevron-right"></i>
                                </a>
                            </li>
                        <?php endif; ?>
                    </ul>
                </nav>
                <?php endif; ?>
                
            <?php else: ?>
                <div class="text-center py-5">
                    <i class="bi bi-journal-x fs-1 text-secondary"></i>
                    <h5 class="mt-3">暂无系统日志</h5>
                    <p class="text-muted">系统还没有产生任何日志记录</p>
                </div>
            <?php endif; ?>
        </div>
        
        <!-- 统计信息 -->
        <div class="row">
            <div class="col-md-6">
                <div class="logs-card">
                    <h5 class="mb-3"><i class="bi bi-bar-chart me-2"></i>日志统计</h5>
                    
                    <?php
                    // 今日日志统计
                    $today_stmt = $conn->prepare("
                        SELECT 
                            COUNT(*) as total,
                            SUM(CASE WHEN user_id IS NULL THEN 1 ELSE 0 END) as system_logs,
                            COUNT(DISTINCT user_id) as active_users
                        FROM system_logs
                        WHERE DATE(created_at) = CURDATE()
                    ");
                    $today_stmt->execute();
                    $today_stats = $today_stmt->get_result()->fetch_assoc();
                    ?>
                    
                    <div class="row">
                        <div class="col-md-4 text-center">
                            <h3 class="text-primary"><?php echo $today_stats['total']; ?></h3>
                            <small class="text-muted">今日日志</small>
                        </div>
                        <div class="col-md-4 text-center">
                            <h3 class="text-success"><?php echo $today_stats['active_users']; ?></h3>
                            <small class="text-muted">活跃用户</small>
                        </div>
                        <div class="col-md-4 text-center">
                            <h3 class="text-info"><?php echo $today_stats['system_logs']; ?></h3>
                            <small class="text-muted">系统日志</small>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6">
                <div class="logs-card">
                    <h5 class="mb-3"><i class="bi bi-clock-history me-2"></i>操作频率</h5>
                    
                    <?php
                    // 最常见操作
                    $common_stmt = $conn->prepare("
                        SELECT action, COUNT(*) as count
                        FROM system_logs
                        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                        GROUP BY action
                        ORDER BY count DESC
                        LIMIT 5
                    ");
                    $common_stmt->execute();
                    $common_actions = $common_stmt->get_result();
                    ?>
                    
                    <div class="list-group list-group-flush">
                        <?php while ($action = $common_actions->fetch_assoc()): ?>
                        <div class="list-group-item d-flex justify-content-between align-items-center">
                            <span><?php echo htmlspecialchars($action['action']); ?></span>
                            <span class="badge bg-primary rounded-pill"><?php echo $action['count']; ?></span>
                        </div>
                        <?php endwhile; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- 清空日志模态框 -->
    <div class="modal fade" id="clearLogsModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">清空系统日志</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i>
                        <strong>警告：</strong>此操作将永久删除所有系统日志记录，无法恢复！
                    </div>
                    <p>请确认您真的需要清空所有日志。</p>
                    <p>建议先备份重要日志后再执行此操作。</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                    <button type="button" class="btn btn-danger" onclick="clearAllLogs()">确认清空</button>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        function clearAllLogs() {
            if (confirm('确定要永久删除所有系统日志吗？此操作不可撤销！')) {
                fetch('../includes/ajax/clear_logs.php')
                    .then(response => response.json())
                    .then(data => {
                        alert(data.message);
                        if (data.success) {
                            location.reload();
                        }
                    });
            }
        }
        
        // 自动设置日期范围
        document.addEventListener('DOMContentLoaded', function() {
            const today = new Date().toISOString().split('T')[0];
            const oneWeekAgo = new Date();
            oneWeekAgo.setDate(oneWeekAgo.getDate() - 7);
            const oneWeekAgoStr = oneWeekAgo.toISOString().split('T')[0];
            
            // 如果日期字段为空，设置默认值
            const dateFrom = document.querySelector('input[name="date_from"]');
            const dateTo = document.querySelector('input[name="date_to"]');
            
            if (dateFrom && !dateFrom.value) {
                dateFrom.value = oneWeekAgoStr;
            }
            if (dateTo && !dateTo.value) {
                dateTo.value = today;
            }
        });
    </script>
    
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</body>
</html>