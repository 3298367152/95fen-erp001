<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';
checkPermission(['admin', 'sales']);

$auth = new Auth();
$user = $auth->getCurrentUser();
$conn = getDBConnection();

// 获取销售记录ID
$sale_id = $_GET['id'] ?? 0;
if (!$sale_id) {
    header('Location: list.php');
    exit();
}

// 查询销售记录详情
$stmt = $conn->prepare("
    SELECT sr.*, pi.item_code, pi.item_name, pi.item_type, u.realname as sales_person
    FROM sales_records sr
    JOIN purchase_items pi ON sr.item_id = pi.id
    LEFT JOIN users u ON sr.created_by = u.id
    WHERE sr.id = ?
");
$stmt->bind_param("i", $sale_id);
$stmt->execute();
$sale = $stmt->get_result()->fetch_assoc();

if (!$sale) {
    header('Location: list.php');
    exit();
}

// 查询项目成本信息
$cost_stmt = $conn->prepare("
    SELECT 
        COALESCE(pi.negotiated_price, pi.expected_price) as purchase_cost,
        COALESCE(SUM(rr.repair_cost), 0) as repair_cost
    FROM purchase_items pi
    LEFT JOIN repair_records rr ON pi.id = rr.item_id
    WHERE pi.id = ?
    GROUP BY pi.id
");
$cost_stmt->bind_param("i", $sale['item_id']);
$cost_stmt->execute();
$cost_result = $cost_stmt->get_result()->fetch_assoc();

$purchase_cost = $cost_result['purchase_cost'] ?? 0;
$repair_cost = $cost_result['repair_cost'] ?? 0;
$total_cost = $purchase_cost + $repair_cost;
$profit = $sale['sale_price'] ? ($sale['sale_price'] - $total_cost) : 0;

// 处理状态更新
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $new_status = $_POST['sales_status'] ?? '';
    $sale_price = $_POST['sale_price'] ?? 0;
    $customer_info = $_POST['customer_info'] ?? '';
    
    if ($new_status && in_array($new_status, ['待上架', '已上架', '已售出', '退货中', '已退货'])) {
        try {
            $update_stmt = $conn->prepare("
                UPDATE sales_records 
                SET sales_status = ?, sale_price = ?, customer_info = ?, sale_date = CASE WHEN ? = '已售出' THEN NOW() ELSE sale_date END 
                WHERE id = ?
            ");
            
            $sale_date = $new_status === '已售出' ? date('Y-m-d H:i:s') : $sale['sale_date'];
            $update_stmt->bind_param("sdssi", $new_status, $sale_price, $customer_info, $new_status, $sale_id);
            
            if ($update_stmt->execute()) {
                // 如果状态为已售出，更新项目状态
                if ($new_status === '已售出') {
                    $item_stmt = $conn->prepare("
                        UPDATE purchase_items 
                        SET status = 'sold', current_step = '已售出', updated_at = NOW() 
                        WHERE id = ?
                    ");
                    $item_stmt->bind_param("i", $sale['item_id']);
                    $item_stmt->execute();
                    
                    // 记录财务收入
                    if ($sale_price > 0) {
                        $finance_stmt = $conn->prepare("
                            INSERT INTO financial_records (item_id, record_type, amount, payment_method, payment_status, created_by)
                            VALUES (?, '销售收入', ?, '销售回款', '已支付', ?)
                        ");
                        $finance_stmt->bind_param("idi", $sale['item_id'], $sale_price, $user['id']);
                        $finance_stmt->execute();
                    }
                } elseif ($new_status === '已退货') {
                    // 如果退货，更新项目状态
                    $item_stmt = $conn->prepare("
                        UPDATE purchase_items 
                        SET status = 'qc_failed', current_step = '退货处理', updated_at = NOW() 
                        WHERE id = ?
                    ");
                    $item_stmt->bind_param("i", $sale['item_id']);
                    $item_stmt->execute();
                }
                
                $auth->logAction($user['id'], '更新销售状态', "更新销售记录 {$sale_id} 状态为 {$new_status}");
                
                // 刷新页面
                header("Location: detail.php?id={$sale_id}&success=" . urlencode("状态更新成功！"));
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
    <title>销售详情 - 95分搬砖ERP系统</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <style>
        body {
            background-color: #f8f9fa;
        }
        .main-content {
            padding: 20px;
        }
        .info-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
        }
        .profit-positive {
            color: #10b981;
            font-weight: bold;
        }
        .profit-negative {
            color: #ef4444;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../includes/header.php'; ?>
    
    <div class="main-content">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="/index.php">首页</a></li>
                <li class="breadcrumb-item"><a href="list.php">销售管理</a></li>
                <li class="breadcrumb-item active">销售详情</li>
            </ol>
        </nav>
        
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="bi bi-receipt me-2"></i>销售记录详情</h2>
            <a href="list.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i>返回列表
            </a>
        </div>
        
        <?php if (isset($error)): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        
        <div class="row">
            <!-- 基本信息 -->
            <div class="col-md-8">
                <div class="info-card">
                    <h4 class="mb-4"><i class="bi bi-info-circle me-2"></i>基本信息</h4>
                    <div class="row">
                        <div class="col-md-6">
                            <table class="table table-borderless">
                                <tr>
                                    <th width="40%">销售单号：</th>
                                    <td><strong>#<?php echo str_pad($sale['id'], 6, '0', STR_PAD_LEFT); ?></strong></td>
                                </tr>
                                <tr>
                                    <th>项目编号：</th>
                                    <td><?php echo htmlspecialchars($sale['item_code']); ?></td>
                                </tr>
                                <tr>
                                    <th>商品名称：</th>
                                    <td><?php echo htmlspecialchars($sale['item_name']); ?></td>
                                </tr>
                                <tr>
                                    <th>商品类型：</th>
                                    <td><?php echo htmlspecialchars($sale['item_type']); ?></td>
                                </tr>
                            </table>
                        </div>
                        <div class="col-md-6">
                            <table class="table table-borderless">
                                <tr>
                                    <th width="40%">销售渠道：</th>
                                    <td><span class="badge bg-info"><?php echo htmlspecialchars($sale['sales_channel']); ?></span></td>
                                </tr>
                                <tr>
                                    <th>挂牌价格：</th>
                                    <td class="text-primary fw-bold">¥<?php echo number_format($sale['listing_price'], 2); ?></td>
                                </tr>
                                <tr>
                                    <th>实际售价：</th>
                                    <td class="text-success fw-bold">
                                        <?php if ($sale['sale_price']): ?>
                                            ¥<?php echo number_format($sale['sale_price'], 2); ?>
                                        <?php else: ?>
                                            <span class="text-muted">未售出</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <tr>
                                    <th>销售人员：</th>
                                    <td><?php echo htmlspecialchars($sale['sales_person'] ?? '系统'); ?></td>
                                </tr>
                            </table>
                        </div>
                    </div>
                </div>
                
                <!-- 状态管理 -->
                <div class="info-card">
                    <h4 class="mb-4"><i class="bi bi-arrow-repeat me-2"></i>状态管理</h4>
                    <form method="POST" action="">
                        <input type="hidden" name="update_status" value="1">
                        
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label">销售状态</label>
                                <select class="form-select" name="sales_status" id="statusSelect">
                                    <option value="待上架" <?php echo $sale['sales_status'] === '待上架' ? 'selected' : ''; ?>>待上架</option>
                                    <option value="已上架" <?php echo $sale['sales_status'] === '已上架' ? 'selected' : ''; ?>>已上架</option>
                                    <option value="已售出" <?php echo $sale['sales_status'] === '已售出' ? 'selected' : ''; ?>>已售出</option>
                                    <option value="退货中" <?php echo $sale['sales_status'] === '退货中' ? 'selected' : ''; ?>>退货中</option>
                                    <option value="已退货" <?php echo $sale['sales_status'] === '已退货' ? 'selected' : ''; ?>>已退货</option>
                                </select>
                            </div>
                            
                            <div class="col-md-4 mb-3">
                                <label class="form-label">实际售价</label>
                                <div class="input-group">
                                    <span class="input-group-text">¥</span>
                                    <input type="number" class="form-control" name="sale_price" 
                                           step="0.01" min="0" value="<?php echo $sale['sale_price'] ?? $sale['listing_price']; ?>">
                                </div>
                            </div>
                            
                            <div class="col-md-4 mb-3">
                                <label class="form-label">售出日期</label>
                                <input type="date" class="form-control" 
                                       value="<?php echo $sale['sale_date'] ? date('Y-m-d', strtotime($sale['sale_date'])) : date('Y-m-d'); ?>" 
                                       <?php echo $sale['sales_status'] !== '已售出' ? 'disabled' : ''; ?>>
                            </div>
                            
                            <div class="col-12 mb-3">
                                <label class="form-label">客户信息</label>
                                <input type="text" class="form-control" name="customer_info" 
                                       value="<?php echo htmlspecialchars($sale['customer_info'] ?? ''); ?>">
                            </div>
                            
                            <div class="col-12">
                                <div class="d-grid">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-check-circle me-1"></i>更新状态
                                    </button>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
                
                <!-- 销售备注 -->
                <?php if ($sale['sales_notes']): ?>
                    <div class="info-card">
                        <h4 class="mb-4"><i class="bi bi-chat-text me-2"></i>销售备注</h4>
                        <p class="mb-0"><?php echo nl2br(htmlspecialchars($sale['sales_notes'])); ?></p>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- 侧边栏 -->
            <div class="col-md-4">
                <!-- 成本与利润 -->
                <div class="info-card mb-4">
                    <h4 class="mb-4"><i class="bi bi-calculator me-2"></i>成本与利润</h4>
                    
                    <div class="mb-3">
                        <p class="mb-1">采购成本：</p>
                        <h5 class="text-danger">¥<?php echo number_format($purchase_cost, 2); ?></h5>
                    </div>
                    
                    <div class="mb-3">
                        <p class="mb-1">修复成本：</p>
                        <h5 class="text-danger">¥<?php echo number_format($repair_cost, 2); ?></h5>
                    </div>
                    
                    <div class="mb-3">
                        <p class="mb-1">总成本：</p>
                        <h5 class="text-danger fw-bold">¥<?php echo number_format($total_cost, 2); ?></h5>
                    </div>
                    
                    <hr>
                    
                    <div class="mb-3">
                        <p class="mb-1">实际售价：</p>
                        <h5 class="text-success">
                            <?php if ($sale['sale_price']): ?>
                                ¥<?php echo number_format($sale['sale_price'], 2); ?>
                            <?php else: ?>
                                <span class="text-muted">未售出</span>
                            <?php endif; ?>
                        </h5>
                    </div>
                    
                    <?php if ($sale['sales_status'] === '已售出' && $sale['sale_price']): ?>
                        <div class="mb-3">
                            <p class="mb-1">毛利润：</p>
                            <h5 class="<?php echo $profit >= 0 ? 'profit-positive' : 'profit-negative'; ?>">
                                ¥<?php echo number_format($profit, 2); ?>
                                (<?php echo $total_cost > 0 ? round(($profit / $total_cost) * 100, 2) : 0; ?>%)
                            </h5>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- 时间线 -->
                <div class="info-card">
                    <h4 class="mb-4"><i class="bi bi-clock-history me-2"></i>时间线</h4>
                    
                    <div class="timeline">
                        <div class="timeline-item mb-3">
                            <div class="timeline-icon bg-primary">
                                <i class="bi bi-calendar-check"></i>
                            </div>
                            <div class="timeline-content">
                                <h6>创建时间</h6>
                                <p class="text-muted mb-0"><?php echo date('Y-m-d H:i', strtotime($sale['created_at'])); ?></p>
                            </div>
                        </div>
                        
                        <?php if ($sale['sale_date']): ?>
                            <div class="timeline-item mb-3">
                                <div class="timeline-icon bg-success">
                                    <i class="bi bi-cash"></i>
                                </div>
                                <div class="timeline-content">
                                    <h6>售出时间</h6>
                                    <p class="text-muted mb-0"><?php echo date('Y-m-d H:i', strtotime($sale['sale_date'])); ?></p>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- 快速操作 -->
                <div class="info-card">
                    <h4 class="mb-4"><i class="bi bi-lightning me-2"></i>快速操作</h4>
                    <div class="d-grid gap-2">
                        <a href="../purchase/detail.php?id=<?php echo $sale['item_id']; ?>" 
                           class="btn btn-outline-primary">
                            <i class="bi bi-eye me-1"></i>查看项目详情
                        </a>
                        <button class="btn btn-outline-success" onclick="window.print()">
                            <i class="bi bi-printer me-1"></i>打印销售单
                        </button>
                        <?php if ($sale['sales_status'] === '已售出'): ?>
                            <a href="../finance/records.php?item_id=<?php echo $sale['item_id']; ?>" 
                               class="btn btn-outline-info">
                                <i class="bi bi-cash-stack me-1"></i>查看财务记录
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // 状态选择变化时，自动设置售出日期
        document.getElementById('statusSelect').addEventListener('change', function() {
            const saleDateField = document.querySelector('input[type="date"]');
            if (this.value === '已售出') {
                saleDateField.disabled = false;
                saleDateField.value = '<?php echo date('Y-m-d'); ?>';
            } else {
                saleDateField.disabled = true;
            }
        });
    </script>
    
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</body>
</html>