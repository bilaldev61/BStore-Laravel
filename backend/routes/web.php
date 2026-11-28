<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Required rather than registered through withRouting() so the panel keeps the `web`
// middleware group: it authenticates with a session and posts CSRF-protected forms.
require __DIR__ . '/admin.php';
