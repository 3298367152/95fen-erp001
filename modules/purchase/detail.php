<?php
require_once __DIR__ . '/../../includes/auth.php';
checkPermission(['admin', 'manager', 'staff', 'finance', 'repair', 'sales', 'audit']);

$auth = new Auth();
$user = $auth->getCurrentUser();
$conn = getDBConnection();

// 获取项目ID
$item_id = $_GET['id'] ?? 0;
if (!$item_id) {
    header('Location: list.php');
    exit();
}

// 查询项目详情
$stmt = $conn->prepare("SELECT * FROM purchase_items WHERE id = ?");
$stmt->bind_param("i", $item_id);
$stmt->execute();
$item = $stmt->get_result()->fetch_assoc();

if (!$item) {
    header('Location: list.php');
    exit();
}

// 查询审核记录
$audit_stmt = $conn->prepare("
    SELECT al.*, u.realname as auditor_name 
    FROM audit_logs al 
    LEFT JOIN users u ON al.auditor_id = u.id 
    WHERE al.item_id = ? 
    ORDER BY al.created_at DESC
");
$audit_stmt->bind_param("i", $item_id);
$audit_stmt->execute();
$audit_logs = $audit_stmt->get_result();

// 查询修复记录
$repair_stmt = $conn->prepare("SELECT * FROM repair_records WHERE item_id = ? ORDER BY created_at DESC");
$repair_stmt->bind_param("i", $item_id);
$repair_stmt->execute();
$repair_records = $repair_stmt->get_result();

// 查询销售记录
$sales_stmt = $conn->prepare("SELECT * FROM sales_records WHERE item_id = ? ORDER BY created_at DESC");
$sales_stmt->bind_param("i", $item_id);
$sales_stmt->execute();
$sales_records = $sales_stmt->get_result();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>项目详情 - 95分搬砖ERP系统</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
</head>
<body>
    <?php include __DIR__ . '/../dashboard/index.php'; ?>
    
    <script>
        // 设置采购菜单为活跃状态
        document.querySelectorAll('.nav-link').forEach(link => {
            link.classList.remove('active');
        });
        document.querySelector('a[href="../purchase/list.php"]').classList.add('active');
        
        // 更新页面标题
        document.title = "项目详情 - 95分搬砖ERP系统";
        
        // 更新主内容区域
        document.querySelector('.main-content').innerHTML = `
            <nav class="navbar navbar-expand-lg navbar-light rounded">
                <div class="container-fluid">
                    <div class="d-flex justify-content-between align-items-center w-100">
                        <span class="navbar-brand">项目详情：${<?php echo json_encode($item['item_code']); ?>}</span>
                        <div>
                            <a href="list.php" class="btn btn-outline-secondary me-2">
                                <i class="bi bi-arrow-left me-1"></i>返回列表
                            </a>
                            <?php if ($user['role'] === 'admin' || $user['role'] === 'manager'): ?>
                            <a href="edit.php?id=${<?php echo $item_id; ?>}" class="btn btn-outline-primary">
                                <i class="bi bi-pencil me-1"></i>编辑
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </nav>
            
            <?php if (isset($_GET['success'])): ?>
                <div class="alert alert-success alert-dismissible fade show">
                    <?php echo htmlspecialchars($_GET['success']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <div class="row">
                <!-- 项目基本信息 -->
                <div class="col-md-8">
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-info-circle me-2"></i>基本信息</h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6">
                                    <table class="table table-borderless">
                                        <tr>
                                            <th width="40%">项目编号：</th>
                                            <td><strong><?php echo htmlspecialchars($item['item_code']); ?></strong></td>
                                        </tr>
                                        <tr>
                                            <th>商品名称：</th>
                                            <td><?php echo htmlspecialchars($item['item_name']); ?></td>
                                        </tr>
                                        <tr>
                                            <th>商品类型：</th>
                                            <td><?php echo htmlspecialchars($item['item_type']); ?></td>
                                        </tr>
                                        <tr>
                                            <th>来源：</th>
                                            <td><?php echo htmlspecialchars($item['source'] ?? '未填写'); ?></td>
                                        </tr>
                                    </table>
                                </div>
                                <div class="col-md-6">
                                    <table class="table table-borderless">
                                        <tr>
                                            <th width="40%">预期价格：</th>
                                            <td class="text-primary fw-bold">¥<?php echo number_format($item['expected_price'] ?? 0, 2); ?></td>
                                        </tr>
                                        <tr>
                                            <th>报价：</th>
                                            <td>¥<?php echo number_format($item['offer_price'] ?? 0, 2); ?></td>
                                        </tr>
                                        <tr>
                                            <th>协商价格：</th>
                                            <td>¥<?php echo number_format($item['negotiated_price'] ?? 0, 2); ?></td>
                                        </tr>
                                        <tr>
                                            <th>当前状态：</th>
                                            <td>
                                                <?php
                                                $status_badge = '';
                                                $status_text = $item['current_step'];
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
                                                    default: $status_badge = 'bg-light text-dark';
                                                }
                                                ?>
                                                <span class="badge <?php echo $status_badge; ?>"><?php echo $status_text; ?></span>
                                            </td>
                                        </tr>
                                    </table>
                                </div>
                                <div class="col-12">
                                    <div class="card bg-light">
                                        <div class="card-body">
                                            <h6>采购备注：</h6>
                                            <p class="mb-0"><?php echo nl2br(htmlspecialchars($item['purchase_notes'] ?? '无')); ?></p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- 审核记录 -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-clipboard-check me-2"></i>审核记录</h5>
                        </div>
                        <div class="card-body">
                            <?php if ($audit_logs->num_rows > 0): ?>
                                <div class="timeline">
                                    <?php while ($log = $audit_logs->fetch_assoc()): ?>
                                        <div class="timeline-item mb-3">
                                            <div class="d-flex">
                                                <div class="timeline-icon me-3">
                                                    <?php 
                                                    $icon_class = 'bi-info-circle';
                                                    $text_class = 'text-secondary';
                                                    if ($log['audit_result'] === '通过') {
                                                        $icon_class = 'bi-check-circle-fill';
                                                        $text_class = 'text-success';
                                                    } elseif ($log['audit_result'] === '不通过') {
                                                        $icon_class = 'bi-x-circle-fill';
                                                        $text_class = 'text-danger';
                                                    }
                                                    ?>
                                                    <i class="bi <?php echo $icon_class; ?> fs-4 <?php echo $text_class; ?>"></i>
                                                </div>
                                                <div class="flex-grow-1">
                                                    <div class="d-flex justify-content-between">
                                                        <h6 class="mb-1"><?php echo htmlspecialchars($log['audit_type']); ?></h6>
                                                        <small class="text-muted"><?php echo date('Y-m-d H:i', strtotime($log['created_at'])); ?></small>
                                                    </div>
                                                    <p class="mb-1">
                                                        <span class="badge <?php echo $text_class; ?> bg-opacity-10">
                                                            <?php echo htmlspecialchars($log['audit_result']); ?>
                                                        </span>
                                                        <?php if ($log['auditor_name']): ?>
                                                            <span class="text-muted">by <?php echo htmlspecialchars($log['auditor_name']); ?></span>
                                                        <?php endif; ?>
                                                    </p>
                                                    <?php if ($log['audit_notes']): ?>
                                                        <p class="mb-0 small">备注：<?php echo htmlspecialchars($log['audit_notes']); ?></p>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endwhile; ?>
                                </div>
                            <?php else: ?>
                                <p class="text-muted text-center py-3">暂无审核记录</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <!-- 侧边栏 -->
                <div class="col-md-4">
                    <!-- 快速操作 -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-lightning me-2"></i>快速操作</h5>
                        </div>
                        <div class="card-body">
                            <div class="d-grid gap-2">
                                <?php if (in_array($item['status'], ['audit_1', 'audit_2', 'audit_3', 'audit_4', 'audit_5']) && 
                                          in_array($user['role'], ['audit', 'admin', 'manager'])): ?>
                                <a href="../audit/review.php?id=<?php echo $item_id; ?>" class="btn btn-warning">
                                    <i class="bi bi-clipboard-check me-1"></i>进行审核
                                </a>
                                <?php endif; ?>
                                
                                <?php if ($item['status'] === 'approved' && $user['role'] === 'finance'): ?>
                                <a href="../finance/payment.php?id=<?php echo $item_id; ?>" class="btn btn-success">
                                    <i class="bi bi-cash-coin me-1"></i>财务打款
                                </a>
                                <?php endif; ?>
                                
                                <?php if ($item['status'] === 'received' && in_array($user['role'], ['repair', 'admin'])): ?>
                                <a href="../repair/process.php?id=<?php echo $item_id; ?>" class="btn btn-info">
                                    <i class="bi bi-tools me-1"></i>开始修复
                                </a>
                                <?php endif; ?>
                                
                                <?php if ($item['status'] === 'repaired' && in_array($user['role'], ['sales', 'admin'])): ?>
                                <a href="../sales/create.php?item_id=<?php echo $item_id; ?>" class="btn btn-primary">
                                    <i class="bi bi-cart-plus me-1"></i>创建销售
                                </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- 项目进度 -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-arrow-right-circle me-2"></i>项目进度</h5>
                        </div>
                        <div class="card-body">
                            <div class="progress mb-3" style="height: 25px;">
                                <?php
                                $progress = 0;
                                switch ($item['status']) {
                                    case 'pending': $progress = 10; break;
                                    case 'audit_1': $progress = 20; break;
                                    case 'audit_2': $progress = 30; break;
                                    case 'audit_3': $progress = 40; break;
                                    case 'audit_4': $progress = 50; break;
                                    case 'audit_5': $progress = 60; break;
                                    case 'approved': $progress = 70; break;
                                    case 'received': $progress = 80; break;
                                    case 'repaired': $progress = 90; break;
                                    case 'sold': $progress = 100; break;
                                    default: $progress = 0;
                                }
                                ?>
                                <div class="progress-bar bg-success" role="progressbar" 
                                     style="width: <?php echo $progress; ?>%">
                                    <?php echo $progress; ?>%
                                </div>
                            </div>
                            <small class="text-muted">当前阶段：<?php echo htmlspecialchars($item['current_step']); ?></small>
                        </div>
                    </div>
                    
                    <!-- 修复记录 -->
                    <?php if ($repair_records->num_rows > 0): ?>
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-tools me-2"></i>修复记录</h5>
                        </div>
                        <div class="card-body">
                            <?php while ($repair = $repair_records->fetch_assoc()): ?>
                                <div class="mb-2">
                                    <small class="text-muted"><?php echo date('m-d H:i', strtotime($repair['created_at'])); ?></small>
                                    <p class="mb-1"><?php echo htmlspecialchars($repair['repair_description']); ?></p>
                                    <span class="badge bg-info"><?php echo htmlspecialchars($repair['repair_status']); ?></span>
                                    <span class="badge bg-secondary">¥<?php echo number_format($repair['repair_cost'], 2); ?></span>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        `;
    </script>
</body>
</html>