<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use NotificationChannels\WebPush\PushSubscription;

class PushSubscriptionController extends Controller
{
    public function store(Request $request)
    {
        $validator = validator($request->all(), [
            'endpoint' => 'required|url|max:2048',
            'keys.auth' => 'required|string|max:255',
            'keys.p256dh' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'The browser subscription could not be validated.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $user = Auth::user();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated'], 401);
        }

        $endpoint = $request->input('endpoint');
        $key = $request->input('keys.p256dh');
        $token = $request->input('keys.auth');

        try {
            // Replace this endpoint's stale row before linking the current subscription.
            PushSubscription::where('endpoint', $endpoint)->delete();

            $user->pushSubscriptions()->create([
                'endpoint' => $endpoint,
                'public_key' => $key,
                'auth_token' => $token,
                'content_encoding' => $request->input('contentEncoding', 'aes128gcm'),
            ]);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'Device subscription is temporarily unavailable. Please try again later.',
            ], 503);
        }

        return response()->json(['success' => true, 'message' => 'Device successfully subscribed.']);
    }
}
