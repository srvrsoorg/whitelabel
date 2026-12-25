<?php

namespace App\Http\Controllers\Admin\Configuration;

use App\Services\ActivityLog;
use App\Services\LogLine;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Models\Admin\Configuration\Payment;
use App\Enums\PaymentGateway as PaymentGatewayEnum;

class PaymentController extends Controller
{
    /**
     * Store or update payment configuration.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request) {
        
        // Validate incoming request data
        $request->validate([
            'provider' => 'required|in:Stripe,Paypal,Razorpay,Cashfree,Lemonsqueezy',
            'client_id' => 'required|string|max:2000',
            'client_secret' => 'required|string|max:255',
            'mode' => [
                'nullable',
                'required_if:provider,Paypal',
                'required_if:provider,Cashfree',
                'required_if:provider,Lemonsqueezy',
                Rule::when(
                    in_array($request->provider, ['Paypal', 'Cashfree']),
                    ['in:sandbox,live']
                ),
            ],
            'variant_id' => 'nullable|required_if:provider,Lemonsqueezy|string|max:255',
        ],[
            'mode.required_if' => "The mode field is required.",
            'variant_id.required_if' => "The variant ID field is required.",
        ]);

        try {
            if ($request->provider == PaymentGatewayEnum::CASHFREE()) {
                $request->mode = $request->mode == 'live' ? 'production' : $request->mode;
            }

            // Store or update payment configuration
            Payment::updateOrCreate([
                'provider' => $request->provider],[
                'client_id' => $request->client_id,
                'client_secret' => $request->client_secret,
                'mode' => $request->mode ?? "live",
                'variant_id' => $request->variant_id,
                'enabled' => true
            ]);

            //  Activity
            ActivityLog::administrator('Payment', 'Update', LogLine::of('Settings of the payment company :company saved. It is switched on.', ['company' => $request->provider]));

            // :white_check_mark: Success response
            return response()->json([
                'message' => __('The settings of :company are saved.', ['company' => $request->provider])
            ],200);

        } catch (\Exception $e) {
            // Log and handle exceptions
            report($e);
            return response()->json([
                'message' => "Something went wrong. Please try again."
            ],500);
        }
    }

    /**
     * Retrieve all payment configurations.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index() {
        try {

            return response()->json([
                'paymentConfigs' => Payment::get()
            ],200);

        } catch (\Exception $e) {
            // Log and handle exceptions
            report($e);
            return response()->json([
                'message' => "Something went wrong. Please try again."
            ],500);
        }
    }

    /**
     * Disable a specific payment configuration.
     *
     * @param  \App\Models\Admin\Configuration\Payment  $payment
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Payment $payment) {
        try {

            $payment->enabled = false;
            $payment->save();

            //  Activity
            ActivityLog::administrator('Payment', 'Update', LogLine::of('Payment company :company switched off.', ['company' => $payment->provider]));

            // Success Response
            return response()->json([
                'message' => __(':company is switched off.', ['company' => $payment->provider])
            ],200);

        } catch (\Exception $e) {
            // Log and handle exceptions
            report($e);
            return response()->json([
                'message' => "Something went wrong. Please try again."
            ],500);
        }
    }
}
