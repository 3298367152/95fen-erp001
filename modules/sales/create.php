<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';
checkPermission(['admin', 'sales']);

$auth = new Auth();
$user = $auth->getCurrentUser();
$conn = getDBConnection();

$error = '';
$success = '';
$item_id = $_GET['item_id'] ?? 0;

// 如果提供了项目ID，获取项目信息
$item = null;
if ($item_id) {
    $stmt = $conn->prepare("SELECT * FROM purchase_items WHERE id = ?");
    $stmt->bind_param("i", $item_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $item = $result->fetch_assoc();
    if (!$item) {
        $error = "项目不存在";
        $item_id = 0;
    }
}

// 处理表单提交
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $item_id = $_POST['item_id'] ?? 0;
    $sales_channel = $_POST['sales_channel'] ?? '得物';
    $listing_price = $_POST['listing_price'] ?? 0;
    $sales_notes = $_POST['sales_notes'] ?? '';
    $customer_info = $_POST['customer_info'] ?? '';
    
    if (!$item_id) {
        $error = "请选择商品";
    } elseif ($listing_price <= 0) {
        $error = "挂牌价格必须大于0";
    } else {
        try {
            // 检查是否已经存在销售记录
            $check_stmt = $conn->prepare("SELECT id FROM sales_records WHERE item_id = ? AND sales_status != '已退货'");
            $check_stmt->bind_param("i", $item_id);
            $check_stmt->execute();
            if ($check_stmt->get_result()->num_rows > 0) {
                $error = "该项目已存在销售记录";
            } else {
                // 插入销售记录
                $stmt = $conn->prepare("
                    INSERT INTO sales_records 
                    (item_id, sales_channel, listing_price, sales_status, sales_notes, customer_info, created_by) 
                    VALUES (?, ?, ?, '待上架', ?, ?, ?)
                ");
                $stmt->bind_param("isdssi", $item_id, $sales_channel, $listing_price, $sales_notes, $customer_info, $user['id']);
                
                if ($stmt->execute()) {
                    // 更新项目状态
                    $update_stmt = $conn->prepare("
                        UPDATE purchase_items 
                        SET status = 'selling', current_step = '选择销售渠道', updated_at = NOW() 
                        WHERE id = ?
                    ");
                    $update_stmt->bind_param("i", $item_id);
                    $update_stmt->execute();
                    
                    $success = "销售记录创建成功！";
                    $auth->logAction($user['id'], '创建销售记录', "为项目 {$item_id} 创建销售记录");
                    
                    // 重定向到销售列表
                    header("Location: list.php?success=" . urlencode($success));
                    exit();
                } else {
                    $error = "创建失败：" . $conn->error;
                }
            }
        } catch (Exception $e) {
            $error = "数据库错误：" . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>创建销售记录 - 95分搬砖ERP系统</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <style>
        body {
            background-color: #f8f9fa;
        }
        .main-content {
            padding: 20px;
        }
        .form-container {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 0 15px rgba(0,0,0,0.1);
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
                <li class="breadcrumb-item active">创建销售记录</li>
            </ol>
        </nav>
        
        <h2 class="mb-4"><i class="bi bi-cart-plus me-2"></i>创建销售记录</h2>
        
        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        
        <div class="form-container">
            <form method="POST" action="">
                <div class="row">
                    <?php if ($item): ?>
                        <!-- 显示选中的商品信息 -->
                        <div class="col-12 mb-4">
                            <div class="card">
                                <div class="card-header bg-light">
                                    <h5 class="mb-0">商品信息</h5>
                                </div>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-md-6">
                                            <p><strong>项目编号：</strong><?php echo htmlspecialchars($item['item_code']); ?></p>
                                            <p><strong>商品名称：</strong><?php echo htmlspecialchars($item['item_name']); ?></p>
                                        </div>
                                        <div class="col-md-6">
                                            <p><strong>商品类型：</strong><?php echo htmlspecialchars($item['item_type']); ?></p>
                                            <p><strong>当前状态：</strong><span class="badge bg-info"><?php echo htmlspecialchars($item['current_step']); ?></span></p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <input type="hidden" name="item_id" value="<?php echo $item['id']; ?>">
                        </div>
                    <?php else: ?>
                        <!-- 选择商品 -->
                        <div class="col-12 mb-3">
                            <label class="form-label">选择商品 <span class="text-danger">*</span></label>
                            <select class="form-select" name="item_id" required>
                                <option value="">请选择商品</option>
                                <?php
                                // 查询已修复完成且未销售的商品
                                $stmt = $conn->prepare("
                                    SELECT pi.* 
                                    FROM purchase_items pi
                                    WHERE pi.status = 'repaired' 
                                    AND pi.id NOT IN (
                                        SELECT item_id FROM sales_records WHERE sales_status != '已退货'
                                    )
                                    ORDER BY pi.created_at DESC
                                ");
                                $stmt->execute();
                                $items_result = $stmt->get_result();
                                while ($row = $items_result->fetch_assoc()):
                                ?>
                                <option value="<?php echo $row['id']; ?>" <?php echo $item_id == $row['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($row['item_code'] . ' - ' . $row['item_name']); ?>
                                </option>
                                <?php endwhile; ?>
                            </select>
                            <small class="text-muted">仅显示修复完成且未销售的商品</small>
                        </div>
                    <?php endif; ?>
                    
                    <div class="col-md-6 mb-3">
                        <label class="form-label">销售渠道 <span class="text-danger">*</span></label>
                        <select class="form-select" name="sales_channel" required>
                            <option value="得物" selected>得物</option>
                            <option value="淘宝">淘宝</option>
                            <option value="闲鱼">闲鱼</option>
                            <option value="其他">其他</option>
                        </select>
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label class="form-label">挂牌价格 <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text">¥</span>
                            <input type="number" class="form-control" name="listing_price" 
                                   step="0.01" min="0" required value="<?php echo $item ? ($item['negotiated_price'] ?? $item['expected_price']) : ''; ?>">
                        </div>
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label class="form-label">客户信息（可选）</label>
                        <input type="text" class="form-control" name="customer_info" 
                               placeholder="客户姓名/联系方式">
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label class="form-label">预计上架时间</label>
                        <input type="date" class="form-control" 
                               value="<?php echo date('Y-m-d', strtotime('+1 day')); ?>">
                        <small class="text-muted">系统默认明天上架</small>
                    </div>
                    
                    <div class="col-12 mb-4">
                        <label class="form-label">销售备注</label>
                        <textarea class="form-control" name="sales_notes" rows="4" 
                                  placeholder="填写销售备注，如特殊要求、注意事项等..."></textarea>
                    </div>
                    
                    <div class="col-12">
                        <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                            <a href="list.php" class="btn btn-secondary me-md-2">
                                <i class="bi bi-arrow-left me-1"></i>返回列表
                            </a>
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-check-circle me-1"></i>创建销售记录
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
        
        <!-- 商品成本估算 -->
        <?php if ($item): ?>
            <div class="mt-4">
                <div class="card">
                    <div class="card-header bg-light">
                        <h5 class="mb-0">成本估算</h5>
                    </div>
                    <div class="card-body">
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
                        $cost_stmt->bind_param("i", $item['id']);
                        $cost_stmt->execute();
                        $cost_result = $cost_stmt->get_result()->fetch_assoc();
                        
                        $purchase_cost = $cost_result['purchase_cost'] ?? 0;
                        $repair_cost = $cost_result['repair_cost'] ?? 0;
                        $total_cost = $purchase_cost + $repair_cost;
                        ?>
                        <div class="row">
                            <div class="col-md-3">
                                <p><strong>采购成本：</strong><span class="text-danger">¥<?php echo number_format($purchase_cost, 2); ?></span></p>
                            </div>
                            <div class="col-md-3">
                                <p><strong>修复成本：</strong><span class="text-danger">¥<?php echo number_format($repair_cost, 2); ?></span></p>
                            </div>
                            <div class="col-md-3">
                                <p><strong>总成本：</strong><span class="text-danger fw-bold">¥<?php echo number_format($total_cost, 2); ?></span></p>
                            </div>
                            <div class="col-md-3">
                                <p><strong>建议售价：</strong><span class="text-success fw-bold">¥<?php echo number_format($total_cost * 1.3, 2); ?></span></p>
                                <small class="text-muted">（按30%利润率估算）</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
    
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</body>
</html>