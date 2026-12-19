<?php

namespace App\Providers;

use App\Models\Activity;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Division;
use App\Models\Evaluation;
use App\Models\FinancialAttachment;
use App\Models\FinancialCategory;
use App\Models\FinancialTransaction;
use App\Models\LpjDocument;
use App\Models\Member;
use App\Models\OrganizationProfile;
use App\Models\Position;
use App\Models\PublicContent;
use App\Models\Report;
use App\Models\Task;
use App\Models\WorkProgram;
use App\Policies\AdminPolicy;
use App\Policies\AuditLogPolicy;
use App\Policies\OperationalPolicy;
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
        Gate::policy(Admin::class, AdminPolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);

        foreach ([
            Division::class,
            OrganizationProfile::class,
            Position::class,
            Member::class,
            WorkProgram::class,
            Task::class,
            Activity::class,
            LpjDocument::class,
            FinancialCategory::class,
            FinancialTransaction::class,
            FinancialAttachment::class,
            Evaluation::class,
            Report::class,
            PublicContent::class,
        ] as $model) {
            Gate::policy($model, OperationalPolicy::class);
        }
    }
}
