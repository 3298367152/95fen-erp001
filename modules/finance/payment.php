<?php
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../config/database.php';
checkPermission(['admin', 'finance']);

$auth = new Auth();
$user = $auth->getCurrentUser();
$conn = getDBConnection();

$error = '';
$success = '';

// 获取待打款项目
$stmt = $conn->prepare("
    SELECT pi.*, 
           COALESCE(pi.negotiated_price, pi.expected_price) as payment_amount
    FROM purchase_items pi
    WHERE pi.status = 'approved'
    AND NOT EXISTS (
        SELECT 1 FROM financial_records fr 
        WHERE fr.item_id = pi.id 
        AND fr.record_type = '采购支出' 
        AND fr.payment_status = '已支付'
    )
    ORDER BY pi.updated_at ASC
");
$stmt->execute();
$pending_payments = $stmt->get_result();

// 处理打款操作
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $item_id = $_POST['item_id'] ?? 0;
    $amount = $_POST['amount'] ?? 0;
    $payment_method = $_POST['payment_method'] ?? '银行转账';
    $transaction_no = $_POST['transaction_no'] ?? '';
    $notes = $_POST['notes'] ?? '';
    
    if (!$item_id || $amount <= 0) {
        $error = "请填写完整信息";
    } else {
        $conn->begin_transaction();
        try {
            // 生成交易单号
            if (empty($transaction_no)) {
                $transaction_no = 'PAY' . date('YmdHis') . str_pad($item_id, 6, '0', STR_PAD_LEFT);
            }
            
            // 记录财务支出
            $stmt = $conn->prepare("
                INSERT INTO financial_records 
                (item_id, record_type, amount, payment_method, payment_status, transaction_no, notes, created_by)
                VALUES (?, '采购支出', ?, ?, '已支付', ?, ?, ?)
            ");
            $stmt->bind_param("idsssi", $item_id, $amount, $payment_method, $transaction_no, $notes, $user['id']);
            $stmt->execute();
            
            // 更新项目状态
            $update_stmt = $conn->prepare("
                UPDATE purchase_items 
                SET status = 'ordered', current_step = '采购下单', updated_at = NOW()
                WHERE id = ?
            ");
            $update_stmt->bind_param("i", $item_id);
            $update_stmt->execute();
            
            $conn->commit();
            
            $success = "打款成功！项目已更新为采购下单状态";
            $auth->logAction($user['id'], '财务打款', "为项目 {$item_id} 打款 {$amount} 元");
            
            // 发送通知给采购人员
            $purchase_users = $conn->query("SELECT id FROM users WHERE role IN ('admin', 'manager', 'staff')");
            while ($purchase_user = $purchase_users->fetch_assoc()) {
                $auth->sendNotification(
                    $purchase_user['id'],
                    '项目已打款',
                    "项目 {$item_id} 已打款，请进行采购下单",
                    'info',
                    "/modules/purchase/detail.php?id={$item_id}"
                );
            }
            
            // 刷新页面
            header("Location: payment.php?success=" . urlencode($success));
            exit();
            
        } catch (Exception $e) {
            $conn->rollback();
            $error = "打款失败：" . $e->getMessage();
        }
    }
}

$success_msg = $_GET['success'] ?? '';
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>财务打款 - 95分搬砖ERP系统</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <style>
        body {
            background-color: #f8f9fa;
        }
        .main-content {
            padding: 20px;
        }
        .payment-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
        }
        .amount-badge {
            font-size: 1.2rem;
            padding: 8px 15px;
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../includes/header.php'; ?>
    
    <div class="main-content">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="/index.php">首页</a></li>
                <li class="breadcrumb-item"><a href="records.php">财务管理</a></li>
                <li class="breadcrumb-item active">财务打款</li>
            </ol>
        </nav>
        
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="bi bi-cash-coin me-2"></i>财务打款</h2>
            <a href="records.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i>返回财务记录
            </a>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <?php if ($success_msg): ?>
            <div class="alert alert-success"><?php echo htmlspecialchars($success_msg); ?></div>
        <?php endif; ?>
        
        <div class="row">
            <!-- 待打款列表 -->
            <div class="col-md-8">
                <div class="payment-card">
                    <h4 class="mb-4"><i class="bi bi-hourglass-split me-2"></i>待打款项目</h4>
                    
                    <?php if ($pending_payments->num_rows > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>项目编号</th>
                                        <th>商品名称</th>
                                        <th>打款金额</th>
                                        <th>审核通过时间</th>
                                        <th>操作</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php while ($item = $pending_payments->fetch_assoc()): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($item['item_code']); ?></strong></td>
                                        <td><?php echo htmlspecialchars(mb_substr($item['item_name'], 0, 30)); ?></td>
                                        <td>
                                            <span class="badge bg-danger amount-badge">
                                                ¥<?php echo number_format($item['payment_amount'], 2); ?>
                                            </span>
                                        </td>
                                        <td><?php echo date('Y-m-d', strtotime($item['updated_at'])); ?></td>
                                        <td>
                                            <button class="btn btn-sm btn-success" 
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#paymentModal"
                                                    data-item-id="<?php echo $item['id']; ?>"
                                                    data-item-code="<?php echo htmlspecialchars($item['item_code']); ?>"
                                                    data-amount="<?php echo $item['payment_amount']; ?>">
                                                <i class="bi bi-cash me-1"></i>打款
                                            </button>
                                            <a href="../purchase/detail.php?id=<?php echo $item['id']; ?>" 
                                               class="btn btn-sm btn-outline-primary ms-1">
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
                            <h5 class="mt-3">暂无待打款项目</h5>
                            <p class="text-muted">所有项目都已完成打款</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- 统计信息 -->
            <div class="col-md-4">
                <div class="payment-card mb-4">
                    <h4 class="mb-4"><i class="bi bi-bar-chart me-2"></i>统计信息</h4>
                    
                    <?php
                    // 计算待打款总额
                    $total_stmt = $conn->prepare("
                        SELECT COUNT(*) as count, SUM(COALESCE(negotiated_price, expected_price)) as total
                        FROM purchase_items
                        WHERE status = 'approved'
                        AND id NOT IN (
                            SELECT item_id FROM financial_records 
                            WHERE record_type = '采购支出' AND payment_status = '已支付'
                        )
                    ");
                    $total_stmt->execute();
                    $total_result = $total_stmt->get_result()->fetch_assoc();
                    ?>
                    
                    <div class="text-center">
                        <div class="mb-3">
                            <p class="text-muted mb-1">待打款项目数</p>
                            <h2 class="text-warning"><?php echo $total_result['count']; ?>个</h2>
                        </div>
                        <div class="mb-3">
                            <p class="text-muted mb-1">待打款总额</p>
                            <h2 class="text-danger">¥<?php echo number_format($total_result['total'] ?? 0, 2); ?></h2>
                        </div>
                        <div class="mb-3">
                            <p class="text-muted mb-1">今日已打款</p>
                            <h2 class="text-success">
                                <?php
                                $today_stmt = $conn->prepare("
                                    SELECT COUNT(*) as count, SUM(amount) as total
                                    FROM financial_records
                                    WHERE record_type = '采购支出' 
                                    AND DATE(created_at) = CURDATE()
                                ");
                                $today_stmt->execute();
                                $today_result = $today_stmt->get_result()->fetch_assoc();
                                echo '¥' . number_format($today_result['total'] ?? 0, 2);
                                ?>
                            </h2>
                        </div>
                    </div>
                </div>
                
                <!-- 最近打款记录 -->
                <div class="payment-card">
                    <h4 class="mb-4"><i class="bi bi-clock-history me-2"></i>最近打款记录</h4>
                    
                    <?php
                    $recent_stmt = $conn->prepare("
                        SELECT fr.*, pi.item_code
                        FROM financial_records fr
                        JOIN purchase_items pi ON fr.item_id = pi.id
                        WHERE fr.record_type = '采购支出'
                        ORDER BY fr.created_at DESC
                        LIMIT 5
                    ");
                    $recent_stmt->execute();
                    $recent_payments = $recent_stmt->get_result();
                    ?>
                    
                    <?php if ($recent_payments->num_rows > 0): ?>
                        <div class="list-group list-group-flush">
                            <?php while ($record = $recent_payments->fetch_assoc()): ?>
                                <div class="list-group-item">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div>
                                            <h6 class="mb-1"><?php echo htmlspecialchars($record['item_code']); ?></h6>
                                            <small class="text-muted"><?php echo htmlspecialchars($record['payment_method']); ?></small>
                                        </div>
                                        <div class="text-end">
                                            <div class="text-danger fw-bold">
                                                -¥<?php echo number_format($record['amount'], 2); ?>
                                            </div>
                                            <small class="text-muted">
                                                <?php echo date('m-d H:i', strtotime($record['created_at'])); ?>
                                            </small>
                                        </div>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-muted text-center py-3">暂无打款记录</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <!-- 打款模态框 -->
    <div class="modal fade" id="paymentModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">确认打款</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">项目编号</label>
                                <input type="text" class="form-control" id="modal_item_code" readonly>
                                <input type="hidden" name="item_id" id="modal_item_id">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">打款金额 <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text">¥</span>
                                    <input type="number" class="form-control" name="amount" 
                                           id="modal_amount" step="0.01" min="0" required>
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">支付方式 <span class="text-danger">*</span></label>
                                <select class="form-select" name="payment_method" required>
                                    <option value="银行转账" selected>银行转账</option>
                                    <option value="支付宝">支付宝</option>
                                    <option value="微信支付">微信支付</option>
                                    <option value="现金">现金</option>
                                    <option value="其他">其他</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">交易单号</label>
                                <input type="text" class="form-control" name="transaction_no" 
                                       placeholder="留空自动生成">
                                <small class="text-muted">银行流水号、支付宝/微信交易号等</small>
                            </div>
                            <div class="col-12 mb-3">
                                <label class="form-label">备注</label>
                                <textarea class="form-control" name="notes" rows="3"></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                        <button type="submit" class="btn btn-success">确认打款</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <script>
        // 打款模态框数据绑定
        const paymentModal = document.getElementById('paymentModal');
        if (paymentModal) {
            paymentModal.addEventListener('show.bs.modal', function(event) {
                const button = event.relatedTarget;
                document.getElementById('modal_item_id').value = button.dataset.itemId;
                document.getElementById('modal_item_code').value = button.dataset.itemCode;
                document.getElementById('modal_amount').value = button.dataset.amount;
            });
        }
        
        // 自动生成交易单号
        document.querySelector('input[name="transaction_no"]').addEventListener('focus', function() {
            if (!this.value) {
                this.value = 'PAY' + new Date().toISOString().replace(/[-:T.]/g, '').slice(0, 14) + 
                           String(Math.floor(Math.random() * 1000)).padStart(3, '0');
            }
        });
    </script>
    
    <?php include __DIR__ . '/../../includes/footer.php'; ?>
</body>
</html>