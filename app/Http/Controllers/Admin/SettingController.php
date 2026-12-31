<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Setting;
use App\Support\Khqr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SettingController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'shop_name' => 'required|string|max:100',
            'tagline' => 'nullable|string|max:150',
            'phone' => 'nullable|string|max:50',
            'address' => 'nullable|string|max:255',
            'hours' => 'nullable|string|max:100',
            'telegram' => 'nullable|url:http,https|max:255',
            'facebook' => 'nullable|url:http,https|max:255',
            'tiktok' => 'nullable|url:http,https|max:255',
            'exchange_rate' => 'required|integer|between:1,100000',
            'delivery_siem_reap' => 'nullable|numeric|between:0,1000',
            'delivery_province' => 'nullable|numeric|between:0,1000',
            'shop_khqr' => ['nullable', 'string', 'max:500', fn ($field, $text, $fail) => Khqr::read($text) ?: $fail('នេះមិនមែនជាអត្ថបទនៃ KHQR ទេ')],
            'khqr_currency' => ['sometimes', 'required', Rule::in([Khqr::DOLLAR, Khqr::RIEL])],
            'pay_on_website' => 'nullable|in:1',
            'payway_link' => ['nullable', 'regex:#^https://link\.payway\.com\.kh/[A-Za-z0-9]+$#'],
            'payway_methods' => ['nullable', 'regex:/^('.implode('|', Order::PAYWAY).')(,('.implode('|', Order::PAYWAY).'))*$/'],
            'return_days' => 'nullable|integer|between:0,365',
            'shop_lat' => 'nullable|required_with:shop_lng|numeric|between:9,15', // Cambodia
            'shop_lng' => 'nullable|required_with:shop_lat|numeric|between:102,108',
            'grab_base' => 'sometimes|required|integer|between:0,100000',
            'grab_per_km' => 'sometimes|required|integer|between:0,100000',
            'grab_min' => 'sometimes|required|integer|between:0,100000',
        ], ['payway_link.regex' => 'តំណត្រូវចាប់ផ្ដើមដោយ https://link.payway.com.kh/']);

        // The customers' money goes there, so only an owner may change it.
        if (! $request->user()->isOwner()) {
            unset($data['shop_khqr'], $data['khqr_currency'], $data['pay_on_website'], $data['payway_link'], $data['payway_methods']);
        }

        DB::transaction(function () use ($data) {
            foreach ($data as $key => $value) {
                Setting::updateOrCreate(['key' => $key], ['value' => $value]);
            }
        });

        return response()->json(Setting::values());
    }
}
