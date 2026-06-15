<?php
declare (strict_types = 1);
/**
 * +----------------------------------------------------------------------
 * | think-auth [thinkphp6|thinkphp8] - 统一权限验证类
 * +----------------------------------------------------------------------
 * | FILE: Auth.php
 * | AUTHOR: DreamLee & AI Assistant
 * | DATETIME: 2026/04/18
 * | DESCRIPTION: 整合基础权限验证和高级策略验证的统一权限类
 * +----------------------------------------------------------------------
 */
namespace think;

use think\facade\Db;
use think\facade\Cache;
use think\facade\Session;
use think\facade\Request;
use think\facade\Log;
use think\util\Tools as AuthTools;

/**
 * 统一权限认证类
 * 
 * 功能特性：
 * 1. 基础权限验证：基于用户组的权限控制
 * 2. 高级策略验证：时间限制、IP限制、临时令牌、个性化授权
 * 3. 统一检查接口：同时验证基础权限和策略
 * 4. 策略管理：创建、更新、删除、查询策略
 */
class Auth
{
    /**
     * 对象实例
     */
    protected static $instance;

    /**
     * 默认配置
     */
    protected $config = [
        'auth_on'           => 1,                       // 权限开关
        'auth_type'         => 1,                       // 认证方式：1=实时认证，2=登录认证
        'auth_group'        => 'auth_group',            // 用户组表名
        'auth_group_access' => 'auth_group_access',     // 用户-用户组关系表名
        'auth_rule'         => 'auth_rule',             // 权限规则表名
        'auth_user'         => 'user',                  // 用户信息表名
        'auth_driver'       => 'session',               // 用户信息存储介质：session/cache
        'auth_pk'           => 'id',                    // 用户表主键字段名
        
        // 免验证配置
        'batch_no_auth_module'      => [],
        'batch_no_auth_controller'  => [],
        'batch_no_auth_action'      => [],
        'no_auth_method'            => [],
        
        // 免登录配置
        'batch_no_login_module'     => [],
        'batch_no_login_controller' => [],
        'batch_no_login_action'     => [],
        'no_login_method'           => [],
        
        // 超级管理员ID
        'auth_super_id'             => 1,
        
        // 策略验证配置
        'policy_enable'             => true,            // 是否启用策略验证
        'policy_default_logic'      => 'AND',           // 默认策略组合逻辑：AND/OR
        'policy_cache'              => [                // 策略缓存配置
            'enable' => true,
            'ttl'    => 300,
            'prefix' => 'auth_policy_',
        ],
        'policy_log'                => [                // 策略日志配置
            'enable'      => true,
            'table'       => 'auth_policy_log',
            'retain_days' => 30,
        ],
    ];

    /**
     * 存储驱动
     */
    protected $driver = 'session';

    /**
     * 构造函数
     */
    public function __construct()
    {
        // 获取并合并配置
        $config = config('auth');
        if ($config) {
            $this->config = array_merge($this->config, $config);
        }

        // 设置存储驱动
        if ($this->config['auth_driver']) {
            $this->driver = $this->config['auth_driver'];
        }
    }

    /**
     * 初始化（单例模式）
     */
    public static function instance($options = null)
    {
        if (is_null(self::$instance)) {
            self::$instance = new static($options);
        }
        return self::$instance;
    }

    // ========================================================================
    // 核心方法：统一权限检查（推荐使用）
    // ========================================================================

