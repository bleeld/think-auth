-- ============================================
-- Auth Policy 增强功能 - 测试数据
-- ============================================
-- 说明：此脚本用于快速创建测试策略，方便功能验证
-- 使用前请确保已执行 create_policy_tables.sql
-- ============================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- --------------------------------------------
-- 测试数据 1：时效性策略 - 工作时间访问限制
-- --------------------------------------------
INSERT INTO `auth_policy` 
(`name`, `type`, `target_type`, `target_id`, `config`, `priority`, `status`, `create_time`) 
VALUES 
('工作时间访问限制', 1, 1, 1, 
'{
  "strategy": "time_limit",
  "time_slots": ["09:00-18:00"],
  "weekdays": [1,2,3,4,5],
  "max_usage": 0
}', 
100, 1, NOW());

-- --------------------------------------------
-- 测试数据 2：时效性策略 - 限时活动权限
-- --------------------------------------------
INSERT INTO `auth_policy` 
(`name`, `type`, `target_type`, `target_id`, `config`, `priority`, `status`, `start_time`, `end_time`, `create_time`) 
VALUES 
('限时活动权限（2024年五一活动）', 1, 2, 1, 
'{
  "strategy": "time_limit",
  "valid_from": "2024-05-01 00:00:00",
  "valid_to": "2024-05-07 23:59:59",
  "max_usage": 100
}', 
90, 1, '2024-05-01 00:00:00', '2024-05-07 23:59:59', NOW());

-- --------------------------------------------
-- 测试数据 3：IP限制策略 - 内网访问白名单
-- --------------------------------------------
INSERT INTO `auth_policy` 
(`name`, `type`, `target_type`, `target_id`, `config`, `priority`, `status`, `create_time`) 
VALUES 
('内网访问白名单', 2, 1, 1, 
'{
  "strategy": "ip_restriction",
  "whitelist": ["192.168.1.0/24", "10.0.0.0/8", "172.16.0.0/12"],
  "port_whitelist": [80, 443, 8080]
}', 
80, 1, NOW());

-- --------------------------------------------
-- 测试数据 4：IP限制策略 - 禁止特定IP访问
-- --------------------------------------------
INSERT INTO `auth_policy` 
(`name`, `type`, `target_type`, `target_id`, `config`, `priority`, `status`, `create_time`) 
VALUES 
('禁止恶意IP访问', 2, 1, 1, 
'{
  "strategy": "ip_restriction",
  "blacklist": ["192.168.1.100", "10.0.0.50"],
  "port_blacklist": [22, 3389]
}', 
70, 1, NOW());

-- --------------------------------------------
-- 测试数据 5：口令策略 - 临时访问令牌
-- --------------------------------------------
INSERT INTO `auth_policy` 
(`name`, `type`, `target_type`, `target_id`, `config`, `priority`, `status`, `end_time`, `create_time`) 
VALUES 
('临时访问令牌-AUDIT2024', 3, 1, 1, 
'{
  "strategy": "token_auth",
  "token_type": "simple",
  "token_value": "AUDIT2024",
  "expires_at": "2024-12-31 23:59:59",
  "max_usage": 10,
  "used_count": 0,
  "bind_user_id": null
}', 
60, 1, '2024-12-31 23:59:59', NOW());

-- --------------------------------------------
-- 测试数据 6：个性化授权 - 为特定用户添加临时权限
-- --------------------------------------------
INSERT INTO `auth_policy` 
(`name`, `type`, `target_type`, `target_id`, `config`, `priority`, `status`, `end_time`, `create_time`) 
VALUES 
('张三的临时管理权限', 4, 3, 123, 
'{
  "strategy": "custom_grant",
  "grant_type": "user",
  "grant_ids": [123],
  "temporary": true,
  "expires_at": "2024-04-30 23:59:59"
}', 
50, 1, '2024-04-30 23:59:59', NOW());

-- --------------------------------------------
-- 测试数据 7：个性化授权 - 为用户组添加临时权限
-- --------------------------------------------
INSERT INTO `auth_policy` 
(`name`, `type`, `target_type`, `target_id`, `config`, `priority`, `status`, `end_time`, `create_time`) 
VALUES 
('实习生用户组临时权限', 4, 2, 5, 
'{
  "strategy": "custom_grant",
  "grant_type": "group",
  "grant_ids": [5, 6],
  "temporary": true,
  "expires_at": "2024-06-30 23:59:59"
}', 
50, 1, '2024-06-30 23:59:59', NOW());

-- --------------------------------------------
-- 测试数据 8：组合策略 - 工作时间 + IP限制
-- --------------------------------------------
-- 注意：这是两个独立的策略，通过相同的 target 关联
INSERT INTO `auth_policy` 
(`name`, `type`, `target_type`, `target_id`, `config`, `priority`, `status`, `create_time`) 
VALUES 
('财务系统访问限制-时间', 1, 1, 10, 
'{
  "strategy": "time_limit",
  "time_slots": ["09:00-17:00"],
  "weekdays": [1,2,3,4,5]
}', 
40, 1, NOW());

INSERT INTO `auth_policy` 
(`name`, `type`, `target_type`, `target_id`, `config`, `priority`, `status`, `create_time`) 
VALUES 
('财务系统访问限制-IP', 2, 1, 10, 
'{
  "strategy": "ip_restriction",
  "whitelist": ["192.168.10.0/24"]
}', 
40, 1, NOW());

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================
-- 验证插入的数据
-- ============================================
SELECT 
    id,
    name,
    CASE type 
        WHEN 1 THEN '时效性'
        WHEN 2 THEN '网络层'
        WHEN 3 THEN '口令'
        WHEN 4 THEN '个性化'
    END as strategy_type,
    CASE target_type 
        WHEN 1 THEN '规则'
        WHEN 2 THEN '用户组'
        WHEN 3 THEN '用户'
    END as target_type_name,
    target_id,
    priority,
    status,
    create_time
FROM auth_policy
ORDER BY priority ASC, id ASC;

-- ============================================
-- 使用说明
-- ============================================
-- 1. 执行此脚本前，请先执行 create_policy_tables.sql
-- 2. 根据实际情况修改 target_id（规则ID、用户组ID、用户ID）
-- 3. 测试完成后，可以使用以下SQL清理测试数据：
--    DELETE FROM auth_policy WHERE name LIKE '%测试%' OR name LIKE '%临时%';
-- ============================================
