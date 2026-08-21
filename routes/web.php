<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\InfoController;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/hello', function (){
    return view('hello');
});

Route::get('/homepage', function(){
    return view('homepage');
});

Route::get('/bt1', function(){
    return view('bt1');
});

Route::get('/info', function(){
    return view('info_form');
});

Route::get('/upload', function(){
    return view('upload_form');
});

Route::post('/info_process', [InfoController::class, 'process'])->name('info.process');