    /**
     * 统一权限检查 - 同时验证基础权限和策略
     * 
     * @param string|array $name 需要验证的规则列表
     * @param int $uid 用户ID
     * @param int $type 认证类型
     * @param string $mode 执行check的模式
     * @param string $relation 规则关系：'or' 或 'and'
     * @param int $authRelationWay 权限获取方式
     * @param string $policyLogic 策略组合逻辑：'AND' 或 'OR'
     * @return array ['pass' => bool, 'reason' => string, 'type' => string, 'details' => array]
     */
    public static function checkPermission(
        $name, 
        int $uid, 
        int $type = 1, 
        string $mode = 'url', 
        string $relation = 'or',
        int $authRelationWay = 0,
        string $policyLogic = 'AND'
    ): array {
        $auth = self::instance();
        
        // 1. 基础权限检查
        $baseAuthPass = $auth->check($name, $uid, $type, $mode, $relation, $authRelationWay);
        
        if (!$baseAuthPass) {
            return [
                'pass'   => false,
                'reason' => '基础权限验证失败：用户没有该规则的访问权限',
                'type'   => 'base_auth',
                'details' => [
                    'rule'    => is_array($name) ? implode(',', $name) : $name,
                    'user_id' => $uid,
                ],
            ];
        }
        
        // 2. 高级策略检查
        $ruleName = is_array($name) ? ($name[0] ?? '') : $name;
        
        if (!empty($ruleName) && ($auth->config['policy_enable'] ?? true)) {
            try {
                $policyResult = $auth->checkPolicies($uid, $ruleName, $policyLogic);
                
                if (!$policyResult['pass']) {
                    return [
                        'pass'   => false,
                        'reason' => '策略验证失败：' . implode('; ', $policyResult['reasons']),
                        'type'   => 'policy',
                        'details' => [
                            'rule'           => $ruleName,
                            'user_id'        => $uid,
                            'policy_details' => $policyResult,
                        ],
                    ];
                }
            } catch (\Exception $e) {
                // 策略验证异常，降级处理
                Log::error('Permission policy check error: ' . $e->getMessage());
                
                return [
                    'pass'   => true,  // 降级：允许访问
                    'reason' => '策略验证异常，已降级处理',
                    'type'   => 'policy_error',
                    'details' => [
                        'error'   => $e->getMessage(),
                        'rule'    => $ruleName,
                        'user_id' => $uid,
                    ],
                ];
            }
        }
        
        // 3. 全部通过
        return [
            'pass'   => true,
            'reason' => '权限验证通过',
            'type'   => 'success',
            'details' => [
                'rule'    => is_array($name) ? implode(',', $name) : $name,
                'user_id' => $uid,
            ],
        ];
    }

    // ========================================================================
    // 基础权限验证方法（原有功能）
    // ========================================================================

    /**
     * 检查权限（基础验证）
     */
    public function check($name, $uid, $type = null, $mode = 'url', $relation = 'or', $authRelationWay = 0)
    {
        if (!$this->config['auth_on']) {
            return true;
        }

        // 免权限前置验证
        if ($this->checkNoAuthNode($name, $uid, $type, $mode, $relation, $authRelationWay)) {
            return true;
        }

        // 判断认证类型
        if (!$type) {
            $type = $this->config['auth_type'];
        }

        // 获取用户需要验证的所有有效规则列表
        $authList = $this->getAuthList($uid, $type, $authRelationWay);
        
        if (is_string($name)) {
            $name = strtolower($name);
            if (strpos($name, ',') !== false) {
                $name = explode(',', $name);
            } else {
                $name = [$name];
            }
        }
        
        $list = []; // 保存验证通过的规则名
        
        if ('url' == $mode) {
            $REQUEST = unserialize(strtolower(serialize(Request::param())));
        }

        if (!empty($name)) {
            // 获取后端模块别名
            $manageModule = $this->getManageMoudleAlias();
            $name = array_map(function($item) use ($manageModule) {
                return preg_replace('/\b'.$manageModule.'(?=\/)/i', 'admin', $item);
            }, $name);
        }

        foreach ($authList as $auth) {
            $query = preg_replace('/^.+\?/U', '', $auth);
            if ('url' == $mode && $query != $auth) {
                parse_str($query, $param);
                $intersect = array_intersect_assoc($REQUEST, $param);
                $auth = preg_replace('/\?.*$/U', '', $auth);
                if (in_array($auth, $name) && $intersect == $param) {
                    $list[] = $auth;
                }
            } else {
                if (in_array($auth, $name)) {
                    $list[] = $auth;
                }
            }
        }
        
        if ('or' == $relation && !empty($list)) {
            return true;
        }
        
        $diff = array_diff($name, $list);
        if ('and' == $relation && empty($diff)) {
            return true;
        }
        
        return false;
    }

