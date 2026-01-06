<?php
require_once __DIR__ . '/../../includes/auth.php';
checkPermission(['admin', 'repair']);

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

$error = '';
$success = '';

// 处理修复表单提交
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $repair_description = $_POST['repair_description'] ?? '';
    $repair_cost = $_POST['repair_cost'] ?? 0;
    
    if ($action === 'start_repair') {
        // 开始修复
        try {
            // 记录修复开始
            $stmt = $conn->prepare("
                INSERT INTO repair_records (item_id, repair_description, repair_cost, repair_status, repair_staff)
                VALUES (?, ?, ?, '修复中', ?)
            ");
            $stmt->bind_param("isdi", $item_id, $repair_description, $repair_cost, $user['id']);
            $stmt->execute();
            
            // 更新项目状态
            $update_stmt = $conn->prepare("
                UPDATE purchase_items 
                SET status = 'repairing', current_step = '入仓修复', updated_at = NOW()
                WHERE id = ?
            ");
            $update_stmt->bind_param("i", $item_id);
            $update_stmt->execute();
            
            $success = '已开始修复';
            $auth->logAction($user['id'], '开始修复', "开始修复项目 {$item['item_code']}");
            
        } catch (Exception $e) {
            $error = '操作失败: ' . $e->getMessage();
        }
        
    } elseif ($action === 'complete_repair') {
        // 完成修复
        try {
            // 更新修复记录
            $stmt = $conn->prepare("
                UPDATE repair_records 
                SET repair_status = '修复完成', repair_end = NOW()
                WHERE item_id = ? AND repair_status = '修复中'
                ORDER BY created_at DESC LIMIT 1
            ");
            $stmt->bind_param("i", $item_id);
            $stmt->execute();
            
            // 更新项目状态
            $update_stmt = $conn->prepare("
                UPDATE purchase_items 
                SET status = 'repaired', current_step = '维修前质检', updated_at = NOW()
                WHERE id = ?
            ");
            $update_stmt->bind_param("i", $item_id);
            $update_stmt->execute();
            
            $success = '修复完成！等待维修前质检';
            $auth->logAction($user['id'], '修复完成', "完成项目 {$item['item_code']} 的修复");
            
            // 通知销售部门
            $sales_users = $conn->query("SELECT id FROM users WHERE role = 'sales' OR role = 'admin'");
            while ($sales = $sales_users->fetch_assoc()) {
                $auth->sendNotification(
                    $sales['id'],
                    '商品修复完成',
                    "项目 {$item['item_code']} 已修复完成，等待销售",
                    'info',
                    "/modules/sales/create.php?item_id={$item_id}"
                );
            }
            
        } catch (Exception $e) {
            $error = '操作失败: ' . $e->getMessage();
        }
        
    } elseif ($action === 'qc_fail') {
        // 质检不通过
        try {
            // 记录修复记录
            $stmt = $conn->prepare("
                INSERT INTO repair_records (item_id, repair_description, repair_cost, repair_status, repair_staff)
                VALUES (?, ?, ?, '质检不通过', ?)
            ");
            $stmt->bind_param("isdi", $item_id, $repair_description, $repair_cost, $user['id']);
            $stmt->execute();
            
            // 更新项目状态
            $update_stmt = $conn->prepare("
                UPDATE purchase_items 
                SET status = 'qc_failed', current_step = '质检未通过', updated_at = NOW()
                WHERE id = ?
            ");
            $update_stmt->bind_param("i", $item_id);
            $update_stmt->execute();
            
            $success = '质检不通过，需要重新修复';
            $auth->logAction($user['id'], '质检不通过', "项目 {$item['item_code']} 质检不通过");
            
        } catch (Exception $e) {
            $error = '操作失败: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>修复处理 - 95分搬砖ERP系统</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
</head>
<body>
    <?php include __DIR__ . '/../dashboard/index.php'; ?>
    
    <script>
        // 设置修复菜单为活跃状态
        document.querySelectorAll('.nav-link').forEach(link => {
            link.classList.remove('active');
        });
        document.querySelector('a[href="../repair/list.php"]').classList.add('active');
        
        // 更新页面标题
        document.title = "修复处理 - 95分搬砖ERP系统";
        
        // 更新主内容区域
        document.querySelector('.main-content').innerHTML = `
            <nav class="navbar navbar-expand-lg navbar-light rounded">
                <div class="container-fluid">
                    <div class="d-flex justify-content-between align-items-center w-100">
                        <span class="navbar-brand">修复处理：${<?php echo json_encode($item['item_code']); ?>}</span>
                        <a href="list.php" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-left me-1"></i>返回列表
                        </a>
                    </div>
                </div>
            </nav>
            
            <?php if ($error): ?>
                <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>
            
            <div class="row">
                <!-- 项目信息 -->
                <div class="col-md-4">
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-info-circle me-2"></i>项目信息</h5>
                        </div>
                        <div class="card-body">
                            <table class="table table-borderless table-sm">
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
                                    <th>当前状态：</th>
                                    <td>
                                        <?php
                                        $status_badge = '';
                                        $status_text = '';
                                        switch ($item['status']) {
                                            case 'received': 
                                                $status_badge = 'bg-info';
                                                $status_text = '已收货，待质检';
                                                break;
                                            case 'qc_failed': 
                                                $status_badge = 'bg-danger';
                                                $status_text = '质检不通过';
                                                break;
                                            case 'repairing': 
                                                $status_badge = 'bg-warning';
                                                $status_text = '修复中';
                                                break;
                                            case 'repaired': 
                                                $status_badge = 'bg-success';
                                                $status_text = '修复完成';
                                                break;
                                            default: 
                                                $status_badge = 'bg-light text-dark';
                                                $status_text = $item['status'];
                                        }
                                        ?>
                                        <span class="badge <?php echo $status_badge; ?>"><?php echo $status_text; ?></span>
                                    </td>
                                </tr>
                            </table>
                        </div>
                    </div>
                    
                    <!-- 修复历史 -->
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-clock-history me-2"></i>修复历史</h5>
                        </div>
                        <div class="card-body">
                            <?php
                            $history_stmt = $conn->prepare("
                                SELECT * FROM repair_records 
                                WHERE item_id = ? 
                                ORDER BY created_at DESC
                            ");
                            $history_stmt->bind_param("i", $item_id);
                            $history_stmt->execute();
                            $history = $history_stmt->get_result();
                            ?>
                            
                            <?php if ($history->num_rows > 0): ?>
                                <div class="list-group list-group-flush">
                                    <?php while ($record = $history->fetch_assoc()): ?>
                                        <div class="list-group-item">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <div>
                                                    <span class="badge bg-<?php 
                                                        switch ($record['repair_status']) {
                                                            case '修复完成': echo 'success'; break;
                                                            case '修复中': echo 'warning'; break;
                                                            case '质检不通过': echo 'danger'; break;
                                                            default: echo 'secondary';
                                                        }
                                                    ?>">
                                                        <?php echo htmlspecialchars($record['repair_status']); ?>
                                                    </span>
                                                </div>
                                                <div class="text-muted small">
                                                    <?php echo date('m-d H:i', strtotime($record['created_at'])); ?>
                                                </div>
                                            </div>
                                            <?php if ($record['repair_description']): ?>
                                                <div class="mt-2 small">
                                                    <?php echo htmlspecialchars($record['repair_description']); ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php if ($record['repair_cost'] > 0): ?>
                                                <div class="mt-1 small">
                                                    成本：<span class="text-primary">¥<?php echo number_format($record['repair_cost'], 2); ?></span>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endwhile; ?>
                                </div>
                            <?php else: ?>
                                <p class="text-muted text-center py-3">暂无修复记录</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <!-- 修复操作 -->
                <div class="col-md-8">
                    <?php if ($item['status'] === 'received' || $item['status'] === 'qc_failed'): ?>
                        <!-- 开始修复表单 -->
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0"><i class="bi bi-play-circle me-2"></i>开始修复</h5>
                            </div>
                            <div class="card-body">
                                <form method="POST" action="">
                                    <input type="hidden" name="action" value="start_repair">
                                    
                                    <div class="mb-4">
                                        <label class="form-label">修复描述 <span class="text-danger">*</span></label>
                                        <textarea class="form-control" name="repair_description" rows="4" required
                                                  placeholder="请详细描述需要修复的内容，包括修复方案、注意事项等..."></textarea>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-6 mb-4">
                                            <label class="form-label">修复成本估算</label>
                                            <div class="input-group">
                                                <span class="input-group-text">¥</span>
                                                <input type="number" class="form-control" name="repair_cost" 
                                                       step="0.01" min="0" value="0">
                                            </div>
                                        </div>
                                        <div class="col-md-6 mb-4">
                                            <label class="form-label">预计完成时间</label>
                                            <input type="date" class="form-control" value="<?php echo date('Y-m-d', strtotime('+3 days')); ?>" readonly>
                                            <small class="text-muted">系统默认3个工作日</small>
                                        </div>
                                    </div>
                                    
                                    <div class="alert alert-info">
                                        <h6><i class="bi bi-info-circle me-2"></i>注意事项</h6>
                                        <ul class="mb-0">
                                            <li>请详细记录修复过程，便于后续跟踪</li>
                                            <li>修复成本将计入项目总成本</li>
                                            <li>修复完成后需要进行维修前质检</li>
                                        </ul>
                                    </div>
                                    
                                    <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="bi bi-play-circle me-1"></i>开始修复
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                        
                    <?php elseif ($item['status'] === 'repairing'): ?>
                        <!-- 完成修复或质检不通过 -->
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0"><i class="bi bi-check-circle me-2"></i>修复完成</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6 mb-4">
                                        <div class="card h-100">
                                            <div class="card-body text-center">
                                                <i class="bi bi-check-circle text-success fs-1 mb-3"></i>
                                                <h5>修复完成</h5>
                                                <p class="text-muted">确认修复工作已完成，可以进行维修前质检</p>
                                                <form method="POST" action="" class="mt-3">
                                                    <input type="hidden" name="action" value="complete_repair">
                                                    <button type="submit" class="btn btn-success">
                                                        <i class="bi bi-check-lg me-1"></i>完成修复
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="col-md-6 mb-4">
                                        <div class="card h-100">
                                            <div class="card-body text-center">
                                                <i class="bi bi-x-circle text-danger fs-1 mb-3"></i>
                                                <h5>质检不通过</h5>
                                                <p class="text-muted">修复后质检发现问题，需要重新修复</p>
                                                <button type="button" class="btn btn-danger mt-3" 
                                                        data-bs-toggle="modal" data-bs-target="#qcFailModal">
                                                    <i class="bi bi-exclamation-triangle me-1"></i>质检不通过
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- 质检不通过模态框 -->
                        <div class="modal fade" id="qcFailModal" tabindex="-1">
                            <div class="modal-dialog">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title">质检不通过</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <form method="POST" action="">
                                        <input type="hidden" name="action" value="qc_fail">
                                        <div class="modal-body">
                                            <div class="mb-3">
                                                <label class="form-label">问题描述 <span class="text-danger">*</span></label>
                                                <textarea class="form-control" name="repair_description" rows="3" required
                                                          placeholder="请描述质检发现的问题..."></textarea>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">额外修复成本</label>
                                                <div class="input-group">
                                                    <span class="input-group-text">¥</span>
                                                    <input type="number" class="form-control" name="repair_cost" 
                                                           step="0.01" min="0" value="0">
                                                </div>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                                            <button type="submit" class="btn btn-danger">提交</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                        
                    <?php elseif ($item['status'] === 'repaired'): ?>
                        <div class="card">
                            <div class="card-body text-center py-5">
                                <i class="bi bi-check-circle text-success fs-1 mb-3"></i>
                                <h4>修复已完成</h4>
                                <p class="text-muted">该项目已修复完成，等待维修前质检</p>
                                <p>当前状态：<span class="badge bg-success">修复完成</span></p>
                                <a href="list.php" class="btn btn-primary mt-3">
                                    <i class="bi bi-arrow-left me-1"></i>返回修复列表
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        `;
        
        // 初始化模态框
        const qcFailModal = new bootstrap.Modal(document.getElementById('qcFailModal'));
    </script>
</body>
</html>