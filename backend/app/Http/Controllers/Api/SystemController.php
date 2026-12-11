<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SystemController extends Controller
{
    /** For an uptime monitor: 503 when the database, disk or nightly backup needs attention. */
    public function health()
    {
        $checks = [];
        try {
            DB::select('select 1');
            $checks['database'] = true;
        } catch (\Throwable) {
            $checks['database'] = false;
        }
        $checks['disk'] = (@disk_free_space(storage_path()) ?: 0) > 500 * 1024 * 1024;
        $backups = glob(storage_path('app/backups/*.zip')) ?: [];
        $checks['backup'] = $backups && max(array_map('filemtime', $backups)) > time() - 48 * 3600;

        return response()->json(['ok' => ! in_array(false, $checks, true), 'checks' => $checks],
            in_array(false, $checks, true) ? 503 : 200);
    }

    public function routing()
    {
        return response()->json(Setting::query()->where('key', 'enquiry_routing')->first()?->value ?: (object) []);
    }

    public function updateRouting(Request $request)
    {
        $data = $request->validate([
            'routing' => ['present', 'array'],
            'routing.*' => ['nullable', 'email', 'max:255'],
        ]);
        Setting::updateOrCreate(['key' => 'enquiry_routing'], ['value' => array_filter($data['routing'])]);

        return $this->routing();
    }
}
