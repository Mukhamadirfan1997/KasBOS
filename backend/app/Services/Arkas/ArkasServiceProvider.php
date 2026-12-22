<?php

namespace App\Services\Arkas;

use App\Services\Arkas\Repositories\ArkasK7bRepository;
use App\Services\Arkas\Repositories\ArkasSekolahRepository;
use Illuminate\Support\ServiceProvider;

class ArkasServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ArkasClient::class, function () {
            return new ArkasClient(
                config('arkas.path'),
                null,
                config('arkas.dll')
            );
        });

        $this->app->singleton(ArkasSekolahRepository::class, function ($app) {
            return new ArkasSekolahRepository($app->make(ArkasClient::class));
        });

        $this->app->singleton(ArkasK7bRepository::class, function ($app) {
            return new ArkasK7bRepository($app->make(ArkasClient::class));
        });

        $this->app->singleton(ArkasDbIdentity::class, function ($app) {
            return new ArkasDbIdentity($app->make(ArkasClient::class));
        });
    }
}