    /**
     * 获得权限列表
     */
    protected function getAuthList($uid, $type, $authRelationWay = 0)
    {
        static $_authList = [];
        $t = implode(',', (array)$type);
        
        if (isset($_authList[$uid . $t])) {
            return $_authList[$uid . $t];
        }
        
        // 返回cache/session中结果
        if (strtolower($this->driver) == "cache") {
            if (2 == $this->config['auth_type'] && Cache::has('_auth_list_' . $uid . $t)) {
                return Cache::get('_auth_list_' . $uid . $t);
            }
        } else if (strtolower($this->driver) == "session") {
            if (2 == $this->config['auth_type'] && Session::has('_auth_list_' . $uid . $t)) {
                return Session::get('_auth_list_' . $uid . $t);  
            }
        }
        
        // 根据authRelationWay分型获取权限节点
        if ($authRelationWay) {
            $ids = $this->getUserAllRulesByGroupRelation($uid, 0);
        } else {
            // 读取用户所属用户组
            $groups = $this->getGroups($uid);
            $ids = [];
            foreach ($groups as $g) {
                $ids = array_merge($ids, explode(',', trim($g['rules'], ',')));
            }
            $ids = array_unique($ids);
        }
        
        if (empty($ids)) {
            $_authList[$uid . $t] = [];
            return [];
        }
        
        $map = [
            ['type', '=', $type],
            ['id', 'in', $ids],
            ['status', '=', 9],
        ];
        
        // 读取用户组所有权限规则
        $rules = Db::name($this->config['auth_rule'])->where($map)->field('condition,name')->select();
        
        // 循环规则，判断结果
        $authList = [];
        foreach ($rules as $rule) {
            if (!empty($rule['condition'])) {
                // 根据condition进行验证
                $user = $this->getUserInfo($uid);
                $command = preg_replace('/\{(\w*?)\}/', '$user[\'\\1\']', $rule['condition']);
                $condition = '$condition=(' . $command . ');';
                @eval($condition);
                if ($condition) {
                    $authList[] = strtolower($rule['name']);
                }
            } else {
                // 只要存在就记录
                $authList[] = strtolower($rule['name']);
            }
        }
        
        $_authList[$uid . $t] = $authList;
        
        // 规则列表结果保存到cache/session
        if (2 == $this->config['auth_type']) {
            if (strtolower($this->driver) == "cache") {
                Cache::set('_auth_list_' . $uid . $t, $authList);                
            } else if (strtolower($this->driver) == "session") {
                Session::set('_auth_list_' . $uid . $t, $authList);  
            }
        }

        return array_unique($authList);
    }

    // ========================================================================
    // 高级策略验证方法（新增功能）
    // ========================================================================

    /**
     * 检查策略（高级验证）
     * 
     * @param int $userId 用户ID
     * @param string $ruleName 规则名称
     * @param string $logic 策略组合逻辑：AND/OR
     * @return array ['pass' => bool, 'reasons' => array, ...]
     */
    public function checkPolicies(int $userId, string $ruleName, string $logic = 'AND'): array
    {
        // 检查是否启用策略验证
        if (!($this->config['policy_enable'] ?? true)) {
            return ['pass' => true, 'reasons' => []];
        }
        
        // 1. 获取所有相关策略
        $policies = $this->getRelevantPolicies($userId, $ruleName);
        
        if (empty($policies)) {
            return ['pass' => true, 'reasons' => []];
        }
        
        // 2. 按优先级排序
        usort($policies, function($a, $b) {
            return ($a['priority'] ?? 100) <=> ($b['priority'] ?? 100);
        });
        
        // 3. 依次执行策略
        $results = [];
        $reasons = [];
        
        foreach ($policies as $policy) {
            try {
                $result = $this->executePolicy($policy, $userId, $ruleName);
                $results[] = $result['pass'];
                
                if (!$result['pass']) {
                    $reasons[] = "[{$policy['name']}] {$result['reason']}";
                }
            } catch (\Exception $e) {
                $errorMsg = "[{$policy['name']}] 策略执行异常：" . $e->getMessage();
                $results[] = false;
                $reasons[] = $errorMsg;
                Log::error('Auth policy execution error: ' . $errorMsg);
            }
        }
        
        // 4. 根据逻辑判断最终结果
        if ($logic === 'AND') {
            $pass = !in_array(false, $results, true);
        } else {
            $pass = in_array(true, $results, true);
        }
        
        return [
            'pass'           => $pass,
            'reasons'        => $reasons,
            'total_policies' => count($policies),
            'passed_count'   => count(array_filter($results)),
            'failed_count'   => count($results) - count(array_filter($results)),
        ];
    }

