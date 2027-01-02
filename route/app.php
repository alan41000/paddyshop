<?php
// +----------------------------------------------------------------------
// | ThinkPHP [ WE CAN DO IT JUST THINK ]
// +----------------------------------------------------------------------
// | Copyright (c) 2006~2018 http://thinkphp.cn All rights reserved.
// +----------------------------------------------------------------------
// | Licensed ( http://www.apache.org/licenses/LICENSE-2.0 )
// +----------------------------------------------------------------------
// | Author: liu21st <liu21st@gmail.com>
// +----------------------------------------------------------------------
use think\facade\Route;
use app\Modules\User\Presentation\Http\Controller\AuthController;
use app\Modules\User\Presentation\Http\Controller\UserController;
use app\Modules\User\Presentation\Http\Controller\UserAddressController;
use app\Modules\User\Presentation\Http\Middleware\UserAuthMiddleware;

Route::get('health', '\\app\\controller\\Health@index')->completeMatch();

Route::get('think', function () {
    return 'hello,ThinkPHP8!';
});

Route::get('hello/:name', 'index/hello');

$authController = '\\' . AuthController::class;
$userController = '\\' . UserController::class;
$userAddressController = '\\' . UserAddressController::class;
Route::post('api/v1/auth/register', $authController . '@register');
Route::post('api/v1/auth/login', $authController . '@login');
Route::post('api/v1/auth/refresh', $authController . '@refresh')->middleware(UserAuthMiddleware::class);
Route::post('api/v1/auth/logout', $authController . '@logout')->middleware(UserAuthMiddleware::class);
Route::post('api/v1/auth/logout-all', $authController . '@logoutAll')->middleware(UserAuthMiddleware::class);
Route::get('api/v1/user/profile', $userController . '@profile')->middleware(UserAuthMiddleware::class);
Route::put('api/v1/user/profile', $userController . '@updateProfile')->middleware(UserAuthMiddleware::class);
Route::put('api/v1/user/password', $userController . '@changePassword')->middleware(UserAuthMiddleware::class);
Route::get('api/v1/user/sessions', $userController . '@sessions')->middleware(UserAuthMiddleware::class);
Route::delete('api/v1/user/sessions/:id', $userController . '@revokeSession')->middleware(UserAuthMiddleware::class);
Route::get('api/v1/regions', $userAddressController . '@regions');
Route::get('api/v1/user/addresses', $userAddressController . '@index')->middleware(UserAuthMiddleware::class);
Route::get('api/v1/user/addresses/default', $userAddressController . '@default')->middleware(UserAuthMiddleware::class);
Route::get('api/v1/user/addresses/:id', $userAddressController . '@show')->middleware(UserAuthMiddleware::class);
Route::post('api/v1/user/addresses', $userAddressController . '@create')->middleware(UserAuthMiddleware::class);
Route::put('api/v1/user/addresses/:id', $userAddressController . '@update')->middleware(UserAuthMiddleware::class);
Route::delete('api/v1/user/addresses/:id', $userAddressController . '@delete')->middleware(UserAuthMiddleware::class);
Route::put('api/v1/user/addresses/:id/default', $userAddressController . '@setDefault')->middleware(UserAuthMiddleware::class);
