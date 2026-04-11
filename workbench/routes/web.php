<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('home');
});

Route::get('/form', function () {
    return view('form');
});

Route::post('/form', function () {
    $name = request('name');

    return redirect('/')->with('message', "Hello, {$name}!");
})->name('form.submit');

Route::get('/select', function () {
    return view('select');
});

Route::post('/select-result', function () {
    return '<p id="result">'.request('colour').'</p>';
});

Route::get('/console', function () {
    return view('console');
});

Route::get('/iframe', function () {
    return view('iframe');
});

Route::get('/iframe-content', function () {
    return view('iframe-content');
});
