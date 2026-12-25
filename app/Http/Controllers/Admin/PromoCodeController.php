<?php

namespace App\Http\Controllers\Admin;

use App\Services\ActivityLog;
use App\Services\LogLine;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Billing\PromoCode;
use App\Models\User;
use App\Http\Helper;
use Exception;

class PromoCodeController extends Controller
{
    /**
     * Get a paginated list of promo codes filtered and sorted by search query and sorting criteria.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(){
        try {
            // Retrieve search query and sorting criteria from request
            $search = request()->input('search');
            $sorting = request()->input('sorting');

            // Fetch promo codes with optional search and sorting
            $promoCodes = PromoCode::when($search, fn ($query) => $query->where('code', 'LIKE', '%' . $search . '%'))
                ->when($sorting, fn ($query) => $query->orderBy(explode('-',$sorting)[0],explode('-',$sorting)[1]))
                ->select('*')
                ->selectRaw("DATE_FORMAT(expires_at, '%Y-%m-%d') as expires_date")
                ->orderByDesc('created_at')
                ->paginate(request()->input('per_page'));

            $promoCodes->map(function ($promoCode) {
                $promoCode->usage_status = $this->getUsage($promoCode);
                unset($promoCode->expires_at);
            });

            // Return paginated list of promo codes
            return response()->json([
                "promoCodes" => $promoCodes,
            ],200);  
        } catch (\Exception $e) {
            // Log and handle exceptions
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again.",
            ],500);
        }
    }

    /**
     * Get a list of available promo codes.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function availablePromoCode(){
        try {
            
            // Fetch promo codes with optional search and sorting
            $promoCodes = PromoCode::select('id', 'code', 'discount')
                ->orderByDesc('created_at')
                ->get();

            // Return paginated list of promo codes
            return response()->json([
                "promoCodes" => $promoCodes,
            ],200);  
        } catch (\Exception $e) {
            // Log and handle exceptions
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again.",
            ],500);
        }
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Coupon  $promoCode
     * @return \Illuminate\Http\Response
     */
    public function show($promo_code, User $user)
    {
        try {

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

    /**
     * Store a newly created promo code.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request){
        // Validate incoming request
        $request->validate([
            'code' => 'required|alpha_num|unique:promo_codes|max:255',
            'description' => 'required|string|max:255',
            'usable' => 'nullable|required_if:expires_date,null|integer|min:1',
            'discount' => 'required|numeric|min:1|max:99',
            'customer_type' => 'required|string|in:new_customer,all_customer',
            'expires_date' => 'nullable|date_format:Y-m-d',
        ]);

        try {
            // Create the promo code
            $promoCode = PromoCode::create([
                'code' => $request->code,
                'description' => $request->description,
                'usable' => $request->usable ? $request->usable : 0,
                'discount' => $request->discount,
                'customer_type' => $request->customer_type,
                'expires_at' => $request->expires_date,
            ]);

            // Store Activity
            ActivityLog::administrator('Promo Code', 'Create', LogLine::of('Promo code :code created: :discount% discount.', ['code' => $promoCode->code, 'discount' => $promoCode->discount]));

            // ✅ Success response: Promo Code Created Successfully.
            return response()->json([
                "message" => "The promo code is created.",
            ],200);
        } catch (\Exception $e) {
             // Log and handle exceptions
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again.",
            ],500);
        }
    }

    /**
     * Update an existing promo code.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Billing\PromoCode  $promoCode
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, PromoCode $promoCode){
        // validating incoming request 
        $request->validate([
            'code' => 'required|alpha_num|max:255|unique:promo_codes,code,' . $promoCode->id,
            'description' => 'required|string|max:255',
            'usable' => 'nullable|required_if:expires_date,null|integer|min:1',
            'discount' => 'required|numeric|min:1|max:99',
            'customer_type' => 'required|string|max:255|in:new_customer,all_customer',
            'expires_date' => 'nullable|date_format:Y-m-d',
        ]);

        try {
            $names = ['code' => 'code|text', 'discount' => 'discount in %|text', 'description' => 'description|text', 'customer_type' => 'who can use it', 'usable' => 'how often it can be used|text', 'expires_at' => 'last day'];
            $before = $promoCode->only(array_keys($names));

            // Update Promo code
            $promoCode->code = $request->code;
            $promoCode->discount = $request->discount;
            $promoCode->description = $request->description;
            $promoCode->customer_type = $request->customer_type;

            // Both usage limit and expiry date can be set together.
            // A promo code becomes unusable when either condition is reached first.
            $promoCode->usable = $request->usable ? $request->usable : 0;
            $promoCode->expires_at = $request->expires_date;

            // Store PromoCode data
            $promoCode->save();

            $changes = ActivityLog::changes($before, $promoCode->only(array_keys($names)), $names);
            if ($changes !== []) {
                ActivityLog::administrator('Promo Code', 'Update', LogLine::of('Promo code :code changed: :changes.', ['code' => $promoCode->code, 'changes' => $changes]));
            }

            // ✅ Success response: Promo Code Updated.
            return response()->json([
                "message" => "The promo code is saved.",
            ],200);
        } catch (\Exception $e) {
            // Log and handle exceptions
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again.",
            ],500);
        }
    }

    /**
     * Delete a promo code.
     *
     * @param  \App\Models\Billing\PromoCode  $promoCode
     * @return \Illuminate\Http\JsonResponse
     */
    public function delete(PromoCode $promoCode){
        try {
            // Store promo code name before deleting it
            $promoCodeName = $promoCode->code;

            // delete specified promo code
            $promoCode->delete();

            // Store Activity
            ActivityLog::administrator('Promo Code', 'Delete', LogLine::of('Promo code :code deleted.', ['code' => $promoCodeName]));

            // Success response
            return response()->json([
                "message" => "The promo code is deleted.",
            ],200);
        } catch (\Exception $e) {
            // Log and handle exceptions
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again.",
            ],500);
        }
    }

    /**
     * Determine the usage status of a promo code.
     *
     * @param App\Models\Billing\PromoCode $promoCode
     * @return string|null
     */
    public function getUsage($promoCode){
        // Check if the promo code has expired
        if ($promoCode->expires_at && $promoCode->expires_at < now()) {
            return __('Not Usable');

        // Check if the promo code's usage limit has been reached 
        } elseif (($promoCode->usable !== 0 && $promoCode->usable == $promoCode->usage)) {
            return __('Not Applicable');

        // Check if the promo code can still be used and has remaining uses
        } elseif ($promoCode->usable !== 0 && $promoCode->usage < $promoCode->usable) {
            return __('Limited (:count uses)', ['count' => $promoCode->usable - $promoCode->usage]);

        // Check if the promo code is unlimited and has not expired
        } elseif ($promoCode->usable == 0 && $promoCode->expires_at >= now()) {
            return __('Unlimited');
        } else {

        // If none of the above conditions are met, return null
            return null;
        }
    }
}