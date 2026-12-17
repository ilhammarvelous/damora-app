<?php

namespace App\Providers;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\ServiceProvider;
use App\Services\Face\FakeFaceRecognizer;
use App\Services\Face\FaceRecognizer;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\ImageManager;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ImageManager::class, fn () => new ImageManager(new GdDriver()));

        // $this->app->bind(FaceRecognizer::class, function () {
        //     $driver = config('face.driver');

        //     if ($driver === 'fake') {
        //         if (app()->isProduction()) {
        //             throw new RuntimeException('Driver pengenalan wajah "fake" tidak boleh dipakai di produksi.');
        //         }

        //         return new FakeFaceRecognizer();
        //     }

        //     // Driver layanan wajah sungguhan ditambahkan di sini nanti
        //     throw new RuntimeException("Driver pengenalan wajah \"{$driver}\" belum tersedia.");
        // });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        JsonResource::withoutWrapping();
    }
}
