<?php
require_once __DIR__ . '/../../includes/auth.php';
checkPermission(['admin', 'manager', 'audit']);

$auth = new Auth();
$user = $auth->getCurrentUser();
$conn = getDBConnection();

// 获取项目ID
$item_id = $_GET['id'] ?? 0;
if (!$item_id) {
    header('Location: todo.php');
    exit();
}

// 查询项目详情
$stmt = $conn->prepare("SELECT * FROM purchase_items WHERE id = ?");
$stmt->bind_param("i", $item_id);
$stmt->execute();
$item = $stmt->get_result()->fetch_assoc();

if (!$item) {
    header('Location: todo.php');
    exit();
}

// 确定当前审核类型
$audit_type = '';
$next_status = '';
switch ($item['status']) {
    case 'audit_1': 
        $audit_type = '采购审核';
        $next_status = 'audit_2';
        break;
    case 'audit_2': 
        $audit_type = '运营审核';
        $next_status = 'audit_3';
        break;
    case 'audit_3': 
        $audit_type = '销售部审核';
        $next_status = 'audit_4';
        break;
    case 'audit_4': 
        $audit_type = '修复部审核';
        $next_status = 'audit_5';
        break;
    case 'audit_5': 
        $audit_type = '财务审核';
        $next_status = 'approved';
        break;
    default:
        header('Location: todo.php');
        exit();
}

$error = '';
$success = '';

