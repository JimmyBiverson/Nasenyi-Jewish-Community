<?php

namespace App\Http\Controllers\Admin;

use App\Models\SiteSetting;
use App\Services\VisitorMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalyticsController
{
    public function index(Request $request): View
    {
        [$start, $end, $period] = $this->dates($request);
        $startDay = $start->toDateString();
        $endDay = $end->toDateString();
        $sessions = fn () => VisitorMetrics::sessions($startDay, $endDay);
        $views = fn () => VisitorMetrics::views($startDay, $endDay);
        $returningColumn = DB::connection()->getQueryGrammar()->wrap('returning');
        $daily = $sessions()->select('day')->selectRaw("count(*) as total, count(distinct visitor_id) as visitors, sum(case when {$returningColumn} = 1 then 1 else 0 end) as returning_count")
            ->groupBy('day')->orderBy('day')->get()->keyBy('day');
        $dailyViews = $views()->select('day')->selectRaw('count(*) as total')->groupBy('day')->pluck('total', 'day');
        $series = ['labels' => [], 'visits' => [], 'visitors' => [], 'views' => [], 'new' => [], 'returning' => []];
        for ($date = $start; $date <= $end; $date = $date->addDay()) {
            $key = $date->toDateString();
            $item = $daily[$key] ?? null;
            $series['labels'][] = $date->format('M j');
            $series['visits'][] = (int) ($item->total ?? 0);
            $series['visitors'][] = (int) ($item->visitors ?? 0);
            $series['views'][] = (int) ($dailyViews[$key] ?? 0);
            $series['returning'][] = (int) ($item->returning_count ?? 0);
            $series['new'][] = (int) ($item->total ?? 0) - (int) ($item->returning_count ?? 0);
        }

        $search = strtoupper(trim($request->string('visitor')->limit(60, '')->toString()));
        $length = (int) $start->diffInDays($end) + 1;

        return view('admin.analytics', [
            'start' => $startDay, 'end' => $endDay, 'period' => $period, 'series' => $series,
            'totals' => VisitorMetrics::totals($startDay, $endDay),
            'previous' => VisitorMetrics::totals($start->subDays($length)->toDateString(), $start->subDay()->toDateString()),
            'reports' => [
                'Visitor locations' => VisitorMetrics::bucket($sessions(), 'country', true),
                'Traffic sources' => VisitorMetrics::bucket($sessions(), 'source'),
                'Browsers' => VisitorMetrics::bucket($sessions(), 'browser'),
                'Devices' => VisitorMetrics::bucket($sessions(), 'device'),
                'Most visited pages' => VisitorMetrics::bucket($views(), 'path'),
                'Landing pages' => VisitorMetrics::bucket($sessions(), 'landing'),
                'Exit pages' => VisitorMetrics::bucket($sessions()->where('last_seen', '<', now()->subMinutes(30)), 'exit'),
            ],
            'sessions' => $sessions()->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('country', $search)->orWhere('visitor_id', 'like', strtolower(ltrim($search, '#')).'%');
            }))->latest('last_seen')->paginate(15)->withQueryString(),
            'settings' => VisitorMetrics::settings(),
        ]);
    }

    public function session(int $session): JsonResponse
    {
        $item = DB::table('visitor_sessions')->where('id', $session)->first();
        abort_unless($item, 404);

        return response()->json([
            'label' => self::label($item->visitor_id), 'country' => self::country($item->country),
            'device' => $item->device, 'browser' => $item->browser, 'platform' => $item->platform, 'source' => $item->source,
            'type' => $item->returning ? 'Returning visitor' : 'New visitor',
            'landing' => $item->landing, 'views' => $item->views,
            'activity' => DB::table('visitor_page_views')->where('visitor_session_id', $session)->latest('viewed_at')->limit(100)
                ->get(['path', 'viewed_at'])->map(fn ($view) => ['path' => $view->path, 'time' => self::time($view->viewed_at)]),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function export(Request $request): StreamedResponse
    {
        [$start, $end] = $this->dates($request);

        return response()->streamDownload(function () use ($start, $end): void {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Visitor reference', 'Date (EAT)', 'Country', 'Device', 'Browser', 'Traffic source', 'Views', 'Landing path', 'Returning'], escape: '');
            foreach (VisitorMetrics::sessions($start->toDateString(), $end->toDateString())->orderBy('id')->lazyById(500) as $row) {
                fputcsv($file, [self::label($row->visitor_id), self::time($row->started_at), self::country($row->country),
                    $row->device, $row->browser, $row->source, $row->views, $row->landing, $row->returning ? 'Yes' : 'No'], escape: '');
            }
            fclose($file);
        }, 'nasenyi-visitors-'.$start->toDateString().'.csv', ['Cache-Control' => 'private, no-store', 'Content-Type' => 'text/csv']);
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'retention_days' => ['required', 'integer', 'between:7,365'],
            'recipients' => ['nullable', 'string', 'max:1200'],
            'excluded_ips' => ['nullable', 'string', 'max:1200'],
            'frequency' => ['required', 'in:session,hourly,daily,weekly'],
            'quiet_start' => ['nullable', 'date_format:H:i', 'required_with:quiet_end'],
            'quiet_end' => ['nullable', 'date_format:H:i', 'required_with:quiet_start'],
        ]);

        foreach (['enabled', 'dashboard', 'email', 'first_only', 'filter_bots', 'pageview_alerts'] as $option) {
            $data[$option] = $request->boolean($option);
        }
        foreach (['recipients' => FILTER_VALIDATE_EMAIL, 'excluded_ips' => FILTER_VALIDATE_IP] as $key => $filter) {
            $values = array_values(array_unique(preg_split('/[\s,]+/', trim($data[$key] ?? ''), -1, PREG_SPLIT_NO_EMPTY)));
            if (count($values) > 20 || count(array_filter($values, fn ($value) => filter_var($value, $filter))) !== count($values)) {
                throw ValidationException::withMessages([$key => 'Enter up to 20 valid values separated by commas.']);
            }

            $data[$key] = $values;
        }
        if ($data['email'] && $data['recipients'] === []) {
            throw ValidationException::withMessages(['recipients' => 'Enter at least one recipient to enable email.']);
        }

        SiteSetting::updateOrCreate(['key' => 'visitor_analytics'], ['value' => json_encode($data)]);

        return back()->with('status', 'Analytics settings saved.');
    }

    public static function label(string $id): string
    {
        return 'Visitor #'.strtoupper(substr($id, 0, 8));
    }

    public static function country(?string $country): string
    {
        return $country && class_exists(\Locale::class) ? (\Locale::getDisplayRegion('und_'.$country, 'en') ?: $country) : ($country ?: 'Unknown');
    }

    public static function time(string $time): string
    {
        return CarbonImmutable::parse($time, config('app.timezone'))->setTimezone(VisitorMetrics::ZONE)->format('M j, H:i');
    }

    private function dates(Request $request): array
    {
        $validated = $request->validate([
            'period' => ['nullable', 'in:today,yesterday,7,30,month,last-month,year,custom'],
            'from' => ['required_if:period,custom', 'nullable', 'date_format:Y-m-d'],
            'to' => ['required_if:period,custom', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $today = CarbonImmutable::today(VisitorMetrics::ZONE);
        $period = $validated['period'] ?? '30';
        [$from, $to] = match ($period) {
            'today' => [$today, $today],
            'yesterday' => [$today->subDay(), $today->subDay()],
            '7' => [$today->subDays(6), $today],
            'month' => [$today->startOfMonth(), $today],
            'last-month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->startOfMonth()->subDay()],
            'year' => [$today->startOfYear(), $today],
            'custom' => [CarbonImmutable::parse($validated['from'], VisitorMetrics::ZONE), CarbonImmutable::parse($validated['to'], VisitorMetrics::ZONE)],
            default => [$today->subDays(29), $today],
        };
        if ($from->diffInDays($to) > 366 || $to->greaterThan($today)) {
            throw ValidationException::withMessages(['to' => 'Use a date range of up to one year ending today or earlier.']);
        }

        return [$from, $to, $period];
    }
}
