<?php

return [
    // 权限开关
    'auth_on'                           =>  1,
    // 认证方式，1为实时认证；2为登录认证。
    'auth_type'                         =>	1,
    // 用户组数据表名
    'auth_group'                        =>	'auth_group',
    // 用户-用户组关系表
    'auth_group_access'                 =>	'auth_group_access',
    // 权限规则表
    'auth_rule'                         =>	'auth_rule',
    // 用户信息表
    'auth_user'                         =>	'user',
    // 用户信息存贮介质，这里仅支持cache/session
    'auth_driver'                        => 'session', 
    //	用户扩展信息表	
    'auth_pk'							=>	'id',

    //  【免验证】批量免验证模块
    'batch_no_auth_module'              =>  [],
    //  【免验证】批量免验证控制器
    'batch_no_auth_controller'          =>  ['Skills'],
    //  【免验证】批量免验证方法
    'batch_no_auth_action'              =>  ['getNotice', 'getNoticeDetail', 'upload'],
    //  【免验证】免验证具体方法
    'no_auth_method'                    =>  ['admin/Index/index'],        

    
    //  未登录跳转地址
    'url'                               =>  '/index/login',//为空，没登陆时返回106json，否则填写登陆页的路由/index/login
    //  【免登录】当前网站下，不需要登陆的批量模块
    'batch_no_login_module'             =>  [],
    //  【免登录】当前网站下，不需要登陆的批量控制器
    'batch_no_login_controller'         =>  [],
    //  【免登录】当前网站下，不需要登陆的批量方法
    'batch_no_login_action'             =>  [], 
    //  【免登录】当前网站下，不需要登陆的批量方法
    'no_login_method'                   =>  [], 

    //  默认配置超管的ID
    'auth_super_id'                     =>  1,
    
    // ========================================
    // Auth Policy 增强功能配置
    // ========================================
    
    // 是否启用策略验证
    'policy_enable' => true,
    
    // 默认策略组合逻辑：AND/OR
    // AND - 所有策略都必须通过
    // OR  - 至少一个策略通过即可
    'policy_default_logic' => 'AND',
    
    // 策略类型映射
    'policy_types' => [
        1 => 'time_limit',      // 时效性策略
        2 => 'ip_restriction',  // IP限制策略
        3 => 'token_auth',      // 口令验证策略
        4 => 'custom_grant',    // 个性化授权策略
    ],
    
    // 策略日志配置
    'policy_log' => [
        'enable' => true,
        'table' => 'auth_policy_log',
        'retain_days' => 30,  // 日志保留天数（0表示不自动清理）
    ],
    
    // 策略缓存配置
    'policy_cache' => [
        'enable' => true,
        'ttl' => 300,  // 缓存时间（秒），默认5分钟
        'prefix' => 'auth_policy_',
    ],
];