    /**
     * 获取相关策略
     */
    private function getRelevantPolicies(int $userId, string $ruleName): array
    {
        // 检查缓存
        $cacheConfig = $this->config['policy_cache'] ?? [];
        $useCache = $cacheConfig['enable'] ?? true;
        $cacheTtl = $cacheConfig['ttl'] ?? 300;
        $cachePrefix = $cacheConfig['prefix'] ?? 'auth_policy_';
        
        if ($useCache) {
            $cacheKey = $cachePrefix . 'policies_' . md5("{$userId}_{$ruleName}");
            $cached = Cache::get($cacheKey);
            
            if ($cached !== null) {
                return $cached;
            }
        }
        
        // 获取规则ID
        $ruleId = $this->getRuleIdByName($ruleName);
        
        // 获取用户所属的用户组ID
        $groupIds = $this->getUserGroupIds($userId);
        
        // 查询条件构建
        $currentTime = date('Y-m-d H:i:s');
        
        $policies = Db::name('auth_policy')
            ->where('status', 1)
            ->where(function($query) use ($ruleId, $groupIds, $userId) {
                // 规则级别策略
                if ($ruleId > 0) {
                    $query->whereOr(function($q) use ($ruleId) {
                        $q->where('target_type', 1)->where('target_id', $ruleId);
                    });
                }
                
                // 用户组级别策略
                if (!empty($groupIds)) {
                    $query->whereOr(function($q) use ($groupIds) {
                        $q->where('target_type', 2)->whereIn('target_id', $groupIds);
                    });
                }
                
                // 用户级别策略
                $query->whereOr(function($q) use ($userId) {
                    $q->where('target_type', 3)->where('target_id', $userId);
                });
            })
            ->where(function($query) use ($currentTime) {
                $query->where(function($q) use ($currentTime) {
                    $q->whereNull('start_time')->whereNull('end_time');
                })->whereOr(function($q) use ($currentTime) {
                    $q->whereNull('start_time')->where('end_time', '>=', $currentTime);
                })->whereOr(function($q) use ($currentTime) {
                    $q->where('start_time', '<=', $currentTime)->whereNull('end_time');
                })->whereOr(function($q) use ($currentTime) {
                    $q->where('start_time', '<=', $currentTime)->where('end_time', '>=', $currentTime);
                });
            })
            ->order('priority', 'asc')
            ->select()
            ->toArray();
        
        // 缓存结果
        if ($useCache && !empty($policies)) {
            Cache::set($cacheKey, $policies, $cacheTtl);
        }
        
        return $policies;
    }

    /**
     * 执行单个策略
     */
    private function executePolicy(array $policy, int $userId, string $ruleName): array
    {
        $type = intval($policy['type']);
        $config = is_string($policy['config']) ? json_decode($policy['config'], true) : ($policy['config'] ?? []);
        
        switch ($type) {
            case 1: // 时效性策略
                return $this->checkTimeLimitPolicy($config, $policy['name']);
                
            case 2: // IP限制策略
                return $this->checkIpRestrictionPolicy($config, $policy['name']);
                
            case 3: // 口令验证策略
                return $this->checkTokenAuthPolicy($config, $policy['name'], $policy['id']);
                
            case 4: // 个性化授权策略
                return $this->checkCustomGrantPolicy($config, $userId, $policy['name']);
                
            default:
                return ['pass' => true, 'reason' => '未知策略类型'];
        }
    }

    /**
     * 检查时效性策略
     */
    private function checkTimeLimitPolicy(array $config, string $policyName): array
    {
        $timeSlots = $config['time_slots'] ?? [];
        $weekdays = $config['weekdays'] ?? [1, 2, 3, 4, 5];
        
        // 检查星期
        $currentWeekday = intval(date('w'));
        $currentWeekday = $currentWeekday === 0 ? 7 : $currentWeekday;
        
        if (!in_array($currentWeekday, $weekdays)) {
            return ['pass' => false, 'reason' => '当前日期不在允许的工作日内'];
        }
        
        // 检查时间
        $currentTime = date('H:i');
        $inTimeSlot = false;
        
        foreach ($timeSlots as $slot) {
            list($start, $end) = explode('-', $slot);
            if ($currentTime >= $start && $currentTime <= $end) {
                $inTimeSlot = true;
                break;
            }
        }
        
        if (!$inTimeSlot) {
            return ['pass' => false, 'reason' => '当前时间不在允许的时间段内'];
        }
        
        return ['pass' => true, 'reason' => ''];
    }

    /**
     * 检查IP限制策略
     */
    private function checkIpRestrictionPolicy(array $config, string $policyName): array
    {
        $clientIp = Request::ip();
        $whitelist = $config['whitelist'] ?? [];
        $blacklist = $config['blacklist'] ?? [];
        
        // 检查黑名单
        foreach ($blacklist as $blockedIp) {
            if ($this->matchIp($clientIp, $blockedIp)) {
                return ['pass' => false, 'reason' => 'IP地址在黑名单中'];
            }
        }
        
        // 检查白名单
        if (!empty($whitelist)) {
            $inWhitelist = false;
            foreach ($whitelist as $allowedIp) {
                if ($this->matchIp($clientIp, $allowedIp)) {
                    $inWhitelist = true;
                    break;
                }
            }
            
            if (!$inWhitelist) {
                return ['pass' => false, 'reason' => 'IP地址不在白名单中'];
            }
        }
        
        return ['pass' => true, 'reason' => ''];
    }

