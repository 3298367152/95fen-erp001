<?php
require_once __DIR__ . '/../includes/auth.php';
checkPermission(['admin', 'manager', 'staff', 'finance', 'repair', 'sales', 'audit']);

$auth = new Auth();
$user = $auth->getCurrentUser();
$conn = getDBConnection();

$error = '';
$success = '';

// 处理个人信息更新
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    
    if ($action === 'update_profile') {
        $realname = $_POST['realname'] ?? '';
        $email = $_POST['email'] ?? '';
        $department = $_POST['department'] ?? '';
        $position = $_POST['position'] ?? '';
        
        if (empty($realname)) {
            $error = '真实姓名不能为空';
        } else {
            $stmt = $conn->prepare("
                UPDATE users 
                SET realname = ?, email = ?, department = ?, position = ?
                WHERE id = ?
            ");
            $stmt->bind_param("ssssi", $realname, $email, $department, $position, $user['id']);
            
            if ($stmt->execute()) {
                // 更新会话中的信息
                $_SESSION['realname'] = $realname;
                $_SESSION['department'] = $department;
                
                $success = '个人信息更新成功！';
                $auth->logAction($user['id'], '更新个人信息', '修改个人资料');
            } else {
                $error = '更新失败：' . $conn->error;
            }
        }
        
    } elseif ($action === 'change_password') {
        $current_password = $_POST['current_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        
        if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
            $error = '请填写所有密码字段';
        } elseif ($new_password !== $confirm_password) {
            $error = '新密码和确认密码不一致';
        } else {
            // 验证当前密码
            $check_stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
            $check_stmt->bind_param("i", $user['id']);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result()->fetch_assoc();
            
            if (md5($current_password) !== $check_result['password']) {
                $error = '当前密码不正确';
            } else {
                $stmt = $conn->prepare("UPDATE users SET password = MD5(?) WHERE id = ?");
                $stmt->bind_param("si", $new_password, $user['id']);
                
                if ($stmt->execute()) {
                    $success = '密码修改成功！下次登录请使用新密码';
                    $auth->logAction($user['id'], '修改密码', '用户修改登录密码');
                } else {
                    $error = '密码修改失败';
                }
            }
        }
    }
}

// 重新获取用户信息
$user = $auth->getCurrentUser();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>个人资料 - 95分搬砖ERP系统</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
</head>
<body>
    <?php include __DIR__ . '/../dashboard/index.php'; ?>
    
    <script>
        // 移除活跃菜单
        document.querySelectorAll('.nav-link').forEach(link => {
            link.classList.remove('active');
        });
        
        // 更新页面标题
        document.title = "个人资料 - 95分搬砖ERP系统";
        
        // 更新主内容区域
        document.querySelector('.main-content').innerHTML = `
            <nav class="navbar navbar-expand-lg navbar-light rounded">
                <div class="container-fluid">
                    <div class="d-flex justify-content-between align-items-center w-100">
                        <span class="navbar-brand">个人资料</span>
                        <a href="/index.php" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-left me-1"></i>返回首页
                        </a>
                    </div>
                </div>
            </nav>
            
            <?php if ($error): ?>
                <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>
            
            <div class="row">
                <!-- 个人信息 -->
                <div class="col-md-6">
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-person-circle me-2"></i>基本信息</h5>
                        </div>
                        <div class="card-body">
                            <form method="POST" action="">
                                <input type="hidden" name="action" value="update_profile">
                                
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">用户名</label>
                                        <input type="text" class="form-control" value="<?php echo htmlspecialchars($user['username']); ?>" readonly>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">角色</label>
                                        <?php
                                        $role_badge = '';
                                        switch ($user['role']) {
                                            case 'admin': $role_badge = 'bg-danger'; break;
                                            case 'manager': $role_badge = 'bg-warning'; break;
                                            case 'finance': $role_badge = 'bg-success'; break;
                                            case 'repair': $role_badge = 'bg-info'; break;
                                            case 'sales': $role_badge = 'bg-primary'; break;
                                            case 'audit': $role_badge = 'bg-purple'; break;
                                            default: $role_badge = 'bg-secondary';
                                        }
                                        ?>
                                        <input type="text" class="form-control" 
                                               value="<?php echo htmlspecialchars($user['role']); ?>" 
                                               style="border-left: 4px solid var(--bs-<?php echo $user['role']; ?>)" readonly>
                                    </div>
                                    
                                    <div class="col-12 mb-3">
                                        <label class="form-label">真实姓名 <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="realname" 
                                               value="<?php echo htmlspecialchars($user['realname']); ?>" required>
                                    </div>
                                    
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">邮箱</label>
                                        <input type="email" class="form-control" name="email" 
                                               value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">部门</label>
                                        <input type="text" class="form-control" name="department" 
                                               value="<?php echo htmlspecialchars($user['department'] ?? ''); ?>">
                                    </div>
                                    <div class="col-12 mb-3">
                                        <label class="form-label">职位</label>
                                        <input type="text" class="form-control" name="position" 
                                               value="<?php echo htmlspecialchars($user['position'] ?? ''); ?>">
                                    </div>
                                    
                                    <div class="col-12">
                                        <div class="d-grid">
                                            <button type="submit" class="btn btn-primary">
                                                <i class="bi bi-check-circle me-1"></i>保存修改
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                
                <!-- 修改密码 -->
                <div class="col-md-6">
                    <div class="card mb-4">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-shield-lock me-2"></i>安全设置</h5>
                        </div>
                        <div class="card-body">
                            <form method="POST" action="">
                                <input type="hidden" name="action" value="change_password">
                                
                                <div class="mb-3">
                                    <label class="form-label">当前密码 <span class="text-danger">*</span></label>
                                    <input type="password" class="form-control" name="current_password" required>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">新密码 <span class="text-danger">*</span></label>
                                    <input type="password" class="form-control" name="new_password" required>
                                    <small class="text-muted">密码长度至少6位</small>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label">确认新密码 <span class="text-danger">*</span></label>
                                    <input type="password" class="form-control" name="confirm_password" required>
                                </div>
                                
                                <div class="d-grid">
                                    <button type="submit" class="btn btn-warning">
                                        <i class="bi bi-key me-1"></i>修改密码
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                    
                    <!-- 账户信息 -->
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-info-circle me-2"></i>账户信息</h5>
                        </div>
                        <div class="card-body">
                            <table class="table table-borderless table-sm">
                                <tr>
                                    <th width="40%">用户ID：</th>
                                    <td><?php echo $user['id']; ?></td>
                                </tr>
                                <tr>
                                    <th>账户状态：</th>
                                    <td>
                                        <?php if ($user['status']): ?>
                                            <span class="badge bg-success">正常</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger">禁用</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <tr>
                                    <th>最后登录：</th>
                                    <td>
                                        <?php if ($user['last_login']): ?>
                                            <?php echo date('Y-m-d H:i:s', strtotime($user['last_login'])); ?>
                                        <?php else: ?>
                                            <span class="text-muted">从未登录</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <tr>
                                    <th>注册时间：</th>
                                    <td><?php echo date('Y-m-d H:i:s', strtotime($user['created_at'])); ?></td>
                                </tr>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        `;
    </script>
</body>
</html>