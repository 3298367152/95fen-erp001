<?php
require_once __DIR__ . '/../../includes/auth.php';
checkPermission(['admin', 'finance']);

$auth = new Auth();
$user = $auth->getCurrentUser();
$conn = getDBConnection();

// 统计总览
$stats_stmt = $conn->prepare("
    SELECT 
        SUM(CASE WHEN record_type IN ('采购支出', '修复支出') THEN amount ELSE 0 END) as total_expense,
        SUM(CASE WHEN record_type = '销售收入' THEN amount ELSE 0 END) as total_income,
        SUM(CASE WHEN record_type IN ('其他收入') THEN amount ELSE 0 END) as other_income,
        SUM(CASE WHEN record_type IN ('其他支出') THEN amount ELSE 0 END) as other_expense
    FROM financial_records
    WHERE payment_status = '已支付'
");
$stats_stmt->execute();
$stats = $stats_stmt->get_result()->fetch_assoc();

$total_income = ($stats['total_income'] ?? 0) + ($stats['other_income'] ?? 0);
$total_expense = ($stats['total_expense'] ?? 0) + ($stats['other_expense'] ?? 0);
$total_profit = $total_income - $total_expense;
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>财务管理 - 95分搬砖ERP系统</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
</head>
<body>
    <?php include __DIR__ . '/../dashboard/index.php'; ?>
    
    <script>
        // 设置财务菜单为活跃状态
        document.querySelectorAll('.nav-link').forEach(link => {
            link.classList.remove('active');
        });
        document.querySelector('a[href="../finance/records.php"]').classList.add('active');
        
        // 更新页面标题
        document.title = "财务管理 - 95分搬砖ERP系统";
        
        // 更新主内容区域
        document.querySelector('.main-content').innerHTML = `
            <nav class="navbar navbar-expand-lg navbar-light rounded">
                <div class="container-fluid">
                    <span class="navbar-brand">财务管理</span>
                </div>
            </nav>
            
            <!-- 财务总览 -->
            <div class="row mb-4">
                <div class="col-md-3">
                    <div class="card border-primary">
                        <div class="card-body text-center">
                            <i class="bi bi-arrow-up-circle text-primary fs-1"></i>
                            <h4 class="mt-2 text-primary">¥<?php echo number_format($total_income, 2); ?></h4>
                            <p class="text-muted mb-0">总收入</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card border-danger">
                        <div class="card-body text-center">
                            <i class="bi bi-arrow-down-circle text-danger fs-1"></i>
                            <h4 class="mt-2 text-danger">¥<?php echo number_format($total_expense, 2); ?></h4>
                            <p class="text-muted mb-0">总支出</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card border-success">
                        <div class="card-body text-center">
                            <i class="bi bi-cash-stack text-success fs-1"></i>
                            <h4 class="mt-2 text-success">¥<?php echo number_format($total_profit, 2); ?></h4>
                            <p class="text-muted mb-0">总利润</p>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card border-warning">
                        <div class="card-body text-center">
                            <i class="bi bi-clock-history text-warning fs-1"></i>
                            <?php
                            $pending_stmt = $conn->prepare("
                                SELECT COUNT(*) as count, SUM(amount) as total
                                FROM financial_records
                                WHERE payment_status = '待支付'
                            ");
                            $pending_stmt->execute();
                            $pending = $pending_stmt->get_result()->fetch_assoc();
                            ?>
                            <h4 class="mt-2 text-warning"><?php echo $pending['count']; ?>笔</h4>
                            <p class="text-muted mb-0">待支付 ¥<?php echo number_format($pending['total'] ?? 0, 2); ?></p>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- 财务记录 -->
            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <div class="d-flex justify-content-between align-items-center">
                                <h5 class="mb-0"><i class="bi bi-receipt me-2"></i>财务记录</h5>
                                <a href="payment.php" class="btn btn-primary btn-sm">
                                    <i class="bi bi-plus-circle me-1"></i>新建支付
                                </a>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>交易单号</th>
                                            <th>类型</th>
                                            <th>项目编号</th>
                                            <th>金额</th>
                                            <th>支付方式</th>
                                            <th>支付状态</th>
                                            <th>创建时间</th>
                                            <th>操作</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $records_stmt = $conn->prepare("
                                            SELECT fr.*, pi.item_code
                                            FROM financial_records fr
                                            LEFT JOIN purchase_items pi ON fr.item_id = pi.id
                                            ORDER BY fr.created_at DESC
                                            LIMIT 20
                                        ");
                                        $records_stmt->execute();
                                        $records = $records_stmt->get_result();
                                        
                                        if ($records->num_rows > 0):
                                            while ($record = $records->fetch_assoc()):
                                                $type_badge = '';
                                                switch ($record['record_type']) {
                                                    case '采购支出': $type_badge = 'bg-danger'; break;
                                                    case '修复支出': $type_badge = 'bg-warning'; break;
                                                    case '销售收入': $type_badge = 'bg-success'; break;
                                                    default: $type_badge = 'bg-secondary';
                                                }
                                        ?>
                                        <tr>
                                            <td><small><?php echo htmlspecialchars($record['transaction_no'] ?? '-'); ?></small></td>
                                            <td><span class="badge <?php echo $type_badge; ?>"><?php echo htmlspecialchars($record['record_type']); ?></span></td>
                                            <td><?php echo htmlspecialchars($record['item_code'] ?? '-'); ?></td>
                                            <td class="fw-bold <?php echo strpos($record['record_type'], '支出') ? 'text-danger' : 'text-success'; ?>">
                                                <?php echo strpos($record['record_type'], '支出') ? '-' : '+'; ?>¥<?php echo number_format($record['amount'], 2); ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($record['payment_method'] ?? '-'); ?></td>
                                            <td>
                                                <?php
                                                $status_badge = '';
                                                switch ($record['payment_status']) {
                                                    case '已支付': $status_badge = 'bg-success'; break;
                                                    case '待支付': $status_badge = 'bg-warning'; break;
                                                    case '支付失败': $status_badge = 'bg-danger'; break;
                                                    default: $status_badge = 'bg-secondary';
                                                }
                                                ?>
                                                <span class="badge <?php echo $status_badge; ?>"><?php echo htmlspecialchars($record['payment_status']); ?></span>
                                            </td>
                                            <td><?php echo date('Y-m-d', strtotime($record['created_at'])); ?></td>
                                            <td>
                                                <?php if ($record['payment_status'] === '待支付'): ?>
                                                    <button class="btn btn-sm btn-outline-success" 
                                                            onclick="markAsPaid(<?php echo $record['id']; ?>)">
                                                        <i class="bi bi-check-circle"></i> 标记支付
                                                    </button>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <?php 
                                            endwhile;
                                        else:
                                        ?>
                                        <tr>
                                            <td colspan="8" class="text-center text-muted py-4">
                                                暂无财务记录
                                            </td>
                                        </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        `;
        
        function markAsPaid(recordId) {
            if (confirm('确认标记为已支付？')) {
                fetch('ajax/mark_paid.php?id=' + recordId)
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            location.reload();
                        } else {
                            alert(data.message);
                        }
                    });
            }
        }
    </script>
</body>
</html>