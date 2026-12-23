<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SiteEvent;
use App\Support\ContentTypes;
use App\Support\Publications;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Counts views, shares and downloads of what the site publishes.
 * No IP address, name or cookie is kept: a visitor is a code that changes every day,
 * only used so that one person reloading a page is counted once.
 */
class StatisticsController extends Controller
{
    private const BOTS = '/bot|crawl|spider|slurp|facebookexternalhit|facebot|whatsapp|telegram|preview|headless|lighthouse|pingdom|curl|wget|python|okhttp/i';

    /** The same visitor counts once per item within this many minutes. */
    private const REPEAT = ['view' => 360, 'download' => 30, 'share' => 1, 'play' => 30];

    public function track(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', 'string', Rule::in(array_keys(Publications::MAP))],
            'id' => ['required', 'string', 'max:191'],
            'action' => ['required', Rule::in(Publications::ACTIONS)],
            'channel' => ['nullable', Rule::in(Publications::CHANNELS)],
            'source' => ['nullable', 'string', 'max:30'],
            'locale' => ['nullable', 'string', 'max:10'],
        ]);

        $agent = (string) $request->userAgent();
        if ($agent === '' || preg_match(self::BOTS, $agent) || Auth::guard('web')->user()?->isStaff()) {
            return response()->noContent();
        }
        if (! Publications::visible(Publications::find($data['type'], $data['id']))) {
            return response()->noContent();
        }

        $visitor = substr(hash_hmac('sha256', $request->ip().'|'.$agent.'|'.today()->toDateString(), (string) config('app.key')), 0, 16);
        $repeat = SiteEvent::query()
            ->where('visitor', $visitor)
            ->where('subject_type', $data['type'])
            ->where('subject_id', $data['id'])
            ->where('action', $data['action'])
            ->when($data['action'] === 'share', fn ($q) => $q->where('channel', $data['channel'] ?? null))
            ->where('created_at', '>=', now()->subMinutes(self::REPEAT[$data['action']]))
            ->exists();

        if (! $repeat) {
            SiteEvent::create([
                'subject_type' => $data['type'],
                'subject_id' => $data['id'],
                'action' => $data['action'],
                'channel' => $data['action'] === 'share' ? ($data['channel'] ?? 'native') : null,
                'source' => in_array($data['source'] ?? null, Publications::SOURCES, true) ? $data['source'] : 'direct',
                'locale' => preg_match('/^[a-z]{2,3}(-[a-z]{2})?$/i', (string) ($data['locale'] ?? '')) ? strtolower($data['locale']) : null,
                'device' => $this->device($agent),
                'visitor' => $visitor,
            ]);
        }

        return response()->noContent();
    }

    public function summary(Request $request)
    {
        $days = (int) $request->query('days', 30);
        $days = in_array($days, [7, 30, 90, 365], true) ? $days : 30;
        $since = today()->subDays($days - 1)->startOfDay();
        $type = $request->query('type');
        $type = is_string($type) && isset(Publications::MAP[$type]) ? $type : null;

        $base = fn () => SiteEvent::query()
            ->where('created_at', '>=', $since)
            ->when($type, fn ($q) => $q->where('subject_type', $type));

        $totals = array_fill_keys(Publications::ACTIONS, 0);
        foreach ($base()->select('action', DB::raw('count(*) as n'))->groupBy('action')->pluck('n', 'action') as $action => $n) {
            $totals[$action] = (int) $n;
        }
        $totals['visitors'] = (int) $base()->distinct()->count('visitor');

        $daily = [];
        for ($day = $since->copy(); $day->lte(today()); $day->addDay()) {
            $daily[$day->toDateString()] = ['date' => $day->toDateString(), 'view' => 0, 'download' => 0, 'share' => 0, 'play' => 0];
        }
        $rows = $base()->select(DB::raw('DATE(created_at) as day'), 'action', DB::raw('count(*) as n'))
            ->groupBy('day', 'action')->get();
        foreach ($rows as $row) {
            if (isset($daily[$row->day])) {
                $daily[$row->day][$row->action] = (int) $row->n;
            }
        }

        $group = fn (string $column, ?string $action = null) => $base()
            ->when($action, fn ($q) => $q->where('action', $action))
            ->whereNotNull($column)
            ->select($column.' as key', DB::raw('count(*) as n'))
            ->groupBy($column)->orderByDesc('n')
            ->pluck('n', 'key')->map(fn ($n) => (int) $n);

        return response()->json([
            'days' => $days,
            'since' => $since->toDateString(),
            'totals' => $totals,
            'daily' => array_values($daily),
            'sources' => $group('source', 'view'),
            'shareChannels' => $group('channel', 'share'),
            'devices' => $group('device', 'view'),
            'languages' => $group('locale', 'view'),
            'items' => $this->items($base()),
            'types' => collect(Publications::MAP)->map(fn ($meta) => $meta[0])->except(['pages']),
        ]);
    }

    private function items($query): array
    {
        $rows = $query->select(
            'subject_type',
            'subject_id',
            DB::raw("sum(case when action = 'view' then 1 else 0 end) as views"),
            DB::raw("sum(case when action = 'view' and source = 'whatsapp' then 1 else 0 end) as from_whatsapp"),
            DB::raw("sum(case when action = 'view' and source not in ('direct', 'search', 'link') then 1 else 0 end) as from_shares"),
            DB::raw("sum(case when action = 'download' then 1 else 0 end) as downloads"),
            DB::raw("sum(case when action = 'share' then 1 else 0 end) as shares"),
            DB::raw("sum(case when action = 'share' and channel = 'whatsapp' then 1 else 0 end) as whatsapp_shares"),
            DB::raw("sum(case when action = 'play' then 1 else 0 end) as plays"),
        )->groupBy('subject_type', 'subject_id')
            ->orderByDesc('views')->limit(200)->get();

        return $rows->map(function ($row) {
            $record = ContentTypes::find($row->subject_type, $row->subject_id);

            return [
                'type' => $row->subject_type,
                'typeLabel' => Publications::label($row->subject_type),
                'id' => $row->subject_id,
                'title' => $record ? ContentTypes::label($record) : 'Deleted item #'.$row->subject_id,
                'path' => Publications::path($row->subject_type, $record),
                'views' => (int) $row->views,
                'fromWhatsapp' => (int) $row->from_whatsapp,
                'fromShares' => (int) $row->from_shares,
                'downloads' => (int) $row->downloads,
                'shares' => (int) $row->shares,
                'whatsappShares' => (int) $row->whatsapp_shares,
                'plays' => (int) $row->plays,
            ];
        })->all();
    }

    private function device(string $agent): string
    {
        if (preg_match('/ipad|tablet|kindle|playbook|silk|(android(?!.*mobile))/i', $agent)) {
            return 'tablet';
        }

        return preg_match('/mobi|iphone|ipod|android|blackberry|opera mini|iemobile/i', $agent) ? 'mobile' : 'desktop';
    }
}
