<?php

namespace App\Http\Controllers;

use App\Models\BusinessSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class SystemVersionController extends Controller
{
    public function update(Request $request)
    {
        $input = $request->validate([
            'current_version' => ['required', 'string', 'max:32', 'regex:/^[0-9]+\.[0-9]+\.[0-9]+$/'],
        ]);

        $setting = BusinessSetting::where('type', 'current_version')->first() ?? new BusinessSetting;
        $setting->type = 'current_version';
        $setting->value = $input['current_version'];
        $setting->save();
        Cache::forget('business_settings');

        return redirect()->route('system_update')->with('system_version_updated', true);
    }
    public function updateMobile(Request $request)
    {
        $rules = array_fill_keys(array_keys(\App\Support\MobileVersions::FIELDS), [
            'required', 'string', 'max:32', 'regex:/^[0-9]+\.[0-9]+\.[0-9]+$/',
        ]);
        $input = $request->validate($rules);

        \Illuminate\Support\Facades\DB::transaction(function () use ($input) {
            foreach ($input as $key => $value) {
                $setting = BusinessSetting::where('type', $key)->first() ?? new BusinessSetting;
                $setting->type = $key;
                $setting->value = $value;
                $setting->save();
            }
        });
        Cache::forget('business_settings');

        return redirect()->route('system_update')->with('mobile_versions_updated', true);
    }

}