    /**
     * 检查口令验证策略
     */
    private function checkTokenAuthPolicy(array $config, string $policyName, int $policyId): array
    {
        $tokenValue = $config['token_value'] ?? '';
        $maxUsage = $config['max_usage'] ?? 0;
        $usedCount = $config['used_count'] ?? 0;
        
        // 从请求中获取令牌
        $providedToken = Request::header('X-Access-Token', '');
        if (empty($providedToken)) {
            $providedToken = Request::param('access_token', '');
        }
        
        if (empty($providedToken)) {
            return ['pass' => false, 'reason' => '未提供访问令牌'];
        }
        
        if ($providedToken !== $tokenValue) {
            return ['pass' => false, 'reason' => '令牌无效'];
        }
        
        // 检查使用次数
        if ($maxUsage > 0 && $usedCount >= $maxUsage) {
            return ['pass' => false, 'reason' => '令牌已达到最大使用次数'];
        }
        
        // 增加使用次数
        if ($maxUsage > 0) {
            Db::name('auth_policy')->where('id', $policyId)->inc('used_count')->update();
        }
        
        return ['pass' => true, 'reason' => ''];
    }

    /**
     * 检查个性化授权策略
     */
    private function checkCustomGrantPolicy(array $config, int $userId, string $policyName): array
    {
        $grantType = $config['grant_type'] ?? '';
        $grantIds = $config['grant_ids'] ?? [];
        
        if ($grantType === 'user' && in_array($userId, $grantIds)) {
            return ['pass' => true, 'reason' => ''];
        }
        
        if ($grantType === 'group') {
            $userGroups = $this->getUserGroupIds($userId);
            if (!empty(array_intersect($grantIds, $userGroups))) {
                return ['pass' => true, 'reason' => ''];
            }
        }
        
        return ['pass' => false, 'reason' => '不在授权列表中'];
    }

    /**
     * IP地址匹配（支持CIDR）
     */
    private function matchIp(string $ip, string $pattern): bool
    {
        if (strpos($pattern, '/') !== false) {
            // CIDR格式
            list($subnet, $mask) = explode('/', $pattern);
            $mask = intval($mask);
            
            $ipLong = ip2long($ip);
            $subnetLong = ip2long($subnet);
            $maskLong = -1 << (32 - $mask);
            
            return ($ipLong & $maskLong) === ($subnetLong & $maskLong);
        }
        
        return $ip === $pattern;
    }

    /**
     * 清除策略缓存
     */
    public function clearPolicyCache(int $userId, string $ruleName = ''): void
    {
        $cacheConfig = $this->config['policy_cache'] ?? [];
        if (!($cacheConfig['enable'] ?? true)) {
            return;
        }
        
        $cachePrefix = $cacheConfig['prefix'] ?? 'auth_policy_';
        
        if (!empty($ruleName)) {
            $cacheKey = $cachePrefix . 'policies_' . md5("{$userId}_{$ruleName}");
            Cache::delete($cacheKey);
        } else {
            // 清除所有相关缓存（简化实现）
            Cache::clear();
        }
    }

    // ========================================================================
    // 策略管理方法（CRUD）
    // ========================================================================

    /**
     * 创建策略
     */
    public static function createPolicy(array $data): array
    {
        // 验证必填字段
        $requiredFields = ['name', 'type', 'target_type', 'target_id'];
        foreach ($requiredFields as $field) {
            if (!isset($data[$field])) {
                throw new \InvalidArgumentException("Missing required field: {$field}");
            }
        }
        
        // 处理 config 字段
        if (isset($data['config']) && is_array($data['config'])) {
            $data['config'] = json_encode($data['config'], JSON_UNESCAPED_UNICODE);
        }
        
        // 设置默认值
        $data['priority'] = $data['priority'] ?? 100;
        $data['status'] = $data['status'] ?? 1;
        $data['create_time'] = date('Y-m-d H:i:s');
        $data['update_time'] = date('Y-m-d H:i:s');
        
        // 插入数据库
        $policyId = Db::name('auth_policy')->insertGetId($data);
        
        return [
            'id'      => strval($policyId),
            'message' => '策略创建成功',
        ];
    }

    /**
     * 更新策略
     */
    public static function updatePolicy(int $policyId, array $data): bool
    {
        // 处理 config 字段
        if (isset($data['config']) && is_array($data['config'])) {
            $data['config'] = json_encode($data['config'], JSON_UNESCAPED_UNICODE);
        }
        
        $data['update_time'] = date('Y-m-d H:i:s');
        
        return Db::name('auth_policy')->where('id', $policyId)->update($data) !== false;
    }

