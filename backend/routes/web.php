<?php

use App\Http\Controllers\ShareController;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

// Shared links: WhatsApp and Facebook read the preview here, people go on to the page.
Route::get('/s/{type}/{slug}', [ShareController::class, 'show'])->where('type', '[a-z-]+');

Route::get('/{any?}', function () {
    $indexPath = public_path('index.html');

    if (File::exists($indexPath)) {
        return response(File::get($indexPath), 200)->header('Content-Type', 'text/html');
    }

    return view('welcome');
})->where('any', '^(?!api|sanctum|storage|up).*$');
