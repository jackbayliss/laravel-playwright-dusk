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