    /**
     * 删除策略
     */
    public static function deletePolicy(int $policyId): bool
    {
        return Db::name('auth_policy')->where('id', $policyId)->delete() > 0;
    }

    /**
     * 获取策略列表
     */
    public static function getPolicyList(array $where = [], int $page = 1, int $pageSize = 20): array
    {
        $query = Db::name('auth_policy');
        
        if (!empty($where)) {
            $query->where($where);
        }
        
        $total = $query->count();
        
        $list = $query->page($page, $pageSize)
            ->order('priority', 'asc')
            ->order('id', 'desc')
            ->select()
            ->toArray();
        
        // 解析 config 字段
        foreach ($list as &$item) {
            if (!empty($item['config'])) {
                $item['config'] = json_decode($item['config'], true);
            }
        }
        
        return [
            'list'        => $list,
            'total'       => $total,
            'page'        => $page,
            'page_size'   => $pageSize,
            'total_pages' => ceil($total / $pageSize),
        ];
    }





    
    /**
     * 生成临时令牌
     */
    public static function generateToken(array $config = []): string
    {
        $randomSeed = mt_rand(0, 9999999);
        $tokenValue = strtoupper(substr(md5(uniqid((string)$randomSeed, true)), 0, 8));
        
        $policyData = [
            'name'        => $config['name'] ?? ('临时令牌-' . $tokenValue),
            'type'        => 3,
            'target_type' => $config['target_type'] ?? 3,
            'target_id'   => $config['target_id'] ?? 0,
            'config'      => json_encode([
                'strategy'   => 'token_auth',
                'token_type' => $config['token_type'] ?? 'otp',
                'token_value' => $tokenValue,
                'expires_at' => $config['expires_at'] ?? date('Y-m-d H:i:s', strtotime('+24 hours')),
                'max_usage'  => $config['max_usage'] ?? 1,
                'used_count' => 0,
                'bind_user_id' => $config['bind_user_id'] ?? null,
            ], JSON_UNESCAPED_UNICODE),
            'priority'    => $config['priority'] ?? 80,
            'status'      => 1,
            'start_time'  => date('Y-m-d H:i:s'),
            'end_time'    => $config['expires_at'] ?? date('Y-m-d H:i:s', strtotime('+24 hours')),
            'create_time' => date('Y-m-d H:i:s'),
            'update_time' => date('Y-m-d H:i:s'),
        ];
        
        Db::name('auth_policy')->insert($policyData);
        
        return $tokenValue;
    }

    /**
     * 批量授权
     */
    public static function batchGrant(array $config): bool
    {
        $ruleIds = $config['rule_ids'] ?? [];
        $userIds = $config['user_ids'] ?? [];
        $groupIds = $config['group_ids'] ?? [];
        $expiresAt = $config['expires_at'] ?? null;
        
        if (empty($ruleIds)) {
            throw new \InvalidArgumentException('Rule IDs cannot be empty');
        }
        
        if (empty($userIds) && empty($groupIds)) {
            throw new \InvalidArgumentException('User IDs or Group IDs must be provided');
        }
        
        try {
            // 为用户创建授权策略
            if (!empty($userIds)) {
                foreach ($userIds as $userId) {
                    foreach ($ruleIds as $ruleId) {
                        self::createPolicy([
                            'name'        => "批量授权-用户{$userId}-规则{$ruleId}",
                            'type'        => 4,
                            'target_type' => 3,
                            'target_id'   => $userId,
                            'config'      => [
                                'strategy'   => 'custom_grant',
                                'grant_type' => 'user',
                                'grant_ids'  => [$userId],
                                'temporary'  => true,
                                'expires_at' => $expiresAt,
                            ],
                            'priority'    => 70,
                            'status'      => 1,
                            'end_time'    => $expiresAt,
                        ]);
                    }
                }
            }
            
            // 为用户组创建授权策略
            if (!empty($groupIds)) {
                foreach ($groupIds as $groupId) {
                    foreach ($ruleIds as $ruleId) {
                        self::createPolicy([
                            'name'        => "批量授权-用户组{$groupId}-规则{$ruleId}",
                            'type'        => 4,
                            'target_type' => 2,
                            'target_id'   => $groupId,
                            'config'      => [
                                'strategy'   => 'custom_grant',
                                'grant_type' => 'group',
                                'grant_ids'  => [$groupId],
                                'temporary'  => true,
                                'expires_at' => $expiresAt,
                            ],
                            'priority'    => 70,
                            'status'      => 1,
                            'end_time'    => $expiresAt,
                        ]);
                    }
                }
            }
            
            return true;
        } catch (\Exception $e) {
            Log::error('Batch grant failed: ' . $e->getMessage());
            return false;
        }
    }

