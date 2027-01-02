<?php
// +----------------------------------------------------------------------
// | 控制台配置
// +----------------------------------------------------------------------
return [
    // 指令定义
    'commands' => [
        'admin:initialize' => \app\Modules\Admin\Presentation\Console\InitializeAdmin::class,
    ],
];
