<?php

namespace App\Http\Controllers;

use App\Services\OnlinePayments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * EasyKash's server-to-server callback after a payment (step 63): POST /payments/easykash/callback, set as the
 * Callback URL in EasyKash → Integration Settings. No CSRF token (bootstrap/app.php); the body's signatureHash is
 * checked instead (App\Services\EasyKash::verify()).
 */
class EasyKashController extends Controller
{
    public function callback(Request $request, OnlinePayments $online): JsonResponse
    {
        $status = $online->handleCallback($request->all());

        return response()->json(['ok' => $status === 200], $status);
    }
}
