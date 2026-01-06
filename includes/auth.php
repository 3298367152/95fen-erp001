<?php
session_start();
require_once 'config/database.php';

class Auth {
    private $conn;
    
    public function __construct() {
        $this->conn = getDBConnection();
    }
    
    // 用户登录
    public function login($username, $password) {
        $md5_password = md5($password);
        
        $stmt = $this->conn->prepare("SELECT * FROM users WHERE username = ? AND password = ? AND status = 1");
        $stmt->bind_param("ss", $username, $md5_password);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            
            // 更新最后登录时间
            $update_stmt = $this->conn->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
            $update_stmt->bind_param("i", $user['id']);
            $update_stmt->execute();
            
            // 设置会话
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['realname'] = $user['realname'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['department'] = $user['department'];
            
            // 记录登录日志
            $this->logAction($user['id'], '用户登录', '登录系统');
            
            return ['success' => true, 'user' => $user];
        }
        
        return ['success' => false, 'message' => '用户名或密码错误'];
    }
    
    // 用户登出
    public function logout() {
        if (isset($_SESSION['user_id'])) {
            $this->logAction($_SESSION['user_id'], '用户登出', '退出系统');
        }
        
        session_destroy();
        return true;
    }
    
    // 检查是否登录
    public function isLoggedIn() {
        return isset($_SESSION['user_id']);
    }
    
    // 检查权限
    public function hasPermission($required_role) {
        if (!$this->isLoggedIn()) {
            return false;
        }
        
        $user_role = $_SESSION['role'];
        
        // 管理员拥有所有权限
        if ($user_role === 'admin') {
            return true;
        }
        
        // 如果是数组，检查用户角色是否在数组中
        if (is_array($required_role)) {
            return in_array($user_role, $required_role);
        }
        
        // 如果是字符串，直接比较
        return $user_role === $required_role;
    }
    
    // 获取当前用户信息
    public function getCurrentUser() {
        if (!$this->isLoggedIn()) {
            return null;
        }
        
        $stmt = $this->conn->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->bind_param("i", $_SESSION['user_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        
        return $result->fetch_assoc();
    }
    
    // 记录系统日志
    public function logAction($user_id, $action, $details = '') {
        $ip_address = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        
        $stmt = $this->conn->prepare("INSERT INTO system_logs (user_id, action, details, ip_address) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("isss", $user_id, $action, $details, $ip_address);
        $stmt->execute();
        
        return $stmt->insert_id;
    }
    
    // 发送通知
    public function sendNotification($user_id, $title, $message, $type = 'info', $link = null) {
        $stmt = $this->conn->prepare("INSERT INTO notifications (user_id, title, message, type, link) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("issss", $user_id, $title, $message, $type, $link);
        return $stmt->execute();
    }
}

// 创建全局Auth实例
$auth = new Auth();

// 权限检查函数
function checkPermission($required_role, $redirect = true) {
    global $auth;
    
    if (!$auth->hasPermission($required_role)) {
        if ($redirect) {
            header('Location: /modules/auth/login.php?error=permission_denied');
            exit();
        }
        return false;
    }
    
    return true;
}

// CSRF保护
function generateCSRFToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validateCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}
?>