// 处理审核提交
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $audit_result = $_POST['audit_result'] ?? '';
    $audit_notes = $_POST['audit_notes'] ?? '';
    $negotiated_price = $_POST['negotiated_price'] ?? null;
    
    if (empty($audit_result)) {
        $error = '请选择审核结果';
    } else {
        // 开始事务
        $conn->begin_transaction();
        
        try {
            // 记录审核日志
            $stmt = $conn->prepare("
                INSERT INTO audit_logs (item_id, audit_type, auditor_id, audit_result, audit_notes)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("isiss", $item_id, $audit_type, $user['id'], $audit_result, $audit_notes);
            $stmt->execute();
            
            // 更新项目状态
            if ($audit_result === '通过') {
                // 如果有协商价格，更新价格
                if ($negotiated_price && $negotiated_price > 0) {
                    $update_stmt = $conn->prepare("
                        UPDATE purchase_items 
                        SET status = ?, current_step = ?, negotiated_price = ?, updated_at = NOW()
                        WHERE id = ?
                    ");
                    $update_stmt->bind_param("ssdi", $next_status, $next_status, $negotiated_price, $item_id);
                } else {
                    $update_stmt = $conn->prepare("
                        UPDATE purchase_items 
                        SET status = ?, current_step = ?, updated_at = NOW()
                        WHERE id = ?
                    ");
                    $update_stmt->bind_param("ssi", $next_status, $next_status, $item_id);
                }
            } else {
                // 审核不通过，项目结束
                $update_stmt = $conn->prepare("
                    UPDATE purchase_items 
                    SET status = 'rejected', current_step = '审核不通过', updated_at = NOW()
                    WHERE id = ?
                ");
                $update_stmt->bind_param("i", $item_id);
            }
            
            $update_stmt->execute();
            
            // 提交事务
            $conn->commit();
            
            $success = '审核提交成功！';
            
            // 发送通知
            if ($audit_result === '通过') {
                if ($next_status === 'approved') {
                    // 通知财务人员
                    $finance_users = $conn->query("SELECT id FROM users WHERE role = 'finance' OR role = 'admin'");
                    while ($finance = $finance_users->fetch_assoc()) {
                        $auth->sendNotification(
                            $finance['id'],
                            '新项目等待打款',
                            "项目 {$item['item_code']} 已通过所有审核，等待财务打款",
                            'info',
                            "/modules/finance/payment.php?id={$item_id}"
                        );
                    }
                } else {
                    // 通知下一级审核人员
                    $next_auditors = $conn->query("SELECT id FROM users WHERE role IN ('audit', 'admin', 'manager')");
                    while ($auditor = $next_auditors->fetch_assoc()) {
                        $auth->sendNotification(
                            $auditor['id'],
                            '新审核任务',
                            "项目 {$item['item_code']} 等待 {$next_status} 审核",
                            'info',
                            "/modules/audit/review.php?id={$item_id}"
                        );
                    }
                }
            }
            
            // 记录日志
            $auth->logAction($user['id'], '项目审核', "审核项目 {$item['item_code']}: {$audit_result}");
            
            // 重定向
            header("Location: todo.php?success=" . urlencode($success));
            exit();
            
        } catch (Exception $e) {
            $conn->rollback();
            $error = '审核提交失败: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>项目审核 - 95分搬砖ERP系统</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
</head>
<body>
    <?php include __DIR__ . '/../dashboard/index.php'; ?>
    
    <script>
        // 设置审核菜单为活跃状态
        document.querySelectorAll('.nav-link').forEach(link => {
            link.classList.remove('active');
        });
        document.querySelector('a[href="../audit/todo.php"]').classList.add('active');
        
        // 更新页面标题
        document.title = "项目审核 - 95分搬砖ERP系统";
        
        // 更新主内容区域
        document.querySelector('.main-content').innerHTML = `
            <nav class="navbar navbar-expand-lg navbar-light rounded">
                <div class="container-fluid">
                    <div class="d-flex justify-content-between align-items-center w-100">
                        <span class="navbar-brand">项目审核：<?php echo htmlspecialchars($audit_type); ?></span>
                        <a href="todo.php" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-left me-1"></i>返回列表
                        </a>
                    </div>
                </div>
            </nav>
            
            <?php if ($error): ?>
                <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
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
                                    <th>预期价格：</th>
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
                            </table>
                        </div>
                    </div>
                    
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-card-checklist me-2"></i>审核流程</h5>
                        </div>
                        <div class="card-body">
                            <ol class="mb-0">
                                <li <?php echo $item['status'] === 'audit_1' ? 'class="text-primary fw-bold"' : ''; ?>>采购审核</li>
                                <li <?php echo $item['status'] === 'audit_2' ? 'class="text-primary fw-bold"' : ''; ?>>运营审核</li>
                                <li <?php echo $item['status'] === 'audit_3' ? 'class="text-primary fw-bold"' : ''; ?>>销售部审核</li>
                                <li <?php echo $item['status'] === 'audit_4' ? 'class="text-primary fw-bold"' : ''; ?>>修复部审核</li>
                                <li <?php echo $item['status'] === 'audit_5' ? 'class="text-primary fw-bold"' : ''; ?>>财务审核</li>
                                <li <?php echo $item['status'] === 'approved' ? 'class="text-primary fw-bold"' : ''; ?>>财务打款</li>
                            </ol>
                            <div class="mt-3">
                                <small class="text-muted">当前阶段：<?php echo htmlspecialchars($audit_type); ?></small>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- 审核表单 -->
                <div class="col-md-8">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-clipboard-check me-2"></i>审核表单</h5>
                        </div>
                        <div class="card-body">
                            <form method="POST" action="">
                                <div class="mb-4">
                                    <label class="form-label">审核结果 <span class="text-danger">*</span></label>
                                    <div class="d-grid gap-2 d-md-flex">
                                        <label class="btn btn-outline-success flex-fill">
                                            <input type="radio" name="audit_result" value="通过" class="me-2" required>
                                            通过审核
                                        </label>
                                        <label class="btn btn-outline-danger flex-fill">
                                            <input type="radio" name="audit_result" value="不通过" class="me-2" required>
                                            不通过
                                        </label>
                                        <label class="btn btn-outline-warning flex-fill">
                                            <input type="radio" name="audit_result" value="重新审核" class="me-2" required>
                                            重新审核
                                        </label>
                                    </div>
                                </div>
                                
                                <div class="mb-4">
                                    <label class="form-label">协商价格（如需要）</label>
                                    <div class="input-group">
                                        <span class="input-group-text">¥</span>
                                        <input type="number" class="form-control" name="negotiated_price" 
                                               step="0.01" min="0" value="<?php echo $item['negotiated_price'] ?? ''; ?>">
                                    </div>
                                    <small class="text-muted">如果价格需要调整，请填写协商后的最终价格</small>
                                </div>
                                
                                <div class="mb-4">
                                    <label class="form-label">审核备注</label>
                                    <textarea class="form-control" name="audit_notes" rows="4" 
                                              placeholder="请输入审核意见或说明..."></textarea>
                                </div>
                                
                                <div class="alert alert-info">
                                    <h6><i class="bi bi-exclamation-circle me-2"></i>审核说明</h6>
                                    <ul class="mb-0">
                                        <li><strong>通过审核：</strong>项目进入下一阶段审核</li>
                                        <li><strong>不通过：</strong>项目终止，不再继续流程</li>
                                        <li><strong>重新审核：</strong>项目退回上一阶段重新审核</li>
                                    </ul>
                                </div>
                                
                                <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                                    <button type="reset" class="btn btn-secondary me-md-2">
                                        <i class="bi bi-arrow-clockwise me-1"></i>重置
                                    </button>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-check-circle me-1"></i>提交审核
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                    
                    <!-- 历史审核记录 -->
                    <div class="card mt-4">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-clock-history me-2"></i>审核历史</h5>
                        </div>
                        <div class="card-body">
                            <?php
                            $history_stmt = $conn->prepare("
                                SELECT al.*, u.realname as auditor_name
                                FROM audit_logs al
                                LEFT JOIN users u ON al.auditor_id = u.id
                                WHERE al.item_id = ?
                                ORDER BY al.created_at DESC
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
                                                    <h6 class="mb-1"><?php echo htmlspecialchars($record['audit_type']); ?></h6>
                                                    <small class="text-muted">
                                                        <?php echo htmlspecialchars($record['auditor_name'] ?? '系统'); ?>
                                                    </small>
                                                </div>
                                                <div class="text-end">
                                                    <span class="badge bg-<?php echo $record['audit_result'] === '通过' ? 'success' : 'danger'; ?>">
                                                        <?php echo htmlspecialchars($record['audit_result']); ?>
                                                    </span>
                                                    <div class="text-muted small">
                                                        <?php echo date('m-d H:i', strtotime($record['created_at'])); ?>
                                                    </div>
                                                </div>
                                            </div>
                                            <?php if ($record['audit_notes']): ?>
                                                <div class="mt-2 small">
                                                    备注：<?php echo htmlspecialchars($record['audit_notes']); ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endwhile; ?>
                                </div>
                            <?php else: ?>
                                <p class="text-muted text-center py-3">暂无审核记录</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        `;
    </script>
</body>
</html>