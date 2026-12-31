<?php

$params = array_merge(
    require(__DIR__ . '/../../common/config/params.php'),
    require(__DIR__ . '/params.php')
);

$config = [
    'catchAll' => env('MAINTENANCE', false) ? ['/service/maintenance'] : false,
    'id' => 'backend',
    'homeUrl' => '/admin',
    'basePath' => dirname(__DIR__),
    'controllerNamespace' => 'backend\controllers',
    'bootstrap' => ['log', 'monitor'],
    'modules' => [
        'user' => [
            'class' => 'artsoft\user\UserModule',
        ],
        'block' => [
            'class' => 'artsoft\block\BlockModule',
        ],
        'logs' => [
            'class' => 'artsoft\logs\LogsModule',
        ],
        'settings' => [
            'class' => 'artsoft\settings\SettingsModule',
        ],
        'monitor' => [
            'class' => \zhuravljov\yii\queue\monitor\Module::class,
        ],
        'queue-schedule' => [
            'class' => 'artsoft\queue\Module',
        ],
        'eav' => [
            'class' => 'artsoft\eav\Module',
        ],
        'fileinput' => [
            'class' => 'artsoft\fileinput\FileInputModule',
            'basePath' => '@common/',
            'uploadPath' => 'uploads/fileinput',
            'webPath' => 'common/uploads/fileinput'
        ],
        'treemanager' => [
            'class' => '\kartik\tree\Module',
            // other module settings, refer detailed documentation
        ],
    ],
    'components' => [
        'request' => [
            // !!! insert a secret key in the following (if it is empty) - this is required by cookie validation
            'cookieValidationKey' => env('BACKEND_COOKIE_VALIDATION_KEY'),
//            'enableCsrfValidation' => false,
            'baseUrl' => '/admin',
        ],
        'assetManager' => [
            'bundles' => [
                'yii\bootstrap\BootstrapAsset' => [
                    // 'sourcePath' => '@artsoft/assets/theme/bootswatch/custom',
                    'sourcePath' => '@artsoft/assets/theme/bootstrap/dist/css',
                    'css' => ['bootstrap.css']
                ],
                'himiklab\sortablegrid\SortableGridAsset' => [
                    'basePath' => '@webroot',
                    'baseUrl' => '@web',
                    'js' => ['js/sortable-grid.js'],
                    'css' => ['css/sortable-grid.css'],
                ],
            ],
        ],
        'urlManager' => [
            'class' => 'artsoft\web\MultilingualUrlManager',
            'showScriptName' => false,
            'enablePrettyUrl' => true,
            'multilingualRules' => false,
            'rules' => [
                //add here local frontend controllers
                //'<controller:(test)>' => '<controller>/index',
                //'<controller:(test)>/<id:\d+>' => '<controller>/view',
                //'<controller:(test)>/<action:[\w_\-]+>/<id:\d+>' => '<controller>/<action>',
                //'<controller:(test)>/<action:[\w_\-]+>' => '<controller>/<action>',
                //art cms and other modules routes
                '/' => 'site/index',
                '<module:[\w_\-]+>/' => '<module>/default/index',
                '<module:[\w_\-]+>/<id:\d+>/<action:[\w_\-]+>/<mode:(create)>' => '<module>/default/<action>',
                '<module:[\w_\-]+>/<id:\d+>/<action:[\w_\-]+>/<objectId:\d+>/<mode:(view)>' => '<module>/default/<action>',
                '<module:[\w_\-]+>/<id:\d+>/<action:[\w_\-]+>/<objectId:\d+>/<mode:(update)>' => '<module>/default/<action>',
                '<module:[\w_\-]+>/<id:\d+>/<action:[\w_\-]+>/<objectId:\d+>/<mode:(delete)>' => '<module>/default/<action>',
                '<module:[\w_\-]+>/<id:\d+>/<action:[\w_\-]+>/<objectId:\d+>/<mode:(history)>' => '<module>/default/<action>',
                '<module:[\w_\-]+>/<id:\d+>/<action:[\w_\-]+>/<objectId:\d+>' => '<module>/default/<action>',
                '<module:[\w_\-]+>/<id:\d+>/<action:[\w_\-]+>' => '<module>/default/<action>',
                '<module:[\w_\-]+>/<action:(create)>' => '<module>/default/<action>',
                '<module:[\w_\-]+>/<controller:[\w_\-]+>' => '<module>/<controller>/index',
                '<module:[\w_\-]+>/<controller:[\w_\-]+>/<id:\d+>/<action:[\w_\-]+>' => '<module>/<controller>/<action>',
                '<module:[\w_\-]+>/<controller:[\w_\-]+>/<action:[\w_\-]+>' => '<module>/<controller>/<action>',
            ]
        ],
        'log' => [
            'traceLevel' => YII_DEBUG ? 3 : 0,
            'targets' => [
                [
                    'class' => 'yii\log\FileTarget',
                    'levels' => ['error', 'warning'],
                ],
            ],
        ],
        'errorHandler' => [
            'errorAction' => 'site/error',
        ],
    ],
    'container' => [
        'singletons' => [
            \zhuravljov\yii\queue\monitor\Env::class => [
                'cache' => 'cache',
                'db' => 'db',
            ],
        ],
    ],
    'params' => $params,
];

if (YII_DEBUG) {
    // configuration adjustments for 'dev' environment
    $config['bootstrap'][] = 'debug';
    $config['modules']['debug'] = [
        'class' => 'artsoft\DebugModule',
        'allowedIPs' => ['127.0.0.1', '::1']
    ];

    $config['bootstrap'][] = 'gii';
    $config['modules']['gii'] = [
        'class' => 'yii\gii\Module',
        'allowedIPs' => ['127.0.0.1', '::1'], // только локально
    ];
}

return $config;