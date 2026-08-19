<?php

namespace App\Providers;

use App\Models\Batch;
use App\Policies\BatchReviewPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Batch::class, BatchReviewPolicy::class);

        Gate::define('view-batch-record', function ($user, Batch $batch): bool {
            return $user->hasRole(['admin', 'qa', 'qc'])
                || (int) $batch->created_by === (int) $user->id;
        });
    }
}
