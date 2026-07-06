<?php

use Illuminate\Support\Facades\Route;

Route::group([
    'prefix' => config('ai-watcher.web.path', 'laravel-ai-monitor'),
    'middleware' => config('ai-watcher.web.middleware', ['web']),
    'as' => 'ai-watcher.',
], function () {
    // "Class@method" strings work on every supported Laravel version (7-13).
    Route::get('/', 'Elsner\AiWatcher\Http\Controllers\HealthDashboardController@index')->name('index');
    Route::get('/check', 'Elsner\AiWatcher\Http\Controllers\HealthDashboardController@check')->name('check');
    Route::get('/audit', 'Elsner\AiWatcher\Http\Controllers\HealthDashboardController@audit')->name('audit');
});
