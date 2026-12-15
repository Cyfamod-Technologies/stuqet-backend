<?php
namespace App\Http\Controllers\Api\V2;

use Illuminate\Http\Request;

class AppVersionController extends Controller
{
    public function show(Request $request)
    {
        $input = $request->validate(['app' => 'nullable|in:customer,vendor', 'platform' => 'nullable|in:android,ios']);
        return response()->json(['version' => \App\Support\MobileVersions::minimum($input['app'] ?? 'customer', $input['platform'] ?? 'android')]);
    }
}
