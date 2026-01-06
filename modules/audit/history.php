<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';
checkPermission(['admin', 'manager', 'audit']);

$auth = new Auth();
$user = $auth->getCurrentUser();
$conn = getDBConnection();

// 搜索参数
$search = $_GET['search'] ?? '';
$audit_type = $_GET['audit_type'] ?? '';
$auditor = $_GET['auditor'] ?? '';
$result = $_GET['result'] ?? '';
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
    $where[] = "(pi.item_code LIKE ? OR pi.item_name LIKE ? OR al.audit_notes LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $types .= 'sss';
}

if (!empty($audit_type)) {
    $where[] = "al.audit_type = ?";
    $params[] = $audit_type;
    $types .= 's';
}

if (!empty($auditor)) {
    $where[] = "u.realname LIKE ?";
    $params[] = "%$auditor%";
    $types .= 's';
}

if (!empty($result)) {
    $where[] = "al.audit_result = ?";
    $params[] = $result;
    $types .= 's';
}

if (!empty($date_from)) {
    $where[] = "DATE(al.created_at) >= ?";
    $params[] = $date_from;
    $types .= 's';
}

if (!empty($date_to)) {
    $where[] = "DATE(al.created_at) <= ?";
    $params[] = $date_to;
    $types .= 's';
}

$where_sql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// 获取日志总数
$count_sql = "
    SELECT COUNT(*) as total 
    FROM audit_logs al
    LEFT JOIN purchase_items pi ON al.item_id = pi.id
    LEFT JOIN users u ON al.auditor_id = u.id
    $where_sql
";
$count_stmt = $conn->prepare($count_sql);
if ($params) {
    $count_stmt->bind_param($types, ...$params);
}
$count_stmt->execute();
$total = $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total / $limit);

// 获取日志数据
$sql = "
    SELECT al.*, pi.item_code, pi.item_name, u.realname as auditor_name
    FROM audit_logs al
    LEFT JOIN purchase_items pi ON al.item_id = pi.id
    LEFT JOIN users u ON al.auditor_id = u.id
    $where_sql
    ORDER BY al.created_at DESC
    LIMIT ? OFFSET ?
";

// 添加分页参数
$params[] = $limit;
$params[] = $offset;
$types .= 'ii';

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$audit_logs = $stmt->get_result();

