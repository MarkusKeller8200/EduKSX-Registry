<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('start', [
    'version' => trim((string) File::get(base_path('VERSION'))),
]))->name('start');
