<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Billing\{Transaction,PromoCode};
use App\Models\Admin\BillingDetail;
use App\Models\User\UserBillingDetail;
use App\Models\Admin\Configuration\Payment as PaymentConfig;
use App\Http\Helper;
use Razorpay\Api\Api;
use App\Enums\PaymentGateway as PaymentGatewayEnum;
use Exception;
use App\Rules\AmountFormatRule;
use App\Http\Utilities\Client;
use Illuminate\Support\Facades\Http;

use App\Services\Billing\{PaymentCheck, PaymentNotAccepted, Settlement};
use App\Models\Admin\Tax;

class TransactionController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index() {
        try {
            // Fetch transactions for the authenticated user and paginate the results
            $transactions = auth()->user()->transactions()
                ->select('id', 'payment_gateway', 'service', 'key', 'transaction_id', 'base_amount', 'final_amount', 'discount_amount', 'status', 'created_at')
                ->orderBy('created_at','DESC')
                ->paginate(request()->input('per_page'));

            // Return success response with the transactions
            return response()->json([
                'transactions' => $transactions
            ], 200);
        } catch (\Exception $e) {
            // Return error response if an exception occurs
            report($e);
            return response()->json([
                'message' => "Something went wrong. Please try again."
            ], 500);
        }
    }

    /**
     * Display the details of a transaction identified by its key.
     *
     * @param string $key The unique key of the transaction.
     * @return \Illuminate\Http\JsonResponse Response containing the transaction details.
     */
    public function show($key) {
        try {
            $user = auth()->user();
            
            $transaction = $user->transactions()->where('key', $key)
                ->select('id', 'user_id', 'transaction_id', 'base_amount', 'payment_gateway', 'discount_amount', 'tax_amount', 'final_amount', 'status', 'service', 'tax_numbers', 'address', 'company_address', 'company_tax_numbers', 'tax_details', 'paid_at', 'created_at')
                ->first();

            if(!$transaction){
                return response()->json([
                    "message" => "This transaction was not found.",
                ],404);
            }

            // Return success response with the transactions
            return response()->json([
                'transaction' => $transaction
            ],200);
        } catch (\Exception $e) {
            // Return error response if an exception occurs
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again.",
            ],500);
        }
    }

    /**
     * Store a new transaction for purchasing credits.
     *
     * @param Request $request The incoming request data.
     * @return \Illuminate\Http\JsonResponse Response indicating success or failure.
     */
    public function store(Request $request){
        // Retrieve enabled payment providers
        $provider = PaymentConfig::where('enabled', true)->pluck('provider')->toArray();
        
        // Retrieve the billing details
        $companyBillingDetails = BillingDetail::first();

         // Determine the minimum credits required for a transaction
        $minimumCredits = 1;
        if($companyBillingDetails && $companyBillingDetails->minimum_recharge_amount > 0) {
            $minimumCredits = (double) $companyBillingDetails->minimum_recharge_amount;
        }

        // Validate incoming request data
        $request->validate([
            'credits' => ['required', 'numeric', 'min:' . $minimumCredits, new AmountFormatRule],
            'payment_gateway' => ['required','in:' . implode(",", $provider)],
            'promo_code' => 'nullable|alpha_num',
        ]);

        $user = auth()->user();

        // Check for a promo code and validate it if provided
        if($request->post('promo_code')){
            if($promoCode = PromoCode::where('code',$request->post('promo_code'))->first()) {
                $message = Helper::checkPromoCodeValidate($user, $promoCode);
                if(is_bool($message) == false) {
                    // Error response
                    return response()->json([
                        'message' => $message
                    ],500);
                }
            } else {
                // Error response
                return response()->json([
                    'message' => "This promo code is not valid."
                ],500);
            }
        }

        try {
            $discountAmount = 0;

            // Calculate discount amount if a valid promo code is applied
            if(isset($promoCode) && $promoCode->type == 'discount' && $promoCode->discount > 0){
                // Record the used promo code
                $user->metas()->create([
                    'name' => 'used_promo_code',
                    'value' => $promoCode->code,
                ]);
                // Calculate discount amount
                $discountAmount = round($promoCode->discount * ($request->credits) / 100, 3);
            }

            // Calculate base amount after applying discount
            $baseAmount = $request->credits - $discountAmount;

            // Calculate tax amount
            $taxAmount = 0;
            $tax_details = [];
            if($companyBillingDetails && Tax::exists()){
                $calculatedTaxDetail = Helper::calculateTaxAmount($baseAmount, $user->getCountryCodeValue(), $user->getRegionCodeValue());
                $tax_details = $calculatedTaxDetail['tax_applied'];
                $taxAmount = $calculatedTaxDetail['tax_amount'];
            }

            // Fetch the user's billing details
            $billingDetail = $user->billingDetail;

            // Construct address details using helper function
            $companyAddress = $this->getDetails($companyBillingDetails);
            $billingAddress = $this->getDetails($billingDetail);

            // Create transaction instance
            $transaction = $user->transactions()->create([
                'promo_code_id' => isset($promoCode)?$promoCode->id:null,
                'service' => 'Add wallet credits.',
                'base_amount' => $baseAmount,
                'discount_amount' => $discountAmount,
                'tax_amount' => $taxAmount, 
                'final_amount' => $baseAmount + $taxAmount,
                'payment_gateway' => $request->payment_gateway,
                'key' => Helper::generateUniqueToken(32, 'transactions', 'key'),
                'company_address' => $companyAddress,
                'company_tax_numbers' => $companyBillingDetails ? $companyBillingDetails->tax_numbers : null,
                'tax_details' => $tax_details,
                'address' => $billingAddress,
                'tax_numbers' => $billingDetail ? $billingDetail->tax_numbers : null,
                'status' => 2,
            ])->refresh(); 

            // Success response: Transaction created
            return response()->json([
                "message" => "Please wait while we redirect you to complete the payment.",
                "transaction" => $transaction, 
            ],200);   
        } catch (\Exception $e) {
            // ❌ Error response: Handle and respond to any exceptions
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again.",
            ],500);
        }
    }

    public function checkout(Request $request)
    {
        // Retrieve the billing details
        $companyBillingDetails = BillingDetail::first();

         // Determine the minimum credits required for a transaction
        $minimumCredits = 1;
        if($companyBillingDetails && $companyBillingDetails->minimum_recharge_amount > 0) {
            $minimumCredits = (double) $companyBillingDetails->minimum_recharge_amount;
        }

        // Validate incoming request data
        $request->validate([
            'credits' => ['required', 'numeric', 'min:' . $minimumCredits, new AmountFormatRule],
            'promo_code' => 'nullable|alpha_num',
            'promo_code_type' => 'nullable|string',
        ]);

        try{
            $user = auth()->user();

            $promoCode = null;
            $discountAmount = 0;
            $baseAmount = $credits = round($request->credits, 3);

            if(!empty($request->promo_code)) {
                $promoCode = PromoCode::where('code', $request->promo_code)->first();
                if(!$promoCode) {
                    return response()->json([
                        'message' => "This promo code is not valid.",
                        'errors' => [
                            'promo_code' => ['This promo code is not valid.'],
                        ]
                    ],422);
                }

                // Check if promo code is valid
                if($request->promo_code_type != null && $request->promo_code_type != $promoCode->type) {
                    return response()->json([
                        'message' => "This promo code is not valid.",
                        'errors' => [
                            'promo_code' => ['This promo code is not valid.'],
                        ]
                    ],422);
                }

                // Check promo code validity and expiration
                $message = Helper::checkPromoCodeValidate($user, $promoCode);
                if(is_bool($message) == false) {
                    return response()->json([
                        'message' => $message,
                        'errors' => [
                            'promo_code' => [$message],
                        ]
                    ],422);
                }

                // Check if promo code is active
                if($promoCode->expires_at) {
                    $promoCode->active = $promoCode->expires_at->isFuture();
                } else {
                    $promoCode->active = true;
                }

                if(isset($promoCode) && $promoCode->type == 'discount' && $promoCode->discount > 0){
                    // Calculate discount amount
                    $discountAmount = round($promoCode->discount * ($credits) / 100, 3);
                }
    
                // Calculate base amount after applying discount
                $baseAmount = $credits - $discountAmount;
            }

            $data = [];
            $data['sub_total'] = $credits;
            $data['base_amount'] = $baseAmount;
            $calculatedTaxDetail = Helper::calculateTaxAmount($baseAmount, $user->getCountryCodeValue(), $user->getRegionCodeValue());
            $data['tax_amount'] = $calculatedTaxDetail['tax_amount'];
            $data['discount_amount'] = $discountAmount;
            $data['final_amount'] = $baseAmount + $data['tax_amount'];
            $data['tax_detail'] = $calculatedTaxDetail['tax_applied'];

            return response()->json([
                'checkout' => $data,
                'promo_code' => $promoCode
            ]);
        }catch (\Exception $e) {
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again.",
            ], 500);
        }
    }

    /**
     * Helper function to construct billing details.
     *
     * @param mixed $details
     * @return array|null
     */
    protected function getDetails($details){
        return $details ? [
            'name' => $details->name ?? null,
            'email' => $details->email ?? null,
            'address' => $details->address .", ". $details->city . ", " . $details->region . ", " . $details->country . ", " . $details->postal_code,
        ] : null;
    }

    /**
     * Execute the transaction identified by its key.
     *
     * @param string $key The unique key of the transaction.
     * @return \Illuminate\Http\JsonResponse Response indicating success or failure.
     */
    public function execute($key){
        $transaction = auth()->user()->transactions()->where('key', $key)->first();
        if (! $transaction) {
            return response()->json(['message' => 'This transaction was not found.'], 404);
        }
        if ((int) $transaction->status !== 2) {
            return response()->json([
                'message' => (int) $transaction->status === 0 ? 'This transaction is failed. Please try again!' : 'Transaction already compeletd!',
            ], 500);
        }

        // Retrieve user associated with the transaction
        $user = $transaction->user;

        // Retrieve payment provider associated with the transaction
        $provider = $transaction->payment_gateway;

        // Check if the payment provider is enabled
        if(!$paymentConfig = PaymentConfig::where('provider',$provider)->where('enabled', true)->first()){
            return response()->json([
                'message' => "Payments with $provider are not possible at the moment. Please choose another way."
            ],500);
        }

        $currency = Helper::currency()["currency"];

        // Process payment based on the payment gateway
        if($provider == PaymentGatewayEnum::RAZORPAY()) {
            try {

                // Create order with Razorpay
                $api = new Api($paymentConfig->client_id, $paymentConfig->client_secret);
                $order = $api->order->create(array(
                    'receipt' => "$transaction->id",
                    'notes' => ['transaction_key' => $transaction->key],
                    'amount' => PaymentCheck::units($transaction),
                    'currency' => $currency,
                ));

                // Update transaction with payment link
                $transaction->payment_link = $order['id'];
                $transaction->save();
            } catch (\Exception $e) {
                // ❌ Error response: Handle and respond to any exceptions
                report($e);
                return response()->json([
                    "message" => $e->getMessage() ? $e->getMessage() : "Something went wrong. Please try again.",
                ],500);
            }
        } elseif ($provider == PaymentGatewayEnum::PAYPAL()){
            try {
                $provider = PaymentCheck::paypalClient($paymentConfig);

                // Create order with PayPal
                $response = $provider->createOrder([
                    "intent" => "CAPTURE",
                    "application_context" => [
                        "return_url" => url(config('app.url')."/verify-transaction/$transaction->key?state=".request()->get('state')),
                        "cancel_url" => url(config('app.url')."/verify-transaction/$transaction->key?state=".request()->get('state')),
                    ],
                    "purchase_units" => [
                        0 => [
                            "custom_id" => $transaction->key,
                            "amount" => [
                                "currency_code" => $currency,
                                "value" => PaymentCheck::decimal($transaction),
                            ]
                        ]
                    ]
                ]);

                // Check if order creation was successful
                if (isset($response['id']) && $response['id'] != null) {
                    // redirect to approve href
                    foreach ($response['links'] as $links) {
                        if ($links['rel'] == 'approve') {
                            // Update transaction with payment link
                            $transaction->payment_link = $links['href'];
                            $transaction->save();
                        }
                    }
                    // Check payment link is set
                    if(!$transaction->payment_link) {
                        return response()->json([
                            "message" => "Something went wrong. Please try again.",
                        ],500);
                    }
                } else {
                    return response()->json([
                        "message" => "Something went wrong. Please try again.",
                    ],500);
                }
            } catch (\Exception $e) {
                report($e);
                return response()->json([
                    "message" => $e->getMessage() ? $e->getMessage() : "Something went wrong. Please try again."
                ],500);
            }
        } elseif($provider == PaymentGatewayEnum::STRIPE()){
            try {
                // Retrieve user associated with the transaction
                $user = $transaction->user;

                // Create or get Stripe customer for the user
                $user->createOrGetStripeCustomer();

                // Update Stripe customer with address information
                $user->updateStripeCustomer([
                    'address' => [
                        'state' => $user->getRegionNameValue(),
                        'country' => $user->getCountryCodeValue(),
                    ],
                    'shipping' => [
                        'name' => $user->name,
                        'address' => [
                            'line1' => $user->getRegionNameValue(),
                            'country' => $user->getCountryCodeValue(),
                        ]
                    ],
                ]);

                // Prepare Stripe checkout charge parameters
                $checkoutCharge = $user->checkoutCharge(PaymentCheck::units($transaction), 'Add wallet credits', 1, [
                    'mode' => 'payment',
                    'client_reference_id' => $transaction->key,
                    'currency' => $currency,
                    'billing_address_collection' => 'auto',
                    'success_url' => url(config('app.url')."/verify-transaction/$transaction->key?state=".request()->get('state')."&session_id={CHECKOUT_SESSION_ID}"),
                    'cancel_url' => url(config('app.url')."/verify-transaction/$transaction->key?state=".request()->get('state')."&session_id={CHECKOUT_SESSION_ID}"),
                ]);

                // Check if checkout charge URL is available
                if($checkoutCharge->url) {
                    // Update transaction with payment link
                    $transaction->payment_link = $checkoutCharge->url;
                    $transaction->save();
                }else{
                    return response()->json([
                        "message" => "Something went wrong. Please try again.",
                    ],500);
                }
            } catch (\Exception $e) {
                // ❌ Error response: Handle and respond to any exceptions
                report($e);
                return response()->json([
                    "message" => $e->getMessage() ? $e->getMessage() : "Something went wrong. Please try again.",
                ],500);
            }
        } elseif($provider == PaymentGatewayEnum::CASHFREE()){
            try {

                $requestData = [
                    'link_id' => $transaction->key,
                    'link_amount' => PaymentCheck::decimal($transaction),
                    'link_currency' => $currency,
                    'link_purpose' => $transaction->service,
                    'customer_details' => [
                        'customer_email' => $user->email,
                        'customer_phone' => $user->mobile_no ?? "9876543210",
                        'customer_name' => $user->name
                    ],
                    'link_meta' => [
                        'return_url' => url(config('app.url')."/verify-transaction/$transaction->key?state=".request()->get('state'))
                    ]
                ];

                $response = Client::cashfree("links", 'POST', $paymentConfig->client_id, $paymentConfig->client_secret, $paymentConfig->mode, $requestData);

                if (isset($response['error'])) {
                    // Error response
                    return response()->json([
                        "message" => $response['message'],
                    ], 500);
                }

                $paymentLink = json_decode($response);
                if ($paymentLink && isset($paymentLink->link_url)) {
                    $transaction->payment_link = $paymentLink->link_url;
                    $transaction->save();
                } else {
                    return response()->json([
                        "message" => "Something went wrong. Please try again."
                    ], 500);
                }
            } catch (\Exception $e) {
                report($e);
                return response()->json([
                    "message" => $e->getMessage() ? $e->getMessage() : "Something went wrong. Please try again."
                ],500);
            }
        } elseif ($provider == PaymentGatewayEnum::LEMONSQUEEZY()) {
            try {
                $response = Http::withToken($paymentConfig->client_id)
                    ->withHeaders(['Accept' => 'application/vnd.api+json', 'Content-Type' => 'application/vnd.api+json'])
                    ->post('https://api.lemonsqueezy.com/v1/checkouts', [
                        'data' => [
                            'type' => 'checkouts',
                            'attributes' => [
                                'custom_price' => PaymentCheck::units($transaction),
                                'product_options' => [
                                    'redirect_url' => url(config('app.url') . "/verify-transaction/$transaction->key?state=" . request()->get('state')),
                                ],
                                'checkout_data' => (function () use ($transaction) {
                                    $user    = $transaction->user;
                                    $billing = $user->billingDetail;

                                    $data = [
                                        'email'  => ($billing->email ?? null) ?: $user->email,
                                        'name'   => ($billing->name  ?? null) ?: $user->name,
                                        'custom' => ['transaction_key' => $transaction->key],
                                    ];

                                    $billingAddress = array_filter([
                                        'country' => $user->getCountryCodeValue() ?: null,
                                        'zip'     => $billing->postal_code ?? null,
                                    ]);

                                    if (!empty($billingAddress)) {
                                        $data['billing_address'] = $billingAddress;
                                    }

                                    return $data;
                                })(),
                            ],
                            'relationships' => [
                                'store'   => ['data' => ['type' => 'stores',   'id' => (string) $paymentConfig->mode]],
                                'variant' => ['data' => ['type' => 'variants', 'id' => (string) $paymentConfig->variant_id]],
                            ],
                        ],
                    ]);

                if (!$response->successful() || !$url = $response->json('data.attributes.url')) {
                    return response()->json([
                        "message" => $response->json('errors.0.detail') ?? "Failed to create LemonSqueezy checkout.",
                    ], 500);
                }

                $transaction->payment_link = $url;
                $transaction->save();
            } catch (\Exception $e) {
                report($e);
                return response()->json([
                    "message" => $e->getMessage() ?: "Something went wrong. Please try again.",
                ], 500);
            }
        } else {
            return response()->json([
                "message" => "This payment method was not found."
            ],404);
        }

        unset($transaction->user);

        // ✅ Success response
        return response()->json([
            'message' => "You can pay now.",
            'transaction' => $transaction,
            // What Razorpay's own window wants to know.
            'order' => ['amount' => PaymentCheck::units($transaction), 'currency' => $currency],
        ],200);
    }

    /**
     * Verify the payment for the transaction with the given key.
     *
     * @param string $key The unique key of the transaction.
     * @return \Illuminate\Http\JsonResponse Response indicating success or failure.
     */
    public function verify($key)
    {
        try {
            $transaction = auth()->user()->transactions()->where('key', $key)->first();
            if (! $transaction || (int) $transaction->status === 3) {
                return response()->json(['message' => 'This transaction was not found.'], 404);
            }

            // Its webhook, or this same page a moment ago.
            if ((int) $transaction->status === 1) {
                return response()->json(['message' => 'Your payment was received.'], 200);
            }

            $provider = $transaction->payment_gateway;
            if (! $paymentConfig = PaymentConfig::where('provider', $provider)->where('enabled', true)->first()) {
                return response()->json(['message' => "Payments with $provider are not possible at the moment."], 500);
            }

            $paymentId = app(PaymentCheck::class)->paid($transaction, $paymentConfig, request()->all());
            app(Settlement::class)->settle($transaction, $paymentId);

            return response()->json(['message' => 'Your payment was received.'], 200);
        } catch (PaymentNotAccepted $e) {
            if ($e->failed) {
                app(Settlement::class)->fail($transaction);
            }

            return response()->json(['message' => $e->getMessage()], $e->status);
        } catch (\Exception $e) {
            report($e);

            return response()->json(['message' => 'The payment could not be checked. Please try again in a few minutes.'], 500);
        }
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Coupon  $promoCode
     * @return \Illuminate\Http\Response
     */
    public function promocodeShow($promo_code)
    {
        try {

            $user = auth()->user();

            // Find promo code by requested code
            if(!$promoCode = PromoCode::where('code', $promo_code)->first()) {
                // Error response
                return response()->json([
                    'message' => "This promo code is not valid."
                ],500);
            }

            // Check promo code validity and expiration
            $message = Helper::checkPromoCodeValidate($user, $promoCode);
            if(is_bool($message) == false) {
                // Error response
                return response()->json([
                    'message' => $message
                ],500);
            }

            // Check if promo code is active
            if($promoCode->expires_at) {
                $promoCode->active = $promoCode->expires_at->isFuture();
            } else {
                $promoCode->active = true;
            }

            // Success response with promo code details
            return response()->json([
                'promo_code' => $promoCode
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
