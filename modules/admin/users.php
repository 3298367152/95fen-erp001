<?php
require_once __DIR__ . '/../../includes/auth.php';
checkPermission(['admin']);

$auth = new Auth();
$user = $auth->getCurrentUser();
$conn = getDBConnection();

$error = '';
$success = '';

// 处理用户操作
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add_user') {
        $username = $_POST['username'] ?? '';
        $password = $_POST['password'] ?? '';
        $realname = $_POST['realname'] ?? '';
        $role = $_POST['role'] ?? 'staff';
        $department = $_POST['department'] ?? '';
        $position = $_POST['position'] ?? '';
        
        if (empty($username) || empty($password) || empty($realname)) {
            $error = '请填写完整信息';
        } else {
            try {
                $stmt = $conn->prepare("
                    INSERT INTO users (username, password, realname, role, department, position)
                    VALUES (?, MD5(?), ?, ?, ?, ?)
                ");
                $stmt->bind_param("ssssss", $username, $password, $realname, $role, $department, $position);
                
                if ($stmt->execute()) {
                    $success = '用户添加成功！';
                    $auth->logAction($user['id'], '添加用户', "添加用户：{$realname} ({$username})");
                } else {
                    $error = '添加失败：用户名可能已存在';
                }
            } catch (Exception $e) {
                $error = '添加失败：' . $e->getMessage();
            }
        }
        
    } elseif ($action === 'reset_password') {
        $user_id = $_POST['user_id'] ?? 0;
        $new_password = $_POST['new_password'] ?? '';
        
        if ($user_id && $new_password) {
            $stmt = $conn->prepare("UPDATE users SET password = MD5(?) WHERE id = ?");
            $stmt->bind_param("si", $new_password, $user_id);
            if ($stmt->execute()) {
                $success = '密码重置成功！';
                $auth->logAction($user['id'], '重置密码', "重置用户ID：{$user_id} 的密码");
            } else {
                $error = '密码重置失败';
            }
        }
        
    } elseif ($action === 'toggle_status') {
        $user_id = $_POST['user_id'] ?? 0;
        $status = $_POST['status'] ?? 0;
        
        if ($user_id) {
            $stmt = $conn->prepare("UPDATE users SET status = ? WHERE id = ?");
            $stmt->bind_param("ii", $status, $user_id);
            if ($stmt->execute()) {
                $status_text = $status ? '启用' : '禁用';
                $success = "用户{$status_text}成功！";
                $auth->logAction($user['id'], '修改用户状态', "将用户ID：{$user_id} 设为{$status_text}");
            }
        }
    }
}

