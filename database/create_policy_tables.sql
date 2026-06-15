-- ============================================
-- Auth Policy 增强功能数据库迁移脚本
-- ============================================
-- 创建时间：2024-04-17
-- 说明：为 bleeld/think-auth 插件添加高级鉴权策略支持
-- ============================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- --------------------------------------------
-- 表 1：auth_policy（鉴权策略表）
-- --------------------------------------------
DROP TABLE IF EXISTS `auth_policy`;
CREATE TABLE `auth_policy` (
  `id` int(11) UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '策略ID',
  `name` varchar(100) NOT NULL COMMENT '策略名称',
  `type` tinyint(1) NOT NULL DEFAULT 1 COMMENT '策略类型：1=时效性，2=网络层，3=口令，4=个性化',
  `target_type` tinyint(1) NOT NULL DEFAULT 1 COMMENT '目标类型：1=规则，2=用户组，3=用户',
  `target_id` int(11) NOT NULL COMMENT '目标ID（规则ID/用户组ID/用户ID）',
  `config` text COMMENT '策略配置（JSON格式）',
  `priority` int(11) NOT NULL DEFAULT 100 COMMENT '优先级（数字越小优先级越高）',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '状态：1=启用，0=禁用',
  `start_time` datetime DEFAULT NULL COMMENT '策略生效开始时间',
  `end_time` datetime DEFAULT NULL COMMENT '策略生效结束时间',
  `create_time` datetime DEFAULT NULL COMMENT '创建时间',
  `update_time` datetime DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_target` (`target_type`, `target_id`),
  KEY `idx_status` (`status`),
  KEY `idx_time` (`start_time`, `end_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='鉴权策略表';

-- --------------------------------------------
-- 表 2：auth_policy_log（策略执行日志表）
-- --------------------------------------------
DROP TABLE IF EXISTS `auth_policy_log`;
CREATE TABLE `auth_policy_log` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '日志ID',
  `policy_id` int(11) NOT NULL COMMENT '策略ID',
  `user_id` int(11) NOT NULL COMMENT '用户ID',
  `rule_name` varchar(100) DEFAULT NULL COMMENT '规则名称',
  `action` varchar(50) NOT NULL COMMENT '动作：check/pass/deny',
  `result` tinyint(1) NOT NULL COMMENT '结果：1=通过，0=拒绝',
  `reason` varchar(255) DEFAULT NULL COMMENT '原因',
  `ip` varchar(50) DEFAULT NULL COMMENT 'IP地址',
  `port` int(11) DEFAULT NULL COMMENT '端口',
  `create_time` datetime DEFAULT NULL COMMENT '记录时间',
  PRIMARY KEY (`id`),
  KEY `idx_policy` (`policy_id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_time` (`create_time`),
  KEY `idx_result` (`result`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='策略执行日志表';

-- --------------------------------------------
-- 可选：修改 auth_rule 表添加策略关联字段
-- --------------------------------------------
-- 如果需要使用 policy_ids 字段快速关联策略，可以取消下面的注释
-- ALTER TABLE `auth_rule` 
-- ADD COLUMN `policy_ids` varchar(500) DEFAULT NULL COMMENT '关联的策略ID列表，逗号分隔' AFTER `status`;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================
-- 示例数据（可选，用于测试）
-- ============================================

-- 示例 1：工作时间访问限制策略（时效性）
INSERT INTO `auth_policy` (`name`, `type`, `target_type`, `target_id`, `config`, `priority`, `status`, `start_time`, `end_time`, `create_time`) VALUES
('工作时间访问限制', 1, 1, 1, '{"strategy":"time_limit","time_slots":["09:00-18:00"],"weekdays":[1,2,3,4,5],"max_usage":0}', 100, 1, '2024-01-01 00:00:00', '2024-12-31 23:59:59', NOW());

-- 示例 2：内网 IP 访问限制策略（网络层）
INSERT INTO `auth_policy` (`name`, `type`, `target_type`, `target_id`, `config`, `priority`, `status`, `create_time`) VALUES
('内网访问限制', 2, 1, 1, '{"strategy":"ip_restriction","whitelist":["192.168.1.0/24","10.0.0.0/8"],"blacklist":[]}', 90, 1, NOW());

-- 示例 3：临时授权令牌（口令验证）
INSERT INTO `auth_policy` (`name`, `type`, `target_type`, `target_id`, `config`, `priority`, `status`, `end_time`, `create_time`) VALUES
('临时访问令牌-ABC123', 3, 3, 1, '{"strategy":"token_auth","token_type":"otp","token_value":"ABC123","max_usage":1,"used_count":0}', 80, 1, '2024-04-20 23:59:59', NOW());

-- 示例 4：特定用户临时授权（个性化）
INSERT INTO `auth_policy` (`name`, `type`, `target_type`, `target_id`, `config`, `priority`, `status`, `end_time`, `create_time`) VALUES
('用户123临时授权', 4, 3, 123, '{"strategy":"custom_grant","grant_type":"user","grant_ids":[123],"temporary":true}', 70, 1, '2024-04-25 23:59:59', NOW());

-- ============================================
-- 迁移完成
-- ============================================
