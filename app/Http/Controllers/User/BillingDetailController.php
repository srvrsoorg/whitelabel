<?php

namespace App\Http\Controllers\User;

use App\Services\ActivityLog;
use App\Services\LogLine;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Rules\NameRule;

class BillingDetailController extends Controller
{
    /**
     * Retrieve user billing details.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index()
    {
        try {
            // Retrieved authenticated user
            $user = auth()->user();

            // Fetch the billing details for the user
            $billingDetail = $user->billingDetail;

            // ✅ Success response with billing detail
            return response()->json([
                "billingDetail" => $billingDetail,
            ], 200);
        } catch (\Exception $e) {
            // ❌ Error response: Handle and respond to any exceptions
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again.",
            ], 500);
        }
    }

    /**
     * Store or update user billing details.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request)
    {
        // Validation rules
        $validationArray = [
            'name' => ['required', 'string', new NameRule, 'min:3', 'max:255'],
            'email' => 'required|email|max:255',
            'address' => 'required|string',
            'city' => 'required|string|max:255',
            'postal_code' => 'required|regex:/^[A-Z0-9\s\-]+$/i|min:3|max:15',
            'country' => 'required|string|max:255',
            'country_code' => 'required|string|max:255',
            'region' => 'required|string|max:255',
            'region_code' => 'required|string|max:255',
            'tax_numbers' => [
                "bail",
                "nullable",
                "array",
                function ($attribute, $value, $fail) {
                    foreach ($value as $taxVar) {
                        if (!isset($taxVar['name']) || !isset($taxVar['value'])) {
                            $fail("Each entry requires both a variable name and value.");
                            return;
                        }
                    }
                },
            ],
        ];

        // Validate the incoming request
        $request->validate($validationArray);

        try {
            // Retrieved authenticated user
            $user = auth()->user();

            $billingDetailData = [
                'name' => $request->name,
                'email' => $request->email,
                'address' => $request->address,
                'tax_numbers' => $request->tax_numbers,
                'city' => $request->city,
                'postal_code' => $request->postal_code,
                'country' => $request->country,
                'country_code' => $request->country_code,
                'region' => $request->region,
                'region_code' => $request->region_code,
            ];

            $before = $user->billingDetail()->first()?->only(array_keys($billingDetailData));
            $user->billingDetail()->updateOrCreate(['user_id' => $user->id], $billingDetailData);

            $changes = ActivityLog::changes($before ?? [], $billingDetailData, ['name' => 'name', 'email' => 'email', 'address' => 'address', 'city' => 'city', 'postal_code' => 'postal code', 'region' => 'region', 'country' => 'country', 'tax_numbers' => 'tax numbers']);
            if ($before === null || $changes !== []) {
                ActivityLog::customer($user, 'Billing', 'Update', $before === null ? LogLine::of('Billing details added.') : LogLine::of('Billing details changed: :changes.', ['changes' => $changes]));
            }

            // Success response: Return Billing Detail and a success message
            return response()->json([
                "message" => "The billing details are saved.",
            ], 200);
        } catch (\Exception $e) {
            // Error response: Handle and respond to any exceptions
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again.",
            ], 500);
        }
    }
}