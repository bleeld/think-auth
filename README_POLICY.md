# Auth Policy 增强功能使用指南

## 📚 目录

- [功能概述](#功能概述)
- [安装部署](#安装部署)
- [快速开始](#快速开始)
- [策略类型详解](#策略类型详解)
- [API 参考](#api-参考)
- [实际应用场景](#实际应用场景)
- [常见问题](#常见问题)

---

## 功能概述

Auth Policy 是 bleeld/think-auth 插件的增强功能模块，提供了灵活、可扩展的高级鉴权策略。

### 核心特性

✅ **4种核心策略**
- 时效性控制（有效期、时间段、星期、使用次数）
- IP/端口限制（白名单、黑名单、CIDR格式）
- 口令验证（OTP、临时令牌、授权码）
- 个性化授权（针对特定用户/用户组的临时授权）

✅ **策略叠加**
- 支持 AND/OR 逻辑组合
- 优先级排序
- 自动缓存优化

✅ **完整日志**
- 记录每次策略执行
- 便于审计和排查问题

---

## 安装部署

### 1. 执行数据库迁移

```bash
# 导入数据库脚本
mysql -u root -p your_database < vendor/bleeld/think-auth/database/create_policy_tables.sql
```

或者在 phpMyAdmin 中执行 `create_policy_tables.sql` 文件的内容。

### 2. 配置文件

配置文件已自动创建在：
```
vendor/bleeld/think-auth/config/auth_policy.php
```

如需自定义配置，可以在项目的 `config/` 目录下创建同名文件覆盖。

### 3. 验证安装

```php
// 在控制器中测试
use think\auth\Facade\AuthPolicy;

$result = AuthPolicy::check(1, 'admin/Index/index');
dump($result);
// 应该返回：['pass' => true, 'reasons' => []]
```

---

## 快速开始

### 示例 1：创建工作时间访问限制

```php
use think\auth\Facade\AuthPolicy;

// 创建策略
AuthPolicy::create([
    'name' => '工作时间访问限制',
    'type' => 1,  // 时效性策略
    'target_type' => 1,  // 规则级别
    'target_id' => 10,   // 规则ID
    'config' => [
        'strategy' => 'time_limit',
        'time_slots' => ['09:00-18:00'],  // 工作时间
        'weekdays' => [1,2,3,4,5],         // 周一到周五
    ],
    'priority' => 100,
]);
```

### 示例 2：生成临时访问令牌

```php
// 生成一个24小时有效的临时令牌
$token = AuthPolicy::generateToken([
    'name' => '临时访问令牌',
    'expires_at' => date('Y-m-d H:i:s', strtotime('+24 hours')),
    'max_usage' => 1,  // 只能使用1次
    'bind_user_id' => 123,  // 绑定到用户123
]);

echo "临时令牌：{$token}";
// 输出类似：临时令牌：A1B2C3D4
```

使用时，在请求中添加参数：
```
GET /api/data?auth_token=A1B2C3D4
```

或在 Header 中：
```
X-Auth-Token: A1B2C3D4
```

### 示例 3：IP 白名单限制

```php
AuthPolicy::create([
    'name' => '内网访问限制',
    'type' => 2,  // IP限制策略
    'target_type' => 1,  // 规则级别
    'target_id' => 15,   // 规则ID
    'config' => [
        'strategy' => 'ip_restriction',
        'whitelist' => [
            '192.168.1.0/24',  // 整个C段
            '10.0.0.1',        // 单个IP
        ],
    ],
    'priority' => 90,
]);
```

---

## 策略类型详解

### 1. 时效性控制策略（type=1）

**适用场景：**
- 工作时间内才能访问
- 活动期间开放权限
- 限制使用次数

**配置项：**

```json
{
  "strategy": "time_limit",
  "valid_from": "2024-01-01 00:00:00",
  "valid_to": "2024-12-31 23:59:59",
  "time_slots": ["09:00-18:00", "20:00-22:00"],
  "weekdays": [1,2,3,4,5],
  "max_usage": 100,
  "used_count": 0
}
```

| 字段 | 类型 | 说明 |
|------|------|------|
| valid_from | string | 生效开始时间 |
| valid_to | string | 生效结束时间 |
| time_slots | array | 允许的时间段 |
| weekdays | array | 允许的星期（1-7） |
| max_usage | int | 最大使用次数（0=不限制） |
| used_count | int | 已使用次数 |

---

### 2. IP/端口限制策略（type=2）

**适用场景：**
- 只允许内网访问
- 禁止某些IP访问
- 限制特定端口

**配置项：**

```json
{
  "strategy": "ip_restriction",
  "whitelist": ["192.168.1.0/24", "10.0.0.1"],
  "blacklist": ["192.168.1.100"],
  "port_whitelist": [80, 443],
  "port_blacklist": [22]
}
```

| 字段 | 类型 | 说明 |
|------|------|------|
| whitelist | array | IP白名单（支持CIDR） |
| blacklist | array | IP黑名单 |
| port_whitelist | array | 端口白名单 |
| port_blacklist | array | 端口黑名单 |

---

### 3. 口令验证策略（type=3）

**适用场景：**
- 临时分享链接
- 一次性访问令牌
- API 密钥验证

**配置项：**

```json
{
  "strategy": "token_auth",
  "token_type": "otp",
  "token_value": "ABC123",
  "expires_at": "2024-04-17 18:00:00",
  "max_usage": 1,
  "used_count": 0,
  "bind_user_id": null
}
```

| 字段 | 类型 | 说明 |
|------|------|------|
| token_type | string | 令牌类型（otp/simple） |
| token_value | string | 令牌值 |
| expires_at | string | 过期时间 |
| max_usage | int | 最大使用次数 |
| used_count | int | 已使用次数 |
| bind_user_id | int/null | 绑定的用户ID |

---

### 4. 个性化授权策略（type=4）

**适用场景：**
- 给特定用户临时权限
- 给用户组临时授权
- 活动期间的特殊权限

**配置项：**

```json
{
  "strategy": "custom_grant",
  "grant_type": "user",
  "grant_ids": [1, 2, 3],
  "temporary": true,
  "expires_at": "2024-04-20 23:59:59"
}
```

| 字段 | 类型 | 说明 |
|------|------|------|
| grant_type | string | 授权类型（user/group） |
| grant_ids | array | 授权对象ID数组 |
| temporary | bool | 是否为临时授权 |
| expires_at | string | 过期时间 |

---

## API 参考

### AuthPolicy::check()

检查用户是否有访问权限

```php
$result = AuthPolicy::check($userId, $ruleName, $logic);
```

**参数：**
- `$userId` (int): 用户ID
- `$ruleName` (string): 规则名称
- `$logic` (string): 策略组合逻辑（AND/OR），默认 'AND'

**返回：**
```php
[
    'pass' => true/false,
    'reasons' => ['原因1', '原因2'],
    'total_policies' => 3,
    'passed_count' => 3,
    'failed_count' => 0,
]
```

---

### AuthPolicy::create()

创建策略

```php
$result = AuthPolicy::create([
    'name' => '策略名称',
    'type' => 1,
    'target_type' => 1,
    'target_id' => 10,
    'config' => [...],
    'priority' => 100,
]);
```

**返回：**
```php
['id' => 1, 'message' => '策略创建成功']
```

---

### AuthPolicy::generateToken()

生成临时令牌

```php
$token = AuthPolicy::generateToken([
    'name' => '临时令牌',
    'expires_at' => '2024-04-17 18:00:00',
    'max_usage' => 1,
    'bind_user_id' => 123,
]);
```

**返回：** 令牌字符串（如 "A1B2C3D4"）

---

### AuthPolicy::batchGrant()

批量授权

```php
AuthPolicy::batchGrant([
    'rule_ids' => [1, 2, 3],
    'user_ids' => [10, 11, 12],
    'group_ids' => [5, 6],
    'expires_at' => '2024-04-20 23:59:59',
]);
```

---

### AuthPolicy::list()

获取策略列表

```php
$result = AuthPolicy::list([
    'status' => 1,
    'type' => 1,
], 1, 20);
```

**返回：**
```php
[
    'list' => [...],
    'total' => 100,
    'page' => 1,
    'page_size' => 20,
    'total_pages' => 5,
]
```

---

## 实际应用场景

### 场景 1：电商后台工作时间访问

```php
// 只允许在工作时间访问订单管理
AuthPolicy::create([
    'name' => '订单管理工作时间限制',
    'type' => 1,
    'target_type' => 1,
    'target_id' => 50,  // 订单管理规则ID
    'config' => [
        'time_slots' => ['09:00-18:00'],
        'weekdays' => [1,2,3,4,5],
    ],
    'priority' => 100,
]);
```

### 场景 2：财务系统内网访问

```php
// 财务系统只允许内网访问
AuthPolicy::create([
    'name' => '财务系统内网限制',
    'type' => 2,
    'target_type' => 1,
    'target_id' => 60,  // 财务系统规则ID
    'config' => [
        'whitelist' => [
            '192.168.0.0/16',
            '10.0.0.0/8',
        ],
    ],
    'priority' => 90,
]);
```

### 场景 3：临时分享报表

```php
// 生成一个临时分享链接
$token = AuthPolicy::generateToken([
    'name' => '销售报表分享',
    'expires_at' => date('Y-m-d H:i:s', strtotime('+7 days')),
    'max_usage' => 10,
]);

// 分享链接
$shareUrl = "https://example.com/report/sales?auth_token={$token}";
```

### 场景 4：活动期间特殊权限

```php
// 双11活动期间，给VIP用户组特殊权限
AuthPolicy::create([
    'name' => '双11 VIP特殊权限',
    'type' => 4,
    'target_type' => 2,  // 用户组级别
    'target_id' => 5,    // VIP用户组ID
    'config' => [
        'grant_type' => 'group',
        'grant_ids' => [5],
        'temporary' => true,
        'expires_at' => '2024-11-11 23:59:59',
    ],
    'priority' => 80,
]);
```

### 场景 5：多策略叠加

```php
// 重要系统：工作时间 + 内网 + 特定用户
// 策略1：工作时间
AuthPolicy::create([
    'name' => '重要系统-工作时间',
    'type' => 1,
    'target_type' => 1,
    'target_id' => 100,
    'config' => [
        'time_slots' => ['09:00-18:00'],
        'weekdays' => [1,2,3,4,5],
    ],
    'priority' => 100,
]);

// 策略2：内网限制
AuthPolicy::create([
    'name' => '重要系统-内网限制',
    'type' => 2,
    'target_type' => 1,
    'target_id' => 100,
    'config' => [
        'whitelist' => ['192.168.1.0/24'],
    ],
    'priority' => 90,
]);

// 策略3：特定用户
AuthPolicy::create([
    'name' => '重要系统-管理员',
    'type' => 4,
    'target_type' => 3,
    'target_id' => 1,
    'config' => [
        'grant_type' => 'user',
        'grant_ids' => [1, 2, 3],
    ],
    'priority' => 80,
]);

// 三个策略都必须通过（AND逻辑）
```

---

## 常见问题

### Q1: 如何禁用策略验证？

**A:** 在配置文件中设置：
```php
// config/auth_policy.php
return [
    'enable' => false,  // 禁用所有策略验证
];
```

或在 auth 配置中：
```php
// config/auth.php
return [
    'enable_policy' => false,
];
```

### Q2: 策略验证会影响性能吗？

**A:** 影响很小：
- 首次加载约 5-10ms
- 有缓存后 < 1ms
- 建议开启缓存（默认已开启）

### Q3: 如何查看策略执行日志？

**A:** 查询 `auth_policy_log` 表：
```sql
SELECT * FROM auth_policy_log 
WHERE user_id = 1 
ORDER BY create_time DESC 
LIMIT 100;
```

### Q4: 策略冲突怎么办？

**A:** 通过优先级解决：
- priority 数字越小，优先级越高
- AND 逻辑：所有策略都必须通过
- OR 逻辑：至少一个策略通过即可

### Q5: 如何清除策略缓存？

**A:** 
```php
// 清除特定用户的缓存
AuthPolicy::clearCache($userId, $ruleName);

// 或手动清除 Redis/Cache
Cache::delete('auth_policy_policies_xxx');
```

---

## 最佳实践

1. **合理使用优先级**
   - 安全相关策略：高优先级（1-50）
   - 业务相关策略：中优先级（51-100）
   - 辅助策略：低优先级（101-200）

2. **避免过多策略**
   - 单个规则不超过 10 个策略
   - 过多策略会影响可读性

3. **定期清理日志**
   ```sql
   DELETE FROM auth_policy_log 
   WHERE create_time < DATE_SUB(NOW(), INTERVAL 30 DAY);
   ```

4. **测试环境先验证**
   - 先在测试环境验证策略效果
   - 确认无误后再应用到生产环境

---

## 技术支持

如有问题，请：
1. 查看日志文件：`runtime/log/`
2. 检查策略配置是否正确
3. 联系开发团队

---

**版本**: 1.0.0  
**最后更新**: 2024-04-17  
**作者**: AI Assistant