// 获取用户列表
$users_stmt = $conn->prepare("SELECT * FROM users ORDER BY created_at DESC");
$users_stmt->execute();
$users = $users_stmt->get_result();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>用户管理 - 95分搬砖ERP系统</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
</head>
<body>
    <?php include __DIR__ . '/../dashboard/index.php'; ?>
    
    <script>
        // 设置管理菜单为活跃状态
        document.querySelectorAll('.nav-link').forEach(link => {
            link.classList.remove('active');
        });
        document.querySelector('a[href="../admin/users.php"]').classList.add('active');
        
        // 更新页面标题
        document.title = "用户管理 - 95分搬砖ERP系统";
        
        // 更新主内容区域
        document.querySelector('.main-content').innerHTML = `
            <nav class="navbar navbar-expand-lg navbar-light rounded">
                <div class="container-fluid">
                    <div class="d-flex justify-content-between align-items-center w-100">
                        <span class="navbar-brand">用户管理</span>
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">
                            <i class="bi bi-person-plus me-1"></i>添加用户
                        </button>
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
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bi bi-people me-2"></i>用户列表</h5>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>用户名</th>
                                            <th>真实姓名</th>
                                            <th>角色</th>
                                            <th>部门/职位</th>
                                            <th>状态</th>
                                            <th>最后登录</th>
                                            <th>创建时间</th>
                                            <th>操作</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while ($user_data = $users->fetch_assoc()): 
                                            $role_badge = '';
                                            switch ($user_data['role']) {
                                                case 'admin': $role_badge = 'bg-danger'; break;
                                                case 'manager': $role_badge = 'bg-warning'; break;
                                                case 'finance': $role_badge = 'bg-success'; break;
                                                case 'repair': $role_badge = 'bg-info'; break;
                                                case 'sales': $role_badge = 'bg-primary'; break;
                                                case 'audit': $role_badge = 'bg-purple'; break;
                                                default: $role_badge = 'bg-secondary';
                                            }
                                        ?>
                                        <tr>
                                            <td><?php echo $user_data['id']; ?></td>
                                            <td><strong><?php echo htmlspecialchars($user_data['username']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($user_data['realname']); ?></td>
                                            <td><span class="badge <?php echo $role_badge; ?>"><?php echo htmlspecialchars($user_data['role']); ?></span></td>
                                            <td>
                                                <small>
                                                    <?php echo htmlspecialchars($user_data['department'] ?? '-'); ?><br>
                                                    <?php echo htmlspecialchars($user_data['position'] ?? '-'); ?>
                                                </small>
                                            </td>
                                            <td>
                                                <?php if ($user_data['status']): ?>
                                                    <span class="badge bg-success">正常</span>
                                                <?php else: ?>
                                                    <span class="badge bg-danger">禁用</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($user_data['last_login']): ?>
                                                    <?php echo date('Y-m-d', strtotime($user_data['last_login'])); ?>
                                                <?php else: ?>
                                                    <span class="text-muted">从未登录</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo date('Y-m-d', strtotime($user_data['created_at'])); ?></td>
                                            <td>
                                                <div class="btn-group btn-group-sm">
                                                    <button class="btn btn-outline-warning" 
                                                            data-bs-toggle="modal" 
                                                            data-bs-target="#resetPasswordModal"
                                                            data-user-id="<?php echo $user_data['id']; ?>"
                                                            data-username="<?php echo htmlspecialchars($user_data['username']); ?>">
                                                        <i class="bi bi-key"></i>
                                                    </button>
                                                    <?php if ($user_data['id'] != $user['id']): ?>
                                                        <form method="POST" action="" class="d-inline">
                                                            <input type="hidden" name="action" value="toggle_status">
                                                            <input type="hidden" name="user_id" value="<?php echo $user_data['id']; ?>">
                                                            <input type="hidden" name="status" value="<?php echo $user_data['status'] ? 0 : 1; ?>">
                                                            <button type="submit" class="btn btn-outline-<?php echo $user_data['status'] ? 'danger' : 'success'; ?>">
                                                                <?php if ($user_data['status']): ?>
                                                                    <i class="bi bi-person-x"></i>
                                                                <?php else: ?>
                                                                    <i class="bi bi-person-check"></i>
                                                                <?php endif; ?>
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- 添加用户模态框 -->
            <div class="modal fade" id="addUserModal" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">添加用户</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <form method="POST" action="">
                            <input type="hidden" name="action" value="add_user">
                            <div class="modal-body">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">用户名 <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="username" required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">密码 <span class="text-danger">*</span></label>
                                        <input type="password" class="form-control" name="password" required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">真实姓名 <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="realname" required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">角色 <span class="text-danger">*</span></label>
                                        <select class="form-select" name="role" required>
                                            <option value="staff">员工</option>
                                            <option value="admin">管理员</option>
                                            <option value="manager">项目经理</option>
                                            <option value="finance">财务</option>
                                            <option value="repair">修复</option>
                                            <option value="sales">销售</option>
                                            <option value="audit">审核</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">部门</label>
                                        <input type="text" class="form-control" name="department">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">职位</label>
                                        <input type="text" class="form-control" name="position">
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                                <button type="submit" class="btn btn-primary">添加用户</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            
            <!-- 重置密码模态框 -->
            <div class="modal fade" id="resetPasswordModal" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">重置密码</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <form method="POST" action="">
                            <input type="hidden" name="action" value="reset_password">
                            <input type="hidden" name="user_id" id="reset_user_id">
                            <div class="modal-body">
                                <p>为用户 <strong id="reset_username"></strong> 重置密码</p>
                                <div class="mb-3">
                                    <label class="form-label">新密码 <span class="text-danger">*</span></label>
                                    <input type="password" class="form-control" name="new_password" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">确认新密码 <span class="text-danger">*</span></label>
                                    <input type="password" class="form-control" required>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                                <button type="submit" class="btn btn-warning">重置密码</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        `;
        
        // 初始化模态框
        const addUserModal = new bootstrap.Modal(document.getElementById('addUserModal'));
        const resetPasswordModal = new bootstrap.Modal(document.getElementById('resetPasswordModal'));
        
        // 重置密码模态框数据绑定
        document.querySelectorAll('[data-bs-target="#resetPasswordModal"]').forEach(button => {
            button.addEventListener('click', function() {
                document.getElementById('reset_user_id').value = this.dataset.userId;
                document.getElementById('reset_username').textContent = this.dataset.username;
            });
        });
    </script>
</body>
</html>