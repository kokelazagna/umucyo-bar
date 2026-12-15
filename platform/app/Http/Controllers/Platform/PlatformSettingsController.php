<?php

namespace App\Http\Controllers\Platform;

use App\Support\Billing\PlatformSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** D-120: the platform settings (PlatformSettings), for platform administrators. */
class PlatformSettingsController
{
    public function __construct(private readonly PlatformSettings $settings) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->settings->all()]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'seller_name' => ['required', 'string', 'max:120'],
            'seller_address' => ['nullable', 'string', 'max:180'],
            'seller_phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+() -]+$/'],
            'seller_email' => ['nullable', 'email', 'max:120'],
            'seller_tin' => ['nullable', 'digits:9'],
            'setup_fee' => ['required', 'integer', 'min:0', 'max:100000000'],
            'due_days' => ['required', 'integer', 'min:1', 'max:90'],
        ], ['seller_tin.digits' => 'A TIN has 9 digits.'], ['seller_name' => 'business name', 'seller_phone' => 'phone', 'seller_email' => 'e-mail', 'setup_fee' => 'set-up fee']);

        return response()->json(['data' => $this->settings->save($data, Auth::guard('platform')->user())]);
    }
}
