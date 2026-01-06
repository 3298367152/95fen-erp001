<?php
require_once 'includes/auth.php';

if (!$auth->isLoggedIn()) {
    header('Location: modules/auth/login.php');
    exit();
}

// 根据角色跳转到不同的仪表板
$role = $_SESSION['role'];
switch ($role) {
    case 'admin':
        header('Location: modules/admin/dashboard.php');
        break;
    case 'finance':
        header('Location: modules/finance/dashboard.php');
        break;
    case 'repair':
        header('Location: modules/repair/dashboard.php');
        break;
    case 'sales':
        header('Location: modules/sales/dashboard.php');
        break;
    case 'audit':
        header('Location: modules/audit/dashboard.php');
        break;
    default:
        header('Location: modules/dashboard/index.php');
}
exit();
?>