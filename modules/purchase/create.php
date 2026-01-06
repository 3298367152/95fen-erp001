<?php
require_once __DIR__ . '/../../includes/auth.php';
checkPermission(['admin', 'manager', 'staff']);

$auth = new Auth();
$user = $auth->getCurrentUser();
$conn = getDBConnection();

$error = '';
$success = '';

// 生成项目编号
function generateItemCode() {
    return 'PRO-' . date('Ymd') . '-' . strtoupper(substr(md5(microtime()), 0, 6));
}

// 处理表单提交
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $item_code = $_POST['item_code'] ?? generateItemCode();
    $item_name = $_POST['item_name'] ?? '';
    $item_type = $_POST['item_type'] ?? '其他';
    $expected_price = $_POST['expected_price'] ?? 0;
    $offer_price = $_POST['offer_price'] ?? 0;
    $source = $_POST['source'] ?? '';
    $notes = $_POST['notes'] ?? '';
    
    // 验证数据
    if (empty($item_name)) {
        $error = '商品名称不能为空';
    } elseif ($expected_price <= 0) {
        $error = '预期价格必须大于0';
    } else {
        try {
            $stmt = $conn->prepare("
                INSERT INTO purchase_items (
                    item_code, item_name, item_type, expected_price, 
                    offer_price, source, purchase_notes, created_by, status, current_step
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', '采购提交')
            ");
            
            $stmt->bind_param("sssddssi", 
                $item_code,
                $item_name,
                $item_type,
                $expected_price,
                $offer_price,
                $source,
                $notes,
                $user['id']
            );
            
            if ($stmt->execute()) {
                $item_id = $conn->insert_id;
                $success = '采购项目创建成功！项目编号：' . $item_code;
                
                // 记录日志
                $auth->logAction($user['id'], '创建采购项目', "创建项目：{$item_name} (ID: {$item_id})");
                
                // 发送通知给审核人员
                $auditors = $conn->query("SELECT id FROM users WHERE role IN ('audit', 'admin', 'manager')");
                while ($auditor = $auditors->fetch_assoc()) {
                    $auth->sendNotification(
                        $auditor['id'],
                        '新采购项目待审核',
                        "新采购项目：{$item_name} 已提交，等待审核",
                        'info',
                        "/modules/audit/review.php?id={$item_id}"
                    );
                }
                
                // 重定向到详情页
                header("Location: detail.php?id={$item_id}&success=" . urlencode($success));
                exit();
            } else {
                $error = '创建失败：' . $conn->error;
            }
        } catch (Exception $e) {
            $error = '数据库错误：' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>新建采购 - 95分搬砖ERP系统</title>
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
        document.title = "新建采购 - 95分搬砖ERP系统";
        
        // 更新主内容区域
        document.querySelector('.main-content').innerHTML = `
            <nav class="navbar navbar-expand-lg navbar-light rounded">
                <div class="container-fluid">
                    <div class="d-flex justify-content-between align-items-center w-100">
                        <span class="navbar-brand">新建采购项目</span>
                        <a href="list.php" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-left me-1"></i>返回列表
                        </a>
                    </div>
                </div>
            </nav>
            
            <div class="row">
                <div class="col-md-8 mx-auto">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-plus-circle me-2"></i>采购项目信息</h5>
                        </div>
                        <div class="card-body">
                            <?php if ($error): ?>
                                <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                            <?php endif; ?>
                            
                            <form method="POST" action="">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">项目编号</label>
                                        <input type="text" class="form-control" name="item_code" 
                                               value="<?php echo htmlspecialchars(generateItemCode()); ?>" readonly>
                                        <small class="text-muted">系统自动生成</small>
                                    </div>
                                    
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">商品名称 <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="item_name" required>
                                    </div>
                                    
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">商品类型</label>
                                        <select class="form-select" name="item_type">
                                            <option value="房地产">房地产</option>
                                            <option value="商业批发">商业批发</option>
                                            <option value="其他" selected>其他</option>
                                        </select>
                                    </div>
                                    
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">来源</label>
                                        <input type="text" class="form-control" name="source">
                                    </div>
                                    
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">预期价格 <span class="text-danger">*</span></label>
                                        <div class="input-group">
                                            <span class="input-group-text">¥</span>
                                            <input type="number" class="form-control" name="expected_price" 
                                                   step="0.01" min="0" required>
                                        </div>
                                    </div>
                                    
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">报价</label>
                                        <div class="input-group">
                                            <span class="input-group-text">¥</span>
                                            <input type="number" class="form-control" name="offer_price" 
                                                   step="0.01" min="0">
                                        </div>
                                    </div>
                                    
                                    <div class="col-12 mb-3">
                                        <label class="form-label">采购备注</label>
                                        <textarea class="form-control" name="notes" rows="3"></textarea>
                                    </div>
                                    
                                    <div class="col-12">
                                        <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                                            <button type="reset" class="btn btn-secondary me-md-2">
                                                <i class="bi bi-arrow-clockwise me-1"></i>重置
                                            </button>
                                            <button type="submit" class="btn btn-primary">
                                                <i class="bi bi-check-circle me-1"></i>提交采购
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                    
                    <div class="alert alert-info mt-3">
                        <h6><i class="bi bi-info-circle me-2"></i>采购流程说明</h6>
                        <ol class="mb-0">
                            <li>提交采购后进入审核流程</li>
                            <li>依次经过：采购审核 → 运营审核 → 销售部审核 → 修复部审核 → 财务审核</li>
                            <li>所有审核通过后，财务将进行打款</li>
                            <li>收到货品后进行仓库质检</li>
                        </ol>
                    </div>
                </div>
            </div>
        `;
    </script>
</body>
</html>