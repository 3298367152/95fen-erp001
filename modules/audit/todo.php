<?php
require_once __DIR__ . '/../../includes/auth.php';
checkPermission(['admin', 'manager', 'audit']);

$auth = new Auth();
$user = $auth->getCurrentUser();
$conn = getDBConnection();

// 根据角色确定待审核类型
$role = $user['role'];
$audit_types = [];

switch ($role) {
    case 'admin':
        $audit_types = ['采购审核', '运营审核', '销售部审核', '修复部审核', '财务审核'];
        break;
    case 'manager':
        $audit_types = ['采购审核', '运营审核', '销售部审核'];
        break;
    case 'audit':
        // 可以根据具体权限细分
        $audit_types = ['采购审核', '运营审核'];
        break;
}

// 获取待审核项目
$todo_items = [];
if (!empty($audit_types)) {
    $placeholders = str_repeat('?,', count($audit_types) - 1) . '?';
    $status_conditions = array_map(function($i) {
        return "status = 'audit_" . ($i + 1) . "'";
    }, array_keys($audit_types));
    
    $sql = "SELECT * FROM purchase_items WHERE (" . implode(' OR ', $status_conditions) . ") ORDER BY created_at ASC";
    $stmt = $conn->prepare($sql);
    $stmt->execute();
    $todo_items = $stmt->get_result();
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>审核任务 - 95分搬砖ERP系统</title>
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
        document.title = "审核任务 - 95分搬砖ERP系统";
        
        // 更新主内容区域
        document.querySelector('.main-content').innerHTML = `
            <nav class="navbar navbar-expand-lg navbar-light rounded">
                <div class="container-fluid">
                    <span class="navbar-brand">审核任务</span>
                </div>
            </nav>
            
            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-inbox me-2"></i>待审核项目</h5>
                        </div>
                        <div class="card-body">
                            <?php if ($todo_items->num_rows > 0): ?>
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>项目编号</th>
                                                <th>商品名称</th>
                                                <th>类型</th>
                                                <th>预期价格</th>
                                                <th>当前审核阶段</th>
                                                <th>提交时间</th>
                                                <th>操作</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php while ($item = $todo_items->fetch_assoc()): 
                                                $audit_step = '';
                                                switch ($item['status']) {
                                                    case 'audit_1': $audit_step = '采购审核'; break;
                                                    case 'audit_2': $audit_step = '运营审核'; break;
                                                    case 'audit_3': $audit_step = '销售部审核'; break;
                                                    case 'audit_4': $audit_step = '修复部审核'; break;
                                                    case 'audit_5': $audit_step = '财务审核'; break;
                                                }
                                            ?>
                                            <tr>
                                                <td><strong><?php echo htmlspecialchars($item['item_code']); ?></strong></td>
                                                <td><?php echo htmlspecialchars(mb_substr($item['item_name'], 0, 30)); ?></td>
                                                <td><?php echo htmlspecialchars($item['item_type']); ?></td>
                                                <td>¥<?php echo number_format($item['expected_price'] ?? 0, 2); ?></td>
                                                <td>
                                                    <span class="badge bg-warning"><?php echo $audit_step; ?></span>
                                                </td>
                                                <td><?php echo date('Y-m-d', strtotime($item['created_at'])); ?></td>
                                                <td>
                                                    <a href="review.php?id=<?php echo $item['id']; ?>" 
                                                       class="btn btn-warning btn-sm">
                                                        <i class="bi bi-pencil-square"></i> 审核
                                                    </a>
                                                    <a href="../purchase/detail.php?id=<?php echo $item['id']; ?>" 
                                                       class="btn btn-outline-primary btn-sm ms-1">
                                                        <i class="bi bi-eye"></i>
                                                    </a>
                                                </td>
                                            </tr>
                                            <?php endwhile; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-5">
                                    <i class="bi bi-check2-circle fs-1 text-success"></i>
                                    <h5 class="mt-3">暂无待审核项目</h5>
                                    <p class="text-muted">所有任务都已完成，干得漂亮！</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- 已审核历史 -->
                    <div class="card mt-4">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-clock-history me-2"></i>最近审核记录</h5>
                        </div>
                        <div class="card-body">
                            <?php
                            $stmt = $conn->prepare("
                                SELECT al.*, pi.item_code, pi.item_name, u.realname as auditor_name
                                FROM audit_logs al
                                JOIN purchase_items pi ON al.item_id = pi.id
                                LEFT JOIN users u ON al.auditor_id = u.id
                                WHERE al.auditor_id = ?
                                ORDER BY al.created_at DESC
                                LIMIT 10
                            ");
                            $stmt->bind_param("i", $user['id']);
                            $stmt->execute();
                            $history = $stmt->get_result();
                            ?>
                            
                            <?php if ($history->num_rows > 0): ?>
                                <div class="list-group list-group-flush">
                                    <?php while ($record = $history->fetch_assoc()): ?>
                                        <div class="list-group-item">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <div>
                                                    <h6 class="mb-1"><?php echo htmlspecialchars($record['item_name']); ?></h6>
                                                    <small class="text-muted">
                                                        <?php echo htmlspecialchars($record['item_code']); ?> · 
                                                        <?php echo htmlspecialchars($record['audit_type']); ?>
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