    // ========================================================================
    // 辅助方法（原有功能）
    // ========================================================================

    /**
     * 根据用户id获取用户组
     */
    public function getGroups(?int $uid = null)
    {
        $groups = [];
        if (!$uid) {
            return $groups;
        }
        
        $auth_group_access = $this->config['auth_group_access'];
        $auth_group = $this->config['auth_group'];
        
        $groups = Db::view($auth_group_access, 'uid,group_id')
            ->view($auth_group, 'title,rules', "{$auth_group_access}.group_id={$auth_group}.id", 'LEFT')
            ->where("{$auth_group_access}.uid='{$uid}' and {$auth_group}.status='9'")
            ->select()->toArray();
            
        return $groups;
    }

    /**
     * 获得用户资料
     */
    public function getUserInfo($uid)
    {
        static $userinfo = [];
        $user = Db::name($this->config['auth_user']);
        $_pk = is_string($user->getPk()) ? $user->getPk() : $this->config['auth_pk'];
        
        if (!isset($userinfo[$uid])) {
            $userinfo[$uid] = $user->where($_pk, $uid)->find();
        }
        
        return $userinfo[$uid];
    }

    /**
     * 处理免权限节点访问
     */
    protected function checkNoAuthNode(?string $name = null, ?int $user_id = 0)
    {
        if (empty($name)) {
            return false;
        }

        if (empty($name)) {
            $module     = app('http')->getName();
            $controller = request()->controller();
            $action     = request()->action();
            $authNode = $module . '/' . $controller . '/' . $action;
        } else {
            @list($module, $controller, $action) = $this->parseRoute($name);
            $authNode = $name;
        }

        $authStatus = false;

        $batchNoAuthModule = $this->config['batch_no_auth_module'];
        $authModuleStatus = in_array($module, $batchNoAuthModule);

        $batchNoAuthController = $this->config['batch_no_auth_controller'];
        $authControllerStatus = in_array($controller, $batchNoAuthController);

        $batchNoAuthAction = $this->config['batch_no_auth_action'];
        $authActionStatus = in_array($action, $batchNoAuthAction);

        $noAuthMethod = $this->config['no_auth_method'];
        $authMethodStatus = in_array($authNode, $noAuthMethod);

        if (!$authModuleStatus && !$authControllerStatus && !$authActionStatus && !$authMethodStatus) {
            $authStatus = true;
        }

        if (!($authStatus && ($user_id != $this->config['auth_super_id']))) {
            return true;
        }

        return false;
    }

    /**
     * 解析路由
     */
    protected function parseRoute(?string $path = null)
    {
        $module = 'index';
        $controller = 'index';
        $action = 'index';

        if ($path === null || trim($path) === '') {
            return [$module, $controller, $action];
        }

        $parts = @explode('/', trim($path, '/'));

        if (count($parts) >= 1 && !empty($parts[0])) {
            $module = $parts[0];
        }
        if (count($parts) >= 2 && !empty($parts[1])) {
            $controller = $parts[1];
        }
        if (count($parts) >= 3 && !empty($parts[2])) {
            $action = $parts[2];
        }

        return [$module, $controller, $action];
    }

    /**
     * 获取管理模块别名
     */
    protected function getManageMoudleAlias(?array $data = null, ?string $value = null)
    {
        if (is_null($data)) {
            $data = empty(config('app.app_map')) ? ['admin'=>'admin'] : config('app.app_map');
        }
        if (is_null($value)) {
            $value = 'admin';
        }
        return is_null($value) ? false : @array_search($value, $data);
    }

