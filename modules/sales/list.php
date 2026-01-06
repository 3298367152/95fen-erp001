<?php
require_once __DIR__ . '/../../includes/auth.php';
checkPermission(['admin', 'sales']);

$auth = new Auth();
$user = $auth->getCurrentUser();
$conn = getDBConnection();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>销售管理 - 95分搬砖ERP系统</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
</head>
<body>
    <?php include __DIR__ . '/../dashboard/index.php'; ?>
    
    <script>
        // 设置销售菜单为活跃状态
        document.querySelectorAll('.nav-link').forEach(link => {
            link.classList.remove('active');
        });
        document.querySelector('a[href="../sales/list.php"]').classList.add('active');
        
        // 更新页面标题
        document.title = "销售管理 - 95分搬砖ERP系统";
        
        // 更新主内容区域
        document.querySelector('.main-content').innerHTML = `
            <nav class="navbar navbar-expand-lg navbar-light rounded">
                <div class="container-fluid">
                    <div class="d-flex justify-content-between align-items-center w-100">
                        <span class="navbar-brand">销售管理</span>
                        <a href="create.php" class="btn btn-primary">
                            <i class="bi bi-plus-circle me-1"></i>新建销售
                        </a>
                    </div>
                </div>
            </nav>
            
            <div class="row">
                <div class="col-12">
                    <!-- 待销售列表 -->
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-cart me-2"></i>待销售商品</h5>
                        </div>
                        <div class="card-body">
                            <?php
                            $stmt = $conn->prepare("
                                SELECT pi.* 
                                FROM purchase_items pi
                                WHERE pi.status = 'repaired'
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
                                                <th>成本价格</th>
                                                <th>修复完成时间</th>
                                                <th>操作</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php while ($item = $items->fetch_assoc()): 
                                                // 获取总成本
                                                $cost_stmt = $conn->prepare("
                                                    SELECT 
                                                        COALESCE(pi.negotiated_price, pi.expected_price) as purchase_cost,
                                                        COALESCE(SUM(rr.repair_cost), 0) as repair_cost
                                                    FROM purchase_items pi
                                                    LEFT JOIN repair_records rr ON pi.id = rr.item_id
                                                    WHERE pi.id = ?
                                                ");
                                                $cost_stmt->bind_param("i", $item['id']);
                                                $cost_stmt->execute();
                                                $cost_result = $cost_stmt->get_result()->fetch_assoc();
                                                $total_cost = ($cost_result['purchase_cost'] ?? 0) + ($cost_result['repair_cost'] ?? 0);
                                            ?>
                                            <tr>
                                                <td><strong><?php echo htmlspecialchars($item['item_code']); ?></strong></td>
                                                <td><?php echo htmlspecialchars(mb_substr($item['item_name'], 0, 30)); ?></td>
                                                <td><?php echo htmlspecialchars($item['item_type']); ?></td>
                                                <td class="text-danger fw-bold">¥<?php echo number_format($total_cost, 2); ?></td>
                                                <td><?php echo date('Y-m-d', strtotime($item['updated_at'])); ?></td>
                                                <td>
                                                    <a href="create.php?item_id=<?php echo $item['id']; ?>" class="btn btn-sm btn-primary">
                                                        <i class="bi bi-cart-plus"></i> 创建销售
                                                    </a>
                                                </td>
                                            </tr>
                                            <?php endwhile; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-5">
                                    <i class="bi bi-inbox fs-1 text-secondary"></i>
                                    <h5 class="mt-3">暂无待销售商品</h5>
                                    <p class="text-muted">所有商品都已上架销售</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- 销售记录 -->
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-list-check me-2"></i>销售记录</h5>
                        </div>
                        <div class="card-body">
                            <?php
                            $sales_stmt = $conn->prepare("
                                SELECT sr.*, pi.item_code, pi.item_name
                                FROM sales_records sr
                                JOIN purchase_items pi ON sr.item_id = pi.id
                                ORDER BY sr.created_at DESC
                                LIMIT 20
                            ");
                            $sales_stmt->execute();
                            $sales = $sales_stmt->get_result();
                            ?>
                            
                            <?php if ($sales->num_rows > 0): ?>
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>项目编号</th>
                                                <th>商品名称</th>
                                                <th>销售渠道</th>
                                                <th>销售价格</th>
                                                <th>销售状态</th>
                                                <th>销售时间</th>
                                                <th>利润</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php while ($sale = $sales->fetch_assoc()): 
                                                // 计算利润
                                                $profit_stmt = $conn->prepare("
                                                    SELECT 
                                                        COALESCE(pi.negotiated_price, pi.expected_price) as purchase_cost,
                                                        COALESCE(SUM(rr.repair_cost), 0) as repair_cost
                                                    FROM purchase_items pi
                                                    LEFT JOIN repair_records rr ON pi.id = rr.item_id
                                                    WHERE pi.id = ?
                                                ");
                                                $profit_stmt->bind_param("i", $sale['item_id']);
                                                $profit_stmt->execute();
                                                $profit_result = $profit_stmt->get_result()->fetch_assoc();
                                                $total_cost = ($profit_result['purchase_cost'] ?? 0) + ($profit_result['repair_cost'] ?? 0);
                                                $profit = $sale['sale_price'] - $total_cost;
                                            ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($sale['item_code']); ?></td>
                                                <td><?php echo htmlspecialchars(mb_substr($sale['item_name'], 0, 20)); ?></td>
                                                <td>
                                                    <span class="badge bg-info"><?php echo htmlspecialchars($sale['sales_channel']); ?></span>
                                                </td>
                                                <td class="text-success fw-bold">¥<?php echo number_format($sale['sale_price'], 2); ?></td>
                                                <td>
                                                    <?php
                                                    $status_badge = '';
                                                    switch ($sale['sales_status']) {
                                                        case '待上架': $status_badge = 'bg-secondary'; break;
                                                        case '已上架': $status_badge = 'bg-warning'; break;
                                                        case '已售出': $status_badge = 'bg-success'; break;
                                                        case '退货中': $status_badge = 'bg-danger'; break;
                                                        case '已退货': $status_badge = 'bg-dark'; break;
                                                    }
                                                    ?>
                                                    <span class="badge <?php echo $status_badge; ?>"><?php echo htmlspecialchars($sale['sales_status']); ?></span>
                                                </td>
                                                <td><?php echo $sale['sale_date'] ? date('Y-m-d', strtotime($sale['sale_date'])) : '-'; ?></td>
                                                <td>
                                                    <?php if ($sale['sales_status'] === '已售出'): ?>
                                                        <span class="badge <?php echo $profit >= 0 ? 'bg-success' : 'bg-danger'; ?>">
                                                            ¥<?php echo number_format($profit, 2); ?>
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="badge bg-secondary">-</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                            <?php endwhile; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <p class="text-muted text-center py-3">暂无销售记录</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        `;
    </script>
</body>
</html>