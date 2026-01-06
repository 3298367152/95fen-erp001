<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';
checkPermission(['admin', 'repair']);

$auth = new Auth();
$user = $auth->getCurrentUser();
$conn = getDBConnection();

// 获取修复记录ID
$repair_id = $_GET['id'] ?? 0;
if (!$repair_id) {
    header('Location: list.php');
    exit();
}

// 查询修复记录详情
$stmt = $conn->prepare("
    SELECT rr.*, pi.item_code, pi.item_name, pi.item_type, u.realname as repair_person
    FROM repair_records rr
    JOIN purchase_items pi ON rr.item_id = pi.id
    LEFT JOIN users u ON rr.repair_staff = u.id
    WHERE rr.id = ?
");
$stmt->bind_param("i", $repair_id);
$stmt->execute();
$repair = $stmt->get_result()->fetch_assoc();

if (!$repair) {
    header('Location: list.php');
    exit();
}

// 查询项目信息
$item_stmt = $conn->prepare("SELECT * FROM purchase_items WHERE id = ?");
$item_stmt->bind_param("i", $repair['item_id']);
$item_stmt->execute();
$item = $item_stmt->get_result()->fetch_assoc();

// 查询该项目的所有修复记录
$all_repairs_stmt = $conn->prepare("
    SELECT * FROM repair_records 
    WHERE item_id = ? 
    ORDER BY created_at DESC
");
$all_repairs_stmt->bind_param("i", $repair['item_id']);
$all_repairs_stmt->execute();
$all_repairs = $all_repairs_stmt->get_result();

// 处理修复更新
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_repair'])) {
    $repair_description = $_POST['repair_description'] ?? '';
    $repair_cost = $_POST['repair_cost'] ?? 0;
    $repair_status = $_POST['repair_status'] ?? '';
    
    if (empty($repair_description)) {
        $error = "修复描述不能为空";
    } else {
        try {
            $update_stmt = $conn->prepare("
                UPDATE repair_records 
                SET repair_description = ?, repair_cost = ?, repair_status = ?, 
                    repair_end = CASE WHEN ? = '修复完成' THEN NOW() ELSE repair_end END 
                WHERE id = ?
            ");
            $update_stmt->bind_param("sdssi", $repair_description, $repair_cost, $repair_status, $repair_status, $repair_id);
            
            if ($update_stmt->execute()) {
                // 如果修复完成，更新项目状态
                if ($repair_status === '修复完成') {
                    $item_stmt = $conn->prepare("
                        UPDATE purchase_items 
                        SET status = 'repaired', current_step = '维修前质检', updated_at = NOW() 
                        WHERE id = ?
                    ");
                    $item_stmt->bind_param("i", $repair['item_id']);
                    $item_stmt->execute();
                    
                    // 记录财务支出
                    if ($repair_cost > 0) {
                        $finance_stmt = $conn->prepare("
                            INSERT INTO financial_records (item_id, record_type, amount, payment_method, payment_status, notes, created_by)
                            VALUES (?, '修复支出', ?, '材料/人工费', '已支付', '修复费用', ?)
                        ");
                        $finance_stmt->bind_param("idi", $repair['item_id'], $repair_cost, $user['id']);
                        $finance_stmt->execute();
                    }
                }
                
                $success = "修复记录更新成功！";
                $auth->logAction($user['id'], '更新修复记录', "更新修复记录 {$repair_id}");
                
                // 刷新页面
                header("Location: detail.php?id={$repair_id}&success=" . urlencode($success));
                exit();
            }
        } catch (Exception $e) {
            $error = "更新失败：" . $e->getMessage();
        }
    }
}

$success = $_GET['success'] ?? '';
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>修复详情 - 95分搬砖ERP系统</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <style>
        body {
            background-color: #f8f9fa;
        }
        .main-content {
            padding: 20px;
        }
        .repair-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
        }
        .status-badge {
            font-size: 0.9rem;
            padding: 5px 10px;
        }
        .timeline {
            position: relative;
            padding-left: 30px;
        }
        .timeline::before {
            content: '';
            position: absolute;
            left: 15px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: #dee2e6;
        }
        .timeline-item {
            position: relative;
            margin-bottom: 20px;
        }
        .timeline-item::before {
            content: '';
            position: absolute;
            left: -23px;
            top: 5px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: #3b82f6;
            border: 2px solid white;
        }
        .timeline-item.completed::before {
            background: #10b981;
        }
        .timeline-item.failed::before {
            background: #ef4444;
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../includes/header.php'; ?>
    
    <div class="main-content">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="/index.php">首页</a></li>
                <li class="breadcrumb-item"><a href="list.php">修复管理</a></li>
                <li class="breadcrumb-item active">修复详情</li>
            </ol>
        </nav>
        
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="bi bi-tools me-2"></i>修复记录详情</h2>
            <div>
                <a href="list.php" class="btn btn-outline-secondary me-2">
                    <i class="bi bi-arrow-left me-1"></i>返回列表
                </a>
                <a href="../purchase/detail.php?id=<?php echo $item['id']; ?>" class="btn btn-outline-primary">
                    <i class="bi bi-eye me-1"></i>查看项目
                </a>
            </div>
        </div>
        
        <?php if (isset($error)): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        
        <div class="row">
            <!-- 修复详情 -->
            <div class="col-md-8">
                <div class="repair-card">
                    <h4 class="mb-4"><i class="bi bi-info-circle me-2"></i>修复详情</h4>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <table class="table table-borderless">
                                <tr>
                                    <th width="40%">修复单号：</th>
                                    <td><strong>#<?php echo str_pad($repair['id'], 6, '0', STR_PAD_LEFT); ?></strong></td>
                                </tr>
                                <tr>
                                    <th>项目编号：</th>
                                    <td><?php echo htmlspecialchars($repair['item_code']); ?></td>
                                </tr>
                                <tr>
                                    <th>商品名称：</th>
                                    <td><?php echo htmlspecialchars($repair['item_name']); ?></td>
                                </tr>
                                <tr>
                                    <th>商品类型：</th>
                                    <td><?php echo htmlspecialchars($repair['item_type']); ?></td>
                                </tr>
                            </table>
                        </div>
                        <div class="col-md-6">
                            <table class="table table-borderless">
                                <tr>
                                    <th width="40%">修复状态：</th>
                                    <td>
                                        <?php
                                        $status_badge = '';
                                        switch ($repair['repair_status']) {
                                            case '待修复': $status_badge = 'bg-secondary'; break;
                                            case '修复中': $status_badge = 'bg-warning'; break;
                                            case '修复完成': $status_badge = 'bg-success'; break;
                                            case '质检不通过': $status_badge = 'bg-danger'; break;
                                            default: $status_badge = 'bg-light text-dark';
                                        }
                                        ?>
                                        <span class="badge status-badge <?php echo $status_badge; ?>">
                                            <?php echo htmlspecialchars($repair['repair_status']); ?>
                                        </span>
                                    </td>
                                </tr>
                                <tr>
                                    <th>修复人员：</th>
                                    <td><?php echo htmlspecialchars($repair['repair_person'] ?? '未知'); ?></td>
                                </tr>
                                <tr>
                                    <th>修复成本：</th>
                                    <td class="text-danger fw-bold">¥<?php echo number_format($repair['repair_cost'], 2); ?></td>
                                </tr>
                                <tr>
                                    <th>创建时间：</th>
                                    <td><?php echo date('Y-m-d H:i', strtotime($repair['created_at'])); ?></td>
                                </tr>
                            </table>
                        </div>
                    </div>
                    
                    <!-- 修复描述 -->
                    <div class="mt-4">
                        <h5>修复描述</h5>
                        <div class="card bg-light">
                            <div class="card-body">
                                <?php echo nl2br(htmlspecialchars($repair['repair_description'])); ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- 修复更新表单 -->
                <?php if ($repair['repair_status'] !== '修复完成'): ?>
                    <div class="repair-card">
                        <h4 class="mb-4"><i class="bi bi-pencil-square me-2"></i>更新修复状态</h4>
                        
                        <form method="POST" action="">
                            <input type="hidden" name="update_repair" value="1">
                            
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">修复状态</label>
                                    <select class="form-select" name="repair_status">
                                        <option value="修复中" <?php echo $repair['repair_status'] === '修复中' ? 'selected' : ''; ?>>修复中</option>
                                        <option value="修复完成" <?php echo $repair['repair_status'] === '修复完成' ? 'selected' : ''; ?>>修复完成</option>
                                        <option value="质检不通过" <?php echo $repair['repair_status'] === '质检不通过' ? 'selected' : ''; ?>>质检不通过</option>
                                    </select>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">修复成本</label>
                                    <div class="input-group">
                                        <span class="input-group-text">¥</span>
                                        <input type="number" class="form-control" name="repair_cost" 
                                               step="0.01" min="0" value="<?php echo $repair['repair_cost']; ?>">
                                    </div>
                                </div>
                                
                                <div class="col-12 mb-3">
                                    <label class="form-label">修复描述更新</label>
                                    <textarea class="form-control" name="repair_description" rows="4" required><?php echo htmlspecialchars($repair['repair_description']); ?></textarea>
                                </div>
                                
                                <div class="col-12">
                                    <div class="d-grid">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="bi bi-check-circle me-1"></i>更新修复记录
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- 侧边栏 -->
            <div class="col-md-4">
                <!-- 修复时间线 -->
                <div class="repair-card mb-4">
                    <h4 class="mb-4"><i class="bi bi-clock-history me-2"></i>修复时间线</h4>
                    
                    <div class="timeline">
                        <div class="timeline-item">
                            <div class="card">
                                <div class="card-body">
                                    <h6>修复开始</h6>
                                    <p class="mb-1 text-muted"><?php echo date('Y-m-d H:i', strtotime($repair['created_at'])); ?></p>
                                    <small>修复人员：<?php echo htmlspecialchars($repair['repair_person'] ?? '系统'); ?></small>
                                </div>
                            </div>
                        </div>
                        
                        <?php if ($repair['repair_start']): ?>
                        <div class="timeline-item">
                            <div class="card">
                                <div class="card-body">
                                    <h6>实际开始</h6>
                                    <p class="mb-1 text-muted"><?php echo date('Y-m-d H:i', strtotime($repair['repair_start'])); ?></p>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($repair['repair_end']): ?>
                        <div class="timeline-item completed">
                            <div class="card">
                                <div class="card-body">
                                    <h6>修复完成</h6>
                                    <p class="mb-1 text-muted"><?php echo date('Y-m-d H:i', strtotime($repair['repair_end'])); ?></p>
                                    <small>耗时：<?php 
                                        $start = strtotime($repair['repair_start'] ?? $repair['created_at']);
                                        $end = strtotime($repair['repair_end']);
                                        $hours = round(($end - $start) / 3600, 1);
                                        echo $hours . '小时';
                                    ?></small>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- 所有修复记录 -->
                <div class="repair-card mb-4">
                    <h4 class="mb-4"><i class="bi bi-list-check me-2"></i>所有修复记录</h4>
                    
                    <?php if ($all_repairs->num_rows > 0): ?>
                        <div class="list-group list-group-flush">
                            <?php while ($record = $all_repairs->fetch_assoc()): 
                                $record_status_badge = '';
                                switch ($record['repair_status']) {
                                    case '待修复': $record_status_badge = 'bg-secondary'; break;
                                    case '修复中': $record_status_badge = 'bg-warning'; break;
                                    case '修复完成': $record_status_badge = 'bg-success'; break;
                                    case '质检不通过': $record_status_badge = 'bg-danger'; break;
                                }
                            ?>
                            <a href="detail.php?id=<?php echo $record['id']; ?>" 
                               class="list-group-item list-group-item-action <?php echo $record['id'] == $repair_id ? 'active' : ''; ?>">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="mb-1">修复记录 #<?php echo $record['id']; ?></h6>
                                        <small class="text-muted"><?php echo date('m-d H:i', strtotime($record['created_at'])); ?></small>
                                    </div>
                                    <div>
                                        <span class="badge <?php echo $record_status_badge; ?>">
                                            <?php echo htmlspecialchars($record['repair_status']); ?>
                                        </span>
                                        <?php if ($record['repair_cost'] > 0): ?>
                                            <small class="d-block text-end">¥<?php echo number_format($record['repair_cost'], 2); ?></small>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </a>
                            <?php endwhile; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-muted text-center py-3">暂无其他修复记录</p>
                    <?php endif; ?>
                </div>
                
                <!-- 项目成本 -->
                <div class="repair-card">
                    <h4 class="mb-4"><i class="bi bi-calculator me-2"></i>项目成本</h4>
                    
                    <?php
                    // 计算总成本
                    $cost_stmt = $conn->prepare("
                        SELECT 
                            COALESCE(pi.negotiated_price, pi.expected_price) as purchase_cost,
                            COALESCE(SUM(rr.repair_cost), 0) as repair_cost
                        FROM purchase_items pi
                        LEFT JOIN repair_records rr ON pi.id = rr.item_id
                        WHERE pi.id = ?
                        GROUP BY pi.id
                    ");
                    $cost_stmt->bind_param("i", $repair['item_id']);
                    $cost_stmt->execute();
                    $cost_result = $cost_stmt->get_result()->fetch_assoc();
                    
                    $purchase_cost = $cost_result['purchase_cost'] ?? 0;
                    $total_repair_cost = $cost_result['repair_cost'] ?? 0;
                    $total_cost = $purchase_cost + $total_repair_cost;
                    ?>
                    
                    <div class="mb-3">
                        <p class="mb-1">采购成本：</p>
                        <h5 class="text-danger">¥<?php echo number_format($purchase_cost, 2); ?></h5>
                    </div>
                    
                    <div class="mb-3">
                        <p class="mb-1">累计修复成本：</p>
                        <h5 class="text-danger">¥<?php echo number_format($total_repair_cost, 2); ?></h5>
                        <small class="text-muted">包含当前修复成本：¥<?php echo number_format($repair['repair_cost'], 2); ?></small>
                    </div>
                    
                    <hr>
                    
                    <div class="mb-3">
                        <p class="mb-1">总成本：</p>
                        <h5 class="text-danger fw-bold">¥<?php echo number_format($total_cost, 2); ?></h5>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</body>
</html>