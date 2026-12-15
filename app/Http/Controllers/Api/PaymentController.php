<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PaymentService;
use Illuminate\Http\Request;

// Card payments.
//
//   POST /api/pay/paymob        the signed-in guest starts a payment for their own order
//   POST /api/pay/paymob/hook   Paymob's server tells us the result (no login: it is a webhook)
//
// Both do the real work in App\Services\PaymentService, which is also where the test switch
// and the signature check live.
class PaymentController extends Controller
{
    public function start(Request $request, PaymentService $pay)
    {
        $data = $request->validate(['order_id' => 'required|uuid']);
        $user = $request->user();
        if (! $user) {
            return response()->json(['error' => 'Please sign in'], 401);
        }

        return response()->json($pay->start($user, $data['order_id'], $request->headers->get('origin')));
    }

    public function hook(Request $request, PaymentService $pay)
    {
        return response()->json($pay->webhook($request->all(), (string) $request->query('hmac', '')));
    }
}
