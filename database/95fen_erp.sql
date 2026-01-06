CREATE DATABASE IF NOT EXISTS `erp_95fen` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `erp_95fen`;

-- 用户表
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `password` varchar(32) NOT NULL COMMENT 'MD5加密',
  `realname` varchar(50) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `department` varchar(50) DEFAULT NULL COMMENT '部门',
  `position` varchar(50) DEFAULT NULL COMMENT '职位',
  `role` enum('admin','manager','staff','finance','repair','sales','audit') DEFAULT 'staff',
  `status` tinyint(1) DEFAULT 1 COMMENT '1正常 0禁用',
  `last_login` datetime DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 初始管理员账号：admin / admin123
INSERT INTO `users` (`username`, `password`, `realname`, `email`, `department`, `position`, `role`, `status`) VALUES
('admin', 'e10adc3949ba59abbe56e057f20f883e', '系统管理员', 'admin@kk.ycptt.fun', '管理部', '系统管理员', 'admin', 1),
('manager', 'e10adc3949ba59abbe56e057f20f883e', '项目经理', 'manager@kk.ycptt.fun', '项目管理部', '项目经理', 'manager', 1);

-- 采购项目表
CREATE TABLE `purchase_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `item_code` varchar(50) NOT NULL COMMENT '项目编号',
  `item_name` varchar(200) NOT NULL COMMENT '商品名称',
  `item_type` enum('房地产','商业批发','其他') DEFAULT '其他',
  `source` varchar(200) DEFAULT NULL COMMENT '来源',
  `expected_price` decimal(10,2) DEFAULT NULL COMMENT '预期价格',
  `offer_price` decimal(10,2) DEFAULT NULL COMMENT '报价',
  `negotiated_price` decimal(10,2) DEFAULT NULL COMMENT '协商价格',
  `status` enum('pending','audit_1','audit_2','audit_3','audit_4','audit_5','rejected','approved','paid','ordered','received','qc_failed','qc_passed','repairing','repaired','selling','sold','completed','canceled') DEFAULT 'pending',
  `current_step` varchar(50) DEFAULT '采购提交' COMMENT '当前步骤',
  `purchase_notes` text DEFAULT NULL COMMENT '采购备注',
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `item_code` (`item_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 审核流程表
CREATE TABLE `audit_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `item_id` int(11) NOT NULL,
  `audit_type` enum('采购审核','运营审核','销售部审核','修复部审核','财务审核','二次审核','仓库质检','维修前质检','销售渠道质检') DEFAULT NULL,
  `auditor_id` int(11) DEFAULT NULL,
  `audit_result` enum('通过','不通过','待审核','重新审核') DEFAULT '待审核',
  `audit_notes` text DEFAULT NULL,
  `audit_time` datetime DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `item_id` (`item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 修复记录表
CREATE TABLE `repair_records` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `item_id` int(11) NOT NULL,
  `repair_type` varchar(100) DEFAULT NULL COMMENT '修复类型',
  `repair_description` text DEFAULT NULL COMMENT '修复描述',
  `repair_cost` decimal(10,2) DEFAULT 0.00 COMMENT '修复成本',
  `repair_status` enum('待修复','修复中','修复完成','质检不通过','重新修复') DEFAULT '待修复',
  `repair_staff` int(11) DEFAULT NULL COMMENT '修复人员',
  `repair_start` datetime DEFAULT NULL,
  `repair_end` datetime DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `item_id` (`item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 销售记录表
CREATE TABLE `sales_records` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `item_id` int(11) NOT NULL,
  `sales_channel` enum('得物','淘宝','闲鱼','其他') DEFAULT '其他',
  `listing_price` decimal(10,2) DEFAULT NULL COMMENT '挂牌价',
  `sale_price` decimal(10,2) DEFAULT NULL COMMENT '实际售价',
  `sales_status` enum('待上架','已上架','已售出','退货中','已退货') DEFAULT '待上架',
  `sale_date` datetime DEFAULT NULL,
  `customer_info` text DEFAULT NULL COMMENT '客户信息',
  `sales_notes` text DEFAULT NULL COMMENT '销售备注',
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `item_id` (`item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 财务记录表
CREATE TABLE `financial_records` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `item_id` int(11) DEFAULT NULL,
  `record_type` enum('采购支出','修复支出','销售收入','其他收入','其他支出') DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL,
  `payment_method` varchar(50) DEFAULT NULL COMMENT '支付方式',
  `payment_status` enum('待支付','已支付','已退款','支付失败') DEFAULT '待支付',
  `transaction_no` varchar(100) DEFAULT NULL COMMENT '交易单号',
  `notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `item_id` (`item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 系统日志表
CREATE TABLE `system_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `details` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 消息通知表
CREATE TABLE `notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `title` varchar(200) NOT NULL,
  `message` text NOT NULL,
  `type` enum('info','warning','success','error') DEFAULT 'info',
  `is_read` tinyint(1) DEFAULT 0,
  `link` varchar(500) DEFAULT NULL,
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;