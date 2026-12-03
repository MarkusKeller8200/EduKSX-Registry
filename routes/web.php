<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('start', [
    'version' => trim((string) File::get(base_path('VERSION'))),
]))->name('start');

// API-Beschreibung für den Steckbrief (manifest.urls.openapi); öffentlich, ohne Personendaten
Route::get('/openapi/registry-v1.json', fn () => response()->file(base_path('openapi/registry-v1.json'), [
    'Content-Type' => 'application/json',
]))->name('openapi');
