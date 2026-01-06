<?php
require_once '../../includes/auth.php';
checkPermission(['admin', 'manager', 'staff', 'finance', 'repair', 'sales', 'audit']);

$auth = new Auth();
$user = $auth->getCurrentUser();
$conn = getDBConnection();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>仪表板 - 95分搬砖ERP系统</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-datepicker@1.9.0/dist/css/bootstrap-datepicker.min.css">
    <style>
        :root {
            --primary: #667eea;
            --secondary: #764ba2;
            --success: #10b981;
            --info: #3b82f6;
            --warning: #f59e0b;
            --danger: #ef4444;
        }
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .sidebar {
            background: linear-gradient(180deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            min-height: 100vh;
            position: fixed;
            width: 250px;
            box-shadow: 2px 0 10px rgba(0,0,0,0.1);
        }
        .main-content {
            margin-left: 250px;
            padding: 20px;
        }
        .navbar {
            background: white;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        .logo {
            padding: 20px;
            text-align: center;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        .logo h4 {
            margin: 0;
            font-weight: 600;
        }
        .nav-item {
            margin: 5px 15px;
        }
        .nav-link {
            color: rgba(255,255,255,0.8);
            border-radius: 8px;
            padding: 10px 15px;
            transition: all 0.3s;
        }
        .nav-link:hover, .nav-link.active {
            background: rgba(255,255,255,0.1);
            color: white;
        }
        .nav-link i {
            width: 20px;
            margin-right: 10px;
        }
        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            border-left: 4px solid var(--primary);
            transition: transform 0.3s;
        }
        .stat-card:hover {
            transform: translateY(-5px);
        }
        .stat-card i {
            font-size: 2rem;
            opacity: 0.7;
        }
        .stat-number {
            font-size: 1.8rem;
            font-weight: 600;
            margin: 10px 0;
        }
        .stat-title {
            color: #666;
            font-size: 0.9rem;
        }
        .card-success { border-left-color: var(--success); }
        .card-info { border-left-color: var(--info); }
        .card-warning { border-left-color: var(--warning); }
        .card-danger { border-left-color: var(--danger); }
        .table-hover tbody tr:hover {
            background-color: rgba(102, 126, 234, 0.05);
        }
        .badge {
            padding: 6px 12px;
            font-weight: 500;
        }
        .notification-badge {
            position: absolute;
            top: -5px;
            right: -5px;
            font-size: 0.7rem;
        }
    </style>
</head>
<body>
    <div class="sidebar">
        <div class="logo">
            <h4><i class="bi bi-box-seam"></i> 95分ERP</h4>
            <small class="text-white-50">搬砖项目管理系统</small>
        </div>
        
        <ul class="nav flex-column mt-4">
            <li class="nav-item">
                <a class="nav-link active" href="index.php">
                    <i class="bi bi-speedometer2"></i> 仪表板
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="../purchase/list.php">
                    <i class="bi bi-cart-plus"></i> 采购管理
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="../audit/todo.php">
                    <i class="bi bi-clipboard-check"></i> 审核任务
                    <?php
                    // 获取待审核任务数量
                    $pending_count = 0;
                    if (in_array($_SESSION['role'], ['audit', 'admin', 'manager'])) {
                        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM purchase_items WHERE status LIKE 'audit_%'");
                        $stmt->execute();
                        $result = $stmt->get_result();
                        $pending_count = $result->fetch_assoc()['count'];
                    }
                    if ($pending_count > 0): ?>
                        <span class="badge bg-danger notification-badge"><?php echo $pending_count; ?></span>
                    <?php endif; ?>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="../repair/list.php">
                    <i class="bi bi-tools"></i> 修复管理
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="../sales/list.php">
                    <i class="bi bi-currency-dollar"></i> 销售管理
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="../finance/records.php">
                    <i class="bi bi-cash-stack"></i> 财务管理
                </a>
            </li>
            <?php if ($_SESSION['role'] === 'admin'): ?>
            <li class="nav-item">
                <a class="nav-link" href="../admin/users.php">
                    <i class="bi bi-people"></i> 用户管理
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" href="../admin/settings.php">
                    <i class="bi bi-gear"></i> 系统设置
                </a>
            </li>
            <?php endif; ?>
            <li class="nav-item mt-4">
                <a class="nav-link text-warning" href="../../includes/logout.php">
                    <i class="bi bi-box-arrow-right"></i> 退出登录
                </a>
            </li>
        </ul>
    </div>

    <div class="main-content">
        <!-- 导航栏 -->
        <nav class="navbar navbar-expand-lg navbar-light rounded">
            <div class="container-fluid">
                <span class="navbar-brand">欢迎回来，<?php echo htmlspecialchars($user['realname']); ?>！</span>
                <div class="d-flex align-items-center">
                    <div class="dropdown me-3">
                        <a href="#" class="d-flex align-items-center text-decoration-none dropdown-toggle" 
                           id="notificationsDropdown" data-bs-toggle="dropdown">
                            <i class="bi bi-bell fs-5"></i>
                            <?php
                            $stmt = $conn->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0");
                            $stmt->bind_param("i", $user['id']);
                            $stmt->execute();
                            $unread = $stmt->get_result()->fetch_assoc()['count'];
                            if ($unread > 0): ?>
                                <span class="badge bg-danger ms-1"><?php echo $unread; ?></span>
                            <?php endif; ?>
                        </a>
                        <div class="dropdown-menu dropdown-menu-end" style="width: 300px;">
                            <h6 class="dropdown-header">通知中心</h6>
                            <?php
                            $stmt = $conn->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 5");
                            $stmt->bind_param("i", $user['id']);
                            $stmt->execute();
                            $notifications = $stmt->get_result();
                            ?>
                            <?php while ($note = $notifications->fetch_assoc()): ?>
                                <a class="dropdown-item <?php echo $note['is_read'] ? '' : 'fw-bold'; ?>" 
                                   href="<?php echo $note['link'] ?: '#'; ?>">
                                    <div class="small">
                                        <span class="badge bg-<?php echo $note['type']; ?> me-1">
                                            <?php echo strtoupper($note['type']); ?>
                                        </span>
                                        <?php echo htmlspecialchars($note['title']); ?>
                                    </div>
                                    <small class="text-muted"><?php echo date('m-d H:i', strtotime($note['created_at'])); ?></small>
                                </a>
                            <?php endwhile; ?>
                            <div class="dropdown-divider"></div>
                            <a class="dropdown-item text-center" href="../notifications.php">
                                查看所有通知
                            </a>
                        </div>
                    </div>
                    
                    <div class="dropdown">
                        <a href="#" class="d-flex align-items-center text-decoration-none dropdown-toggle" 
                           id="userDropdown" data-bs-toggle="dropdown">
                            <div class="bg-primary rounded-circle d-flex align-items-center justify-content-center" 
                                 style="width: 40px; height: 40px;">
                                <span class="text-white"><?php echo strtoupper(substr($user['realname'], 0, 1)); ?></span>
                            </div>
                            <span class="ms-2"><?php echo htmlspecialchars($user['realname']); ?></span>
                        </a>
                        <div class="dropdown-menu dropdown-menu-end">
                            <div class="dropdown-header">
                                <h6><?php echo htmlspecialchars($user['realname']); ?></h6>
                                <small class="text-muted"><?php echo htmlspecialchars($user['department'] . ' - ' . $user['position']); ?></small>
                            </div>
                            <div class="dropdown-divider"></div>
                            <a class="dropdown-item" href="../profile.php">
                                <i class="bi bi-person me-2"></i>个人资料
                            </a>
                            <a class="dropdown-item" href="../../includes/logout.php">
                                <i class="bi bi-box-arrow-right me-2"></i>退出登录
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </nav>

        <!-- 统计卡片 -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="stat-card">
                    <i class="bi bi-cart-plus text-primary"></i>
                    <div class="stat-number">
                        <?php
                        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM purchase_items WHERE status = 'pending'");
                        $stmt->execute();
                        $count = $stmt->get_result()->fetch_assoc()['count'];
                        echo $count;
                        ?>
                    </div>
                    <div class="stat-title">待采购项目</div>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="stat-card card-warning">
                    <i class="bi bi-clipboard-check text-warning"></i>
                    <div class="stat-number">
                        <?php
                        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM purchase_items WHERE status LIKE 'audit_%'");
                        $stmt->execute();
                        $count = $stmt->get_result()->fetch_assoc()['count'];
                        echo $count;
                        ?>
                    </div>
                    <div class="stat-title">待审核项目</div>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="stat-card card-info">
                    <i class="bi bi-tools text-info"></i>
                    <div class="stat-number">
                        <?php
                        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM repair_records WHERE repair_status IN ('待修复','修复中')");
                        $stmt->execute();
                        $count = $stmt->get_result()->fetch_assoc()['count'];
                        echo $count;
                        ?>
                    </div>
                    <div class="stat-title">待修复项目</div>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="stat-card card-success">
                    <i class="bi bi-currency-dollar text-success"></i>
                    <div class="stat-number">
                        <?php
                        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM sales_records WHERE sales_status = '已售出' AND DATE(sale_date) = CURDATE()");
                        $stmt->execute();
                        $count = $stmt->get_result()->fetch_assoc()['count'];
                        echo $count;
                        ?>
                    </div>
                    <div class="stat-title">今日销售</div>
                </div>
            </div>
        </div>

        <!-- 近期项目和待办事项 -->
        <div class="row">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="bi bi-list-task me-2"></i>最近项目</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>项目编号</th>
                                        <th>商品名称</th>
                                        <th>当前状态</th>
                                        <th>更新时间</th>
                                        <th>操作</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $stmt = $conn->prepare("
                                        SELECT pi.*, u.realname as creator 
                                        FROM purchase_items pi 
                                        LEFT JOIN users u ON pi.created_by = u.id 
                                        ORDER BY pi.updated_at DESC 
                                        LIMIT 10
                                    ");
                                    $stmt->execute();
                                    $items = $stmt->get_result();
                                    
                                    while ($item = $items->fetch_assoc()):
                                        $status_badge = '';
                                        switch ($item['status']) {
                                            case 'pending': $status_badge = 'bg-secondary'; break;
                                            case 'approved': $status_badge = 'bg-success'; break;
                                            case 'rejected': $status_badge = 'bg-danger'; break;
                                            case 'audit_1': 
                                            case 'audit_2': 
                                            case 'audit_3': 
                                            case 'audit_4': 
                                            case 'audit_5': 
                                                $status_badge = 'bg-warning'; break;
                                            case 'repairing': $status_badge = 'bg-info'; break;
                                            case 'selling': $status_badge = 'bg-primary'; break;
                                            default: $status_badge = 'bg-light text-dark';
                                        }
                                    ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($item['item_code']); ?></strong></td>
                                        <td><?php echo htmlspecialchars(mb_substr($item['item_name'], 0, 20) . '...'); ?></td>
                                        <td><span class="badge <?php echo $status_badge; ?>"><?php echo htmlspecialchars($item['current_step']); ?></span></td>
                                        <td><?php echo date('m-d H:i', strtotime($item['updated_at'])); ?></td>
                                        <td>
                                            <a href="../purchase/detail.php?id=<?php echo $item['id']; ?>" 
                                               class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-eye"></i>
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-4">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="bi bi-clock me-2"></i>待办事项</h5>
                    </div>
                    <div class="card-body">
                        <ul class="list-group list-group-flush">
                            <?php
                            // 根据用户角色获取待办事项
                            $todo_items = [];
                            $role = $_SESSION['role'];
                            
                            if ($role === 'audit' || $role === 'admin' || $role === 'manager') {
                                $stmt = $conn->prepare("
                                    SELECT * FROM purchase_items 
                                    WHERE status LIKE 'audit_%' 
                                    ORDER BY updated_at DESC 
                                    LIMIT 5
                                ");
                                $stmt->execute();
                                $todo_items = $stmt->get_result();
                            }
                            
                            if ($todo_items && $todo_items->num_rows > 0):
                                while ($item = $todo_items->fetch_assoc()):
                            ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                <div>
                                    <small class="text-muted"><?php echo htmlspecialchars($item['item_code']); ?></small><br>
                                    <?php echo htmlspecialchars(mb_substr($item['item_name'], 0, 15) . '...'); ?>
                                </div>
                                <a href="../audit/review.php?id=<?php echo $item['id']; ?>" 
                                   class="btn btn-sm btn-warning">
                                    <i class="bi bi-pencil-square"></i>
                                </a>
                            </li>
                            <?php 
                                endwhile;
                            else:
                            ?>
                            <li class="list-group-item text-center text-muted">
                                <i class="bi bi-check-circle fs-4"></i><br>
                                暂无待办事项
                            </li>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>
                
                <!-- 快速操作 -->
                <div class="card mt-4">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="bi bi-lightning me-2"></i>快速操作</h5>
                    </div>
                    <div class="card-body">
                        <div class="d-grid gap-2">
                            <a href="../purchase/create.php" class="btn btn-primary">
                                <i class="bi bi-plus-circle me-2"></i>新建采购项目
                            </a>
                            <?php if ($role === 'audit' || $role === 'admin'): ?>
                            <a href="../audit/todo.php" class="btn btn-warning">
                                <i class="bi bi-clipboard-check me-2"></i>处理审核任务
                            </a>
                            <?php endif; ?>
                            <?php if ($role === 'repair' || $role === 'admin'): ?>
                            <a href="../repair/list.php" class="btn btn-info">
                                <i class="bi bi-tools me-2"></i>进入修复中心
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap-datepicker@1.9.0/dist/js/bootstrap-datepicker.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap-datepicker@1.9.0/dist/locales/bootstrap-datepicker.zh-CN.min.js"></script>
    <script>
        // 更新实时时间
        function updateTime() {
            const now = new Date();
            document.getElementById('currentTime').textContent = 
                now.getFullYear() + '-' + 
                String(now.getMonth() + 1).padStart(2, '0') + '-' + 
                String(now.getDate()).padStart(2, '0') + ' ' + 
                String(now.getHours()).padStart(2, '0') + ':' + 
                String(now.getMinutes()).padStart(2, '0') + ':' + 
                String(now.getSeconds()).padStart(2, '0');
        }
        
        setInterval(updateTime, 1000);
        updateTime();
        
        // 自动刷新通知
        setInterval(function() {
            fetch('../../includes/check_notifications.php')
                .then(response => response.json())
                .then(data => {
                    if (data.unread > 0) {
                        document.querySelector('.notification-badge').textContent = data.unread;
                    }
                });
        }, 30000); // 每30秒检查一次
    </script>
</body>
</html>