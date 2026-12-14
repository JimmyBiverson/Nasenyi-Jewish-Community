<?php

namespace App\Services;

use App\Jobs\SendWebsiteAlert;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use stdClass;
use Throwable;

class WebsiteAlerts
{
    public const INBOX = 'info@nasenyijewishcommunity.or.ug';

    public static function record(string $kind, int $id, string $event, string $label): void
    {
        $key = "$kind:$id:$event";
        try {
            if (DB::table('website_alerts')->insertOrIgnore([
                'event_key' => $key, 'kind' => $kind, 'record_id' => $id, 'label' => $label,
                'created_at' => now(), 'updated_at' => now(),
            ])) {
                SendWebsiteAlert::dispatch($key)->afterCommit();
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    public static function recent(int $limit = 8): Collection
    {
        return DB::table('website_alerts')->latest('id')->limit($limit)->get();
    }

    public static function url(stdClass $alert, bool $absolute = false): string
    {
        $route = match ($alert->kind) {
            'contact', 'quotation' => 'admin.inbox.show',
            'booking' => 'admin.accommodation.booking',
            'donation' => 'admin.donations.show',
        };

        return route($route, [$alert->record_id], $absolute);
    }

    public static function retryPending(): void
    {
        if (! Schema::hasTable('website_alerts') || in_array(config('mail.default'), ['array', 'log'], true)) {
            return;
        }
        DB::table('website_alerts')->where('delivery', 'pending')->where('created_at', '<', now()->subMinutes(2))
            ->orderBy('id')->limit(50)->pluck('event_key')->each(fn (string $key) => SendWebsiteAlert::dispatch($key));
    }
}
