<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Push;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Devices that are told about new orders, and the shop's Firebase project that reaches the phones. Its key goes in and never comes out. */
class PushController extends Controller
{
    public function __construct(private Push $push) {}

    public function keys(): JsonResponse
    {
        return response()->json($this->push->keys());
    }

    public function keep(Request $request): JsonResponse
    {
        $data = $request->validate(['kind' => 'required|in:app,web', 'address' => 'required|string|max:2000']);

        return response()->json(['hash' => $this->push->keep($request->user(), $data['kind'], $data['address'])]);
    }

    public function forget(Request $request): Response
    {
        $this->push->forget($request->user(), $request->validate(['address' => 'required|string|max:2000'])['address']);

        return response()->noContent();
    }

    public function show(): JsonResponse
    {
        return response()->json($this->push->status());
    }

    public function connect(Request $request): JsonResponse
    {
        $this->push->connect($request->validate(['files' => 'required|array|max:2', 'files.*' => 'required|string|max:20000'])['files']);

        return $this->show();
    }

    public function test(): JsonResponse
    {
        return response()->json(['sent' => $this->push->test()]);
    }

    public function disconnect(): JsonResponse
    {
        $this->push->disconnect();

        return $this->show();
    }
}