    /**
     * 获取规则ID
     */
    private function getRuleIdByName(string $ruleName): int
    {
        try {
            $tableName = $this->config['auth_rule'] ?? 'auth_rule';
            $rule = Db::name($tableName)->where('name', $ruleName)->field('id')->find();
            return $rule ? intval($rule['id']) : 0;
        } catch (\Exception $e) {
            Log::error('Failed to get rule id by name: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * 获取用户所属的所有用户组ID
     */
    private function getUserGroupIds(int $userId): array
    {
        try {
            $tableName = $this->config['auth_group_access'] ?? 'auth_group_access';
            $groupIds = Db::name($tableName)->where('uid', $userId)->column('group_id');
            return array_map('intval', $groupIds);
        } catch (\Exception $e) {
            Log::error('Failed to get user group ids: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * 获取用户所有规则（考虑用户组关系）
     */
    public function getUserAllRulesByGroupRelation(?int $uid = null, int $deep = 0)
    {
        $userGroups = $this->getUserRoles($uid);
        $groups = $this->getAllRoles(1);
        
        if (empty($userGroups) || empty($groups)) {
            return [];
        }
        
        if ($deep) {
            $ruleNodes = [];
            foreach ($userGroups as $g) {
                $node = $this->getParents($groups, $g['id']);
                $ruleNodes = array_merge($ruleNodes, $this->getMergeArrayField($node, 'rules'));
            }
            $ruleNodes = array_unique($ruleNodes);
        } else {
            $ruleNodes = [];
            foreach ($userGroups as $g) {
                $node = $this->getParent($groups, $g['id']);
                $ruleNodes = array_merge($ruleNodes, $this->getMergeArrayField($node, 'rules'));
            }
            $userGroupInfo = $this->getGroups($uid);
            $ruleNodes = array_merge($ruleNodes, $this->getMergeArrayField($userGroupInfo, 'rules'));
        }
        
        return array_unique($ruleNodes);
    }

    /**
     * 根据UID获取角色
     */
    public function getUserRoles($uid = null, int $type = 1)
    {
        try {
            if ($type) {
                return Db::view($this->config['auth_group_access'], [])
                    ->view($this->config['auth_group'], ['id'], "{$this->config['auth_group_access']}.group_id={$this->config['auth_group']}.id", 'LEFT')
                    ->where("{$this->config['auth_group_access']}.uid='{$uid}' and {$this->config['auth_group']}.status=9")
                    ->select();
            } else {
                return Db::view($this->config['auth_group_access'], 'group_id as id')
                    ->view($this->config['auth_group'], 'title, rules', "{$this->config['auth_group_access']}.group_id={$this->config['auth_group']}.id", 'LEFT')
                    ->where("{$this->config['auth_group_access']}.uid='{$uid}' and {$this->config['auth_group']}.status=9")
                    ->select();
            }
        } catch (\Exception $e) {
            return '此用户未授予角色';
        }
    }

    /**
     * 获取所有角色
     */
    public function getAllRoles($type = 0)
    {
        $auth_group = $this->config['auth_group'];
        if ($type) {
            return Db::view($auth_group, ['id', 'pid', 'title', 'rules', 'sort'])
                ->where("{$auth_group}.status=9")->select();
        } else {
            return Db::view($auth_group, ['id', 'pid', 'title', 'rules', 'sort'])->select();
        }
    }

    /**
     * 提取数组合并字段
     */
    protected function getMergeArrayField(?array $array = null, ?string $field = null)
    {
        if (!(is_array($array) && !empty($array) && !empty($field))) {
            return [];
        }
        
        $rules = [];
        if (array_key_exists($field, $array)) {
            $rules = explode(',', $array[$field]);
        } else {
            $_rules = array_column($array, $field);
            foreach ($_rules as $r) {
                if (empty($rules)) {
                    $rules = explode(',', $r);
                } else {
                    $__rules = explode(',', $r);
                    foreach ($__rules as $__rv) {
                        $rules[] = $__rv;
                    }
                }
            }
        }
        
        return array_values($rules);
    }

    /**
     * 获取所有父级分类
     */
    protected function getParents($cate, $id)
    {
        $arr = [];
        if (!empty($cate)) {
            foreach ($cate as $v) {
                if ($v['id'] == $id) {
                    $arr[] = $v;
                    $arr = array_merge($this->getParents($cate, $v['pid']), $arr);
                }
            }
        }
        return $arr;
    }

    /**
     * 获取父级分类
     */
    protected function getParent($cate, $id, $type = 1)
    {
        $parent_info = [];
        $arrs = $this->getParents($cate, $id);
        
        if (empty($arrs)) {
            return $parent_info;
        }
        
        $self = [];
        foreach ($arrs as $v) {
            if ($v['id'] == $id) {
                $self = $v;
                break;
            }
        }
        
        if ($self['pid'] == 0) {
            return $parent_info;
        }
        
        foreach ($arrs as $v) {
            if ($type == 1) {
                if ($v['id'] == $self['pid']) {
                    $parent_info = $v;
                    break;
                }
            } else if ($type == 2) {
                if ($v['pid'] == 0) {
                    $parent_info = $v;
                    break;
                }
            }
        }
        
        return $parent_info;
    }
}
