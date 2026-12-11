<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        foreach (\App\Support\ContentTypes::MAP as $class) {
            $class::saved(fn ($record) => app(\App\Services\TranslationTracker::class)->recordSave($record));
        }

        ResetPassword::createUrlUsing(function ($user, string $token) {
            $base = rtrim(env('FRONTEND_URL', env('APP_URL', 'http://localhost:5173')), '/');

            return $base.'/admin/login?token='.$token.'&email='.urlencode($user->email);
        });
    }
}
