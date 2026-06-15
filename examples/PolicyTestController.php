<?php
/**
 * Auth Policy 测试控制器示例
 * 
 * 使用说明：
 * 1. 将此文件复制到 app/admin/controller/PolicyTest.php
 * 2. 访问对应的路由进行测试
 * 3. 测试完成后请删除此文件
 */

namespace app\admin\controller;

use think\auth\Facade\AuthPolicy;
use think\facade\Db;

class PolicyTest
{
    /**
     * 测试时效性策略
     */
    public function testTimeLimit()
    {
        try {
            // 创建工作时间访问限制策略
            $result = AuthPolicy::create([
                'name' => '测试-工作时间访问限制',
                'type' => 1,  // 时效性策略
                'target_type' => 1,  // 规则级别
                'target_id' => 1,   // 规则ID（请根据实际情况修改）
                'config' => [
                    'strategy' => 'time_limit',
                    'time_slots' => ['09:00-18:00'],  // 工作时间
                    'weekdays' => [1,2,3,4,5],         // 周一到周五
                    'max_usage' => 0,                   // 不限制使用次数
                ],
                'priority' => 100,
                'status' => 1,
            ]);
            
            return json([
                'code' => 1,
                'msg' => '策略创建成功',
                'data' => $result
            ]);
        } catch (\Exception $e) {
            return json([
                'code' => 0,
                'msg' => '策略创建失败：' . $e->getMessage()
            ]);
        }
    }
    
    /**
     * 测试 IP 限制策略
     */
    public function testIpRestriction()
    {
        try {
            // 创建 IP 白名单策略
            $result = AuthPolicy::create([
                'name' => '测试-内网IP白名单',
                'type' => 2,  // IP限制策略
                'target_type' => 1,  // 规则级别
                'target_id' => 1,   // 规则ID（请根据实际情况修改）
                'config' => [
                    'strategy' => 'ip_restriction',
                    'whitelist' => ['192.168.1.0/24', '10.0.0.1'],
                    'port_whitelist' => [80, 443, 8080],
                ],
                'priority' => 100,
                'status' => 1,
            ]);
            
            return json([
                'code' => 1,
                'msg' => '策略创建成功',
                'data' => $result
            ]);
        } catch (\Exception $e) {
            return json([
                'code' => 0,
                'msg' => '策略创建失败：' . $e->getMessage()
            ]);
        }
    }
    
    /**
     * 测试生成临时令牌
     */
    public function testGenerateToken()
    {
        try {
            // 生成一个24小时有效的临时令牌
            $token = AuthPolicy::generateToken([
                'name' => '测试-临时访问令牌',
                'token_type' => 'simple',
                'expires_at' => date('Y-m-d H:i:s', strtotime('+24 hours')),
                'max_usage' => 5,  // 最多使用5次
                'target_type' => 1,
                'target_id' => 1,
            ]);
            
            return json([
                'code' => 1,
                'msg' => '令牌生成成功',
                'data' => [
                    'token' => $token,
                    'usage_tip' => '请在请求中携带参数 auth_token=' . $token
                ]
            ]);
        } catch (\Exception $e) {
            return json([
                'code' => 0,
                'msg' => '令牌生成失败：' . $e->getMessage()
            ]);
        }
    }
    
    /**
     * 测试个性化授权
     */
    public function testCustomGrant()
    {
        try {
            // 为特定用户添加临时权限
            $result = AuthPolicy::create([
                'name' => '测试-用户临时授权',
                'type' => 4,  // 个性化授权
                'target_type' => 3,  // 用户级别
                'target_id' => 1,   // 用户ID（请根据实际情况修改）
                'config' => [
                    'strategy' => 'custom_grant',
                    'grant_type' => 'user',
                    'grant_ids' => [1, 2, 3],  // 授权给这些用户
                    'temporary' => true,
                    'expires_at' => date('Y-m-d H:i:s', strtotime('+7 days')),
                ],
                'priority' => 50,
                'status' => 1,
            ]);
            
            return json([
                'code' => 1,
                'msg' => '授权创建成功',
                'data' => $result
            ]);
        } catch (\Exception $e) {
            return json([
                'code' => 0,
                'msg' => '授权创建失败：' . $e->getMessage()
            ]);
        }
    }
    
    /**
     * 测试策略验证
     */
    public function testCheck($userId = 1, $ruleName = 'admin/Index/index')
    {
        try {
            // 检查用户的策略验证结果
            $result = AuthPolicy::check(intval($userId), $ruleName, 'AND');
            
            return json([
                'code' => 1,
                'msg' => '策略验证完成',
                'data' => [
                    'user_id' => $userId,
                    'rule_name' => $ruleName,
                    'pass' => $result['pass'],
                    'reasons' => $result['reasons'] ?? []
                ]
            ]);
        } catch (\Exception $e) {
            return json([
                'code' => 0,
                'msg' => '策略验证失败：' . $e->getMessage()
            ]);
        }
    }
    
