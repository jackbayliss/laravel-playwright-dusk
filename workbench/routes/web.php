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

Route::get('/upload', function () {
    return view('upload');
});

Route::post('/upload-result', function () {
    $file = request()->file('document');

    return '<p id="result">'.e($file->getClientOriginalName().': '.$file->get()).'</p>';
});

Route::get('/dialogs', function () {
    return view('dialogs');
});

Route::get('/visibility', function () {
    return view('visibility');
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
