<?php

use App\Jobs\SendVisitorNotifications;
use App\Services\VisitorMetrics;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(new SendVisitorNotifications)->everyMinute()->when(
    fn (): bool => VisitorMetrics::settings()['email']
        && DB::table('visitor_notification_logs')->where('kind', 'email')->where('delivery', 'pending')->exists()
);

Schedule::call(function (): void {
    $cutoff = now()->subDays(VisitorMetrics::settings()['retention_days']);
    DB::table('visitor_sessions')->where('last_seen', '<', $cutoff)->select('id')
        ->chunkById(500, fn ($rows) => DB::table('visitor_sessions')->whereIn('id', $rows->pluck('id'))->where('last_seen', '<', $cutoff)->delete());
    DB::table('analytics_visitors')->where('last_seen', '<', $cutoff)->delete();
})->name('visitor-analytics-retention')->daily()->withoutOverlapping();