    /**
     * 查看策略列表
     */
    public function listPolicies($page = 1, $pageSize = 20)
    {
        try {
            $result = AuthPolicy::list([], intval($page), intval($pageSize));
            
            return json([
                'code' => 1,
                'msg' => '获取成功',
                'data' => $result
            ]);
        } catch (\Exception $e) {
            return json([
                'code' => 0,
                'msg' => '获取失败：' . $e->getMessage()
            ]);
        }
    }
    
    /**
     * 批量授权测试
     */
    public function testBatchGrant()
    {
        try {
            // 批量为用户授权
            $result = AuthPolicy::batchGrant([
                'rule_ids' => [1, 2, 3],  // 规则ID列表
                'user_ids' => [10, 11, 12],  // 用户ID列表
                'expires_at' => date('Y-m-d H:i:s', strtotime('+30 days')),
                'priority' => 100,
            ]);
            
            return json([
                'code' => 1,
                'msg' => '批量授权成功',
                'data' => $result
            ]);
        } catch (\Exception $e) {
            return json([
                'code' => 0,
                'msg' => '批量授权失败：' . $e->getMessage()
            ]);
        }
    }
    
    /**
     * 清除策略缓存
     */
    public function clearCache($userId = 1, $ruleName = 'admin/Index/index')
    {
        try {
            AuthPolicy::clearCache(intval($userId), $ruleName);
            
            return json([
                'code' => 1,
                'msg' => '缓存清除成功',
                'data' => [
                    'user_id' => $userId,
                    'rule_name' => $ruleName
                ]
            ]);
        } catch (\Exception $e) {
            return json([
                'code' => 0,
                'msg' => '缓存清除失败：' . $e->getMessage()
            ]);
        }
    }
    
    /**
     * 查看策略执行日志
     */
    public function viewLogs($userId = null, $limit = 50)
    {
        try {
            $query = Db::name('auth_policy_log')
                ->order('create_time', 'desc')
                ->limit(intval($limit));
            
            if ($userId) {
                $query->where('user_id', intval($userId));
            }
            
            $logs = $query->select()->toArray();
            
            return json([
                'code' => 1,
                'msg' => '获取成功',
                'data' => [
                    'total' => count($logs),
                    'logs' => $logs
                ]
            ]);
        } catch (\Exception $e) {
            return json([
                'code' => 0,
                'msg' => '获取失败：' . $e->getMessage()
            ]);
        }
    }
    
    /**
     * 综合测试 - 创建多个策略并验证
     */
    public function comprehensiveTest()
    {
        $results = [];
        
        try {
            // 1. 创建时效性策略
            $timePolicy = AuthPolicy::create([
                'name' => '综合测试-时间策略',
                'type' => 1,
                'target_type' => 1,
                'target_id' => 1,
                'config' => [
                    'time_slots' => ['09:00-18:00'],
                    'weekdays' => [1,2,3,4,5],
                ],
                'priority' => 100,
            ]);
            $results[] = ['step' => '创建时间策略', 'success' => true, 'data' => $timePolicy];
            
            // 2. 创建 IP 限制策略
            $ipPolicy = AuthPolicy::create([
                'name' => '综合测试-IP策略',
                'type' => 2,
                'target_type' => 1,
                'target_id' => 1,
                'config' => [
                    'whitelist' => ['192.168.1.0/24'],
                ],
                'priority' => 100,
            ]);
            $results[] = ['step' => '创建IP策略', 'success' => true, 'data' => $ipPolicy];
            
            // 3. 生成临时令牌
            $token = AuthPolicy::generateToken([
                'name' => '综合测试-令牌',
                'expires_at' => date('Y-m-d H:i:s', strtotime('+1 hour')),
                'max_usage' => 3,
                'target_type' => 1,
                'target_id' => 1,
            ]);
            $results[] = ['step' => '生成令牌', 'success' => true, 'token' => $token];
            
            // 4. 验证策略
            $checkResult = AuthPolicy::check(1, 'test/rule');
            $results[] = ['step' => '策略验证', 'success' => true, 'result' => $checkResult];
            
            return json([
                'code' => 1,
                'msg' => '综合测试完成',
                'data' => $results
            ]);
            
        } catch (\Exception $e) {
            return json([
                'code' => 0,
                'msg' => '综合测试失败：' . $e->getMessage(),
                'data' => $results
            ]);
        }
    }
    
    /**
     * 清理测试数据
     */
    public function cleanupTestData()
    {
        try {
            // 删除所有名称包含"测试"的策略
            $deleted = Db::name('auth_policy')
                ->where('name', 'like', '%测试%')
                ->delete();
            
            // 清空策略日志（可选）
            // Db::name('auth_policy_log')->whereRaw('1=1')->delete();
            
            return json([
                'code' => 1,
                'msg' => '清理完成',
                'data' => [
                    'deleted_policies' => $deleted
                ]
            ]);
        } catch (\Exception $e) {
            return json([
                'code' => 0,
                'msg' => '清理失败：' . $e->getMessage()
            ]);
        }
    }
}
