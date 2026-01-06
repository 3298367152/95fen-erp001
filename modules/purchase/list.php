<?php
require_once __DIR__ . '/../../includes/auth.php';
checkPermission(['admin', 'manager', 'staff']);

$auth = new Auth();
$user = $auth->getCurrentUser();
$conn = getDBConnection();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>采购管理 - 95分搬砖ERP系统</title>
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
        document.title = "采购管理 - 95分搬砖ERP系统";
        
        // 更新主内容区域
        document.querySelector('.main-content').innerHTML = `
            <nav class="navbar navbar-expand-lg navbar-light rounded">
                <div class="container-fluid">
                    <span class="navbar-brand">采购管理</span>
                </div>
            </nav>
            
            <div class="row mb-4">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <div class="d-flex justify-content-between align-items-center">
                                <h5 class="mb-0"><i class="bi bi-list me-2"></i>采购项目列表</h5>
                                <a href="create.php" class="btn btn-primary">
                                    <i class="bi bi-plus-circle me-1"></i>新建采购
                                </a>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>项目编号</th>
                                            <th>商品名称</th>
                                            <th>类型</th>
                                            <th>预期价格</th>
                                            <th>当前状态</th>
                                            <th>创建时间</th>
                                            <th>操作</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $stmt = $conn->prepare("SELECT * FROM purchase_items ORDER BY created_at DESC");
                                        $stmt->execute();
                                        $items = $stmt->get_result();
                                        
                                        if ($items->num_rows === 0):
                                        ?>
                                        <tr>
                                            <td colspan="7" class="text-center text-muted py-4">
                                                <i class="bi bi-inbox fs-1"></i>
                                                <p class="mt-2">暂无采购项目</p>
                                                <a href="create.php" class="btn btn-primary">创建第一个采购项目</a>
                                            </td>
                                        </tr>
                                        <?php
                                        else:
                                            while ($item = $items->fetch_assoc()):
                                                $status_badge = '';
                                                $status_text = '';
                                                switch ($item['status']) {
                                                    case 'pending': 
                                                        $status_badge = 'bg-secondary'; 
                                                        $status_text = '待提交';
                                                        break;
                                                    case 'audit_1': 
                                                        $status_badge = 'bg-warning'; 
                                                        $status_text = '采购审核';
                                                        break;
                                                    case 'audit_2': 
                                                        $status_badge = 'bg-warning'; 
                                                        $status_text = '运营审核';
                                                        break;
                                                    case 'audit_3': 
                                                        $status_badge = 'bg-warning'; 
                                                        $status_text = '销售部审核';
                                                        break;
                                                    case 'audit_4': 
                                                        $status_badge = 'bg-warning'; 
                                                        $status_text = '修复部审核';
                                                        break;
                                                    case 'audit_5': 
                                                        $status_badge = 'bg-warning'; 
                                                        $status_text = '财务审核';
                                                        break;
                                                    case 'approved': 
                                                        $status_badge = 'bg-success'; 
                                                        $status_text = '审核通过';
                                                        break;
                                                    case 'rejected': 
                                                        $status_badge = 'bg-danger'; 
                                                        $status_text = '审核不通过';
                                                        break;
                                                    default: 
                                                        $status_badge = 'bg-light text-dark'; 
                                                        $status_text = $item['status'];
                                                }
                                        ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($item['item_code']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($item['item_name']); ?></td>
                                            <td><?php echo htmlspecialchars($item['item_type']); ?></td>
                                            <td>¥<?php echo number_format($item['expected_price'] ?? 0, 2); ?></td>
                                            <td><span class="badge <?php echo $status_badge; ?>"><?php echo $status_text; ?></span></td>
                                            <td><?php echo date('Y-m-d', strtotime($item['created_at'])); ?></td>
                                            <td>
                                                <a href="detail.php?id=<?php echo $item['id']; ?>" 
                                                   class="btn btn-sm btn-outline-primary">
                                                    <i class="bi bi-eye"></i> 查看
                                                </a>
                                            </td>
                                        </tr>
                                        <?php 
                                            endwhile;
                                        endif;
                                        ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        `;
    </script>
</body>
</html>