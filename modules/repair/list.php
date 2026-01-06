<?php
require_once __DIR__ . '/../../includes/auth.php';
checkPermission(['admin', 'repair']);

$auth = new Auth();
$user = $auth->getCurrentUser();
$conn = getDBConnection();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>修复管理 - 95分搬砖ERP系统</title>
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
        document.title = "修复管理 - 95分搬砖ERP系统";
        
        // 更新主内容区域
        document.querySelector('.main-content').innerHTML = `
            <nav class="navbar navbar-expand-lg navbar-light rounded">
                <div class="container-fluid">
                    <span class="navbar-brand">修复管理</span>
                </div>
            </nav>
            
            <div class="row">
                <div class="col-12">
                    <!-- 待修复列表 -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-hourglass-top me-2"></i>待修复项目</h5>
                        </div>
                        <div class="card-body">
                            <?php
                            $stmt = $conn->prepare("
                                SELECT pi.* 
                                FROM purchase_items pi
                                WHERE pi.status IN ('received', 'qc_failed', 'repairing')
                                ORDER BY pi.updated_at ASC
                            ");
                            $stmt->execute();
                            $items = $stmt->get_result();
                            ?>
                            
                            <?php if ($items->num_rows > 0): ?>
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>项目编号</th>
                                                <th>商品名称</th>
                                                <th>类型</th>
                                                <th>当前状态</th>
                                                <th>质检结果</th>
                                                <th>创建时间</th>
                                                <th>操作</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php while ($item = $items->fetch_assoc()): ?>
                                            <tr>
                                                <td><strong><?php echo htmlspecialchars($item['item_code']); ?></strong></td>
                                                <td><?php echo htmlspecialchars(mb_substr($item['item_name'], 0, 30)); ?></td>
                                                <td><?php echo htmlspecialchars($item['item_type']); ?></td>
                                                <td>
                                                    <?php
                                                    $status_badge = '';
                                                    switch ($item['status']) {
                                                        case 'received': 
                                                            $status_badge = 'bg-info';
                                                            $status_text = '待质检';
                                                            break;
                                                        case 'qc_failed': 
                                                            $status_badge = 'bg-danger';
                                                            $status_text = '质检不通过';
                                                            break;
                                                        case 'repairing': 
                                                            $status_badge = 'bg-warning';
                                                            $status_text = '修复中';
                                                            break;
                                                        default: 
                                                            $status_badge = 'bg-light text-dark';
                                                            $status_text = $item['status'];
                                                    }
                                                    ?>
                                                    <span class="badge <?php echo $status_badge; ?>"><?php echo $status_text; ?></span>
                                                </td>
                                                <td>
                                                    <?php if ($item['status'] === 'qc_failed'): ?>
                                                        <span class="badge bg-danger">需修复</span>
                                                    <?php elseif ($item['status'] === 'received'): ?>
                                                        <span class="badge bg-info">待质检</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?php echo date('Y-m-d', strtotime($item['created_at'])); ?></td>
                                                <td>
                                                    <a href="process.php?id=<?php echo $item['id']; ?>" class="btn btn-sm btn-info">
                                                        <i class="bi bi-tools"></i> 处理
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
                                    <h5 class="mt-3">暂无待修复项目</h5>
                                    <p class="text-muted">所有修复任务都已完成！</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- 修复历史 -->
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-clock-history me-2"></i>修复记录</h5>
                        </div>
                        <div class="card-body">
                            <?php
                            $history_stmt = $conn->prepare("
                                SELECT rr.*, pi.item_code, pi.item_name
                                FROM repair_records rr
                                JOIN purchase_items pi ON rr.item_id = pi.id
                                ORDER BY rr.created_at DESC
                                LIMIT 10
                            ");
                            $history_stmt->execute();
                            $history = $history_stmt->get_result();
                            ?>
                            
                            <?php if ($history->num_rows > 0): ?>
                                <div class="list-group list-group-flush">
                                    <?php while ($record = $history->fetch_assoc()): ?>
                                        <div class="list-group-item">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <div>
                                                    <h6 class="mb-1"><?php echo htmlspecialchars($record['item_name']); ?></h6>
                                                    <small class="text-muted">
                                                        <?php echo htmlspecialchars($record['item_code']); ?>
                                                    </small>
                                                </div>
                                                <div class="text-end">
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
                                                    <div class="text-muted small">
                                                        <?php echo date('m-d H:i', strtotime($record['created_at'])); ?>
                                                    </div>
                                                </div>
                                            </div>
                                            <?php if ($record['repair_description']): ?>
                                                <div class="mt-2 small">
                                                    修复描述：<?php echo htmlspecialchars($record['repair_description']); ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php if ($record['repair_cost'] > 0): ?>
                                                <div class="mt-1 small">
                                                    修复成本：<span class="text-primary">¥<?php echo number_format($record['repair_cost'], 2); ?></span>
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
            </div>
        `;
    </script>
</body>
</html>