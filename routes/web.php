<?php

use Illuminate\Support\Facades\Route;

Route::group([
    'prefix' => config('health-monitor.web.path', 'laravel-health-monitor'),
    'middleware' => config('health-monitor.web.middleware', ['web']),
    'as' => 'health-monitor.',
], function () {
    // "Class@method" strings work on every supported Laravel version (7-13).
    Route::get('/', 'Elsner\HealthMonitor\Http\Controllers\HealthDashboardController@index')->name('index');
    Route::get('/check', 'Elsner\HealthMonitor\Http\Controllers\HealthDashboardController@check')->name('check');
    Route::get('/audit', 'Elsner\HealthMonitor\Http\Controllers\HealthDashboardController@audit')->name('audit');
});
