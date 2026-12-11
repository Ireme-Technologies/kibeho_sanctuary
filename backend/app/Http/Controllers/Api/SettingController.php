<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    /** Internal settings that visitors must not be able to read. */
    private const PRIVATE = ['enquiry_routing'];

    public function index()
    {
        $settings = Setting::query()->whereNotIn('key', self::PRIVATE)->pluck('value', 'key');

        return response()->json($settings);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'settings' => ['required', 'array'],
        ]);

        foreach ($data['settings'] as $key => $value) {
            Setting::updateOrCreate(
                ['key' => $key],
                ['value' => $value]
            );
        }

        return $this->index();
    }

    public function show(string $key)
    {
        $setting = Setting::query()->whereNotIn('key', self::PRIVATE)->where('key', $key)->firstOrFail();

        return response()->json([
            'key' => $setting->key,
            'value' => $setting->value,
        ]);
    }
}