// 获取审核类型用于筛选
$audit_types_stmt = $conn->prepare("
    SELECT DISTINCT audit_type 
    FROM audit_logs 
    ORDER BY audit_type
");
$audit_types_stmt->execute();
$audit_types = $audit_types_stmt->get_result();

// 获取审核结果用于筛选
$audit_results_stmt = $conn->prepare("
    SELECT DISTINCT audit_result 
    FROM audit_logs 
    ORDER BY audit_result
");
$audit_results_stmt->execute();
$audit_results = $audit_results_stmt->get_result();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>审核历史 - 95分搬砖ERP系统</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <style>
        body {
            background-color: #f8f9fa;
        }
        .main-content {
            padding: 20px;
        }
        .audit-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
        }
        .audit-item {
            border-left: 4px solid #dee2e6;
            padding-left: 15px;
            margin-bottom: 15px;
            transition: all 0.3s;
        }
        .audit-item:hover {
            background-color: #f8f9fa;
        }
        .audit-item.passed { border-left-color: #10b981; }
        .audit-item.rejected { border-left-color: #ef4444; }
        .audit-item.pending { border-left-color: #f59e0b; }
        .audit-type {
            font-weight: 500;
            color: #495057;
        }
        .audit-result {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 0.85rem;
        }
        .result-passed { background-color: #d1fae5; color: #047857; }
        .result-rejected { background-color: #fee2e2; color: #b91c1c; }
        .result-pending { background-color: #fef3c7; color: #92400e; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../includes/header.php'; ?>
    
    <div class="main-content">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="/index.php">首页</a></li>
                <li class="breadcrumb-item"><a href="todo.php">审核管理</a></li>
                <li class="breadcrumb-item active">审核历史</li>
            </ol>
        </nav>
        
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="bi bi-clock-history me-2"></i>审核历史记录</h2>
            <span class="badge bg-info">总共 <?php echo $total; ?> 条记录</span>
        </div>
        
        <!-- 搜索表单 -->
        <div class="audit-card mb-4">
            <form method="GET" action="">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">关键词搜索</label>
                        <input type="text" class="form-control" name="search" 
                               value="<?php echo htmlspecialchars($search); ?>" 
                               placeholder="项目编号、名称或备注...">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">审核类型</label>
                        <select class="form-select" name="audit_type">
                            <option value="">全部类型</option>
                            <?php while ($type = $audit_types->fetch_assoc()): ?>
                            <option value="<?php echo htmlspecialchars($type['audit_type']); ?>" 
                                <?php echo $audit_type === $type['audit_type'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($type['audit_type']); ?>
                            </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">审核结果</label>
                        <select class="form-select" name="result">
                            <option value="">全部结果</option>
                            <?php while ($result_type = $audit_results->fetch_assoc()): ?>
                            <option value="<?php echo htmlspecialchars($result_type['audit_result']); ?>" 
                                <?php echo $result === $result_type['audit_result'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($result_type['audit_result']); ?>
                            </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">审核人员</label>
                        <input type="text" class="form-control" name="auditor" 
                               value="<?php echo htmlspecialchars($auditor); ?>" 
                               placeholder="审核人员姓名">
                    </div>
                    <div class="col-md-3 d-flex align-items-end">
                        <div class="d-grid gap-2 w-100">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-search me-1"></i>搜索
                            </button>
                        </div>
                    </div>
                </div>
                
                <div class="row g-3 mt-2">
                    <div class="col-md-3">
                        <label class="form-label">开始日期</label>
                        <input type="date" class="form-control" name="date_from" 
                               value="<?php echo htmlspecialchars($date_from); ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">结束日期</label>
                        <input type="date" class="form-control" name="date_to" 
                               value="<?php echo htmlspecialchars($date_to); ?>">
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <div class="d-grid gap-2 w-100">
                            <a href="history.php" class="btn btn-secondary">
                                <i class="bi bi-arrow-clockwise me-1"></i>重置筛选
                            </a>
                        </div>
                    </div>
                </div>
            </form>
        </div>
        
        <!-- 审核历史列表 -->
        <div class="audit-card">
            <?php if ($audit_logs->num_rows > 0): ?>
                <div class="audit-list">
                    <?php while ($log = $audit_logs->fetch_assoc()): 
                        $item_class = '';
                        $result_class = '';
                        
                        if ($log['audit_result'] === '通过') {
                            $item_class = 'passed';
                            $result_class = 'result-passed';
                        } elseif ($log['audit_result'] === '不通过') {
                            $item_class = 'rejected';
                            $result_class = 'result-rejected';
                        } else {
                            $item_class = 'pending';
                            $result_class = 'result-pending';
                        }
                    ?>
                    <div class="audit-item <?php echo $item_class; ?>">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <div>
                                <h5 class="mb-1">
                                    <span class="audit-type"><?php echo htmlspecialchars($log['audit_type']); ?></span>
                                    <span class="audit-result <?php echo $result_class; ?>">
                                        <?php echo htmlspecialchars($log['audit_result']); ?>
                                    </span>
                                </h5>
                                <p class="mb-1">
                                    <strong><?php echo htmlspecialchars($log['item_code']); ?></strong> - 
                                    <?php echo htmlspecialchars(mb_substr($log['item_name'], 0, 40)); ?>
                                </p>
                                <small class="text-muted">
                                    <?php if ($log['auditor_name']): ?>
                                        审核人：<?php echo htmlspecialchars($log['auditor_name']); ?> · 
                                    <?php endif; ?>
                                    时间：<?php echo date('Y-m-d H:i', strtotime($log['created_at'])); ?>
                                </small>
                            </div>
                            <div>
                                <a href="../purchase/detail.php?id=<?php echo $log['item_id']; ?>" 
                                   class="btn btn-sm btn-outline-primary">
                                    <i class="bi bi-eye"></i> 查看项目
                                </a>
                            </div>
                        </div>
                        
                        <?php if ($log['audit_notes']): ?>
                            <div class="audit-notes mt-2">
                                <div class="card bg-light">
                                    <div class="card-body py-2">
                                        <small><?php echo nl2br(htmlspecialchars($log['audit_notes'])); ?></small>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php endwhile; ?>
                </div>
                
                <!-- 分页 -->
                <?php if ($total_pages > 1): ?>
                <nav aria-label="审核历史分页" class="mt-4">
                    <ul class="pagination justify-content-center">
                        <?php if ($page > 1): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?php echo $page-1; ?>&search=<?php echo urlencode($search); ?>&audit_type=<?php echo urlencode($audit_type); ?>&auditor=<?php echo urlencode($auditor); ?>&result=<?php echo urlencode($result); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>">
                                    <i class="bi bi-chevron-left"></i>
                                </a>
                            </li>
                        <?php endif; ?>
                        
                        <?php 
                        $start_page = max(1, $page - 2);
                        $end_page = min($total_pages, $page + 2);
                        
                        if ($start_page > 1) {
                            echo '<li class="page-item"><a class="page-link" href="?page=1&search=' . urlencode($search) . '&audit_type=' . urlencode($audit_type) . '&auditor=' . urlencode($auditor) . '&result=' . urlencode($result) . '&date_from=' . urlencode($date_from) . '&date_to=' . urlencode($date_to) . '">1</a></li>';
                            if ($start_page > 2) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                        }
                        
                        for ($i = $start_page; $i <= $end_page; $i++): ?>
                            <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&audit_type=<?php echo urlencode($audit_type); ?>&auditor=<?php echo urlencode($auditor); ?>&result=<?php echo urlencode($result); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>">
                                    <?php echo $i; ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                        
                        if ($end_page < $total_pages) {
                            if ($end_page < $total_pages - 1) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                            echo '<li class="page-item"><a class="page-link" href="?page=' . $total_pages . '&search=' . urlencode($search) . '&audit_type=' . urlencode($audit_type) . '&auditor=' . urlencode($auditor) . '&result=' . urlencode($result) . '&date_from=' . urlencode($date_from) . '&date_to=' . urlencode($date_to) . '">' . $total_pages . '</a></li>';
                        }
                        
                        if ($page < $total_pages): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?php echo $page+1; ?>&search=<?php echo urlencode($search); ?>&audit_type=<?php echo urlencode($audit_type); ?>&auditor=<?php echo urlencode($auditor); ?>&result=<?php echo urlencode($result); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>">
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
                    <h5 class="mt-3">暂无审核历史记录</h5>
                    <p class="text-muted">系统还没有产生任何审核记录</p>
                </div>
            <?php endif; ?>
        </div>
        
        <!-- 统计信息 -->
        <div class="row mt-4">
            <div class="col-md-6">
                <div class="audit-card">
                    <h5 class="mb-3"><i class="bi bi-bar-chart me-2"></i>审核统计</h5>
                    
                    <?php
                    // 审核统计
                    $stats_stmt = $conn->prepare("
                        SELECT 
                            COUNT(*) as total,
                            SUM(CASE WHEN audit_result = '通过' THEN 1 ELSE 0 END) as passed,
                            SUM(CASE WHEN audit_result = '不通过' THEN 1 ELSE 0 END) as rejected,
                            SUM(CASE WHEN audit_result = '重新审核' THEN 1 ELSE 0 END) as reaudit
                        FROM audit_logs
                        WHERE DATE(created_at) = CURDATE()
                    ");
                    $stats_stmt->execute();
                    $today_stats = $stats_stmt->get_result()->fetch_assoc();
                    
                    $passed_rate = $today_stats['total'] > 0 ? round(($today_stats['passed'] / $today_stats['total']) * 100, 1) : 0;
                    ?>
                    
                    <div class="row">
                        <div class="col-md-3 text-center">
                            <h3 class="text-primary"><?php echo $today_stats['total']; ?></h3>
                            <small class="text-muted">今日审核</small>
                        </div>
                        <div class="col-md-3 text-center">
                            <h3 class="text-success"><?php echo $today_stats['passed']; ?></h3>
                            <small class="text-muted">通过</small>
                        </div>
                        <div class="col-md-3 text-center">
                            <h3 class="text-danger"><?php echo $today_stats['rejected']; ?></h3>
                            <small class="text-muted">不通过</small>
                        </div>
                        <div class="col-md-3 text-center">
                            <h3 class="text-warning"><?php echo $today_stats