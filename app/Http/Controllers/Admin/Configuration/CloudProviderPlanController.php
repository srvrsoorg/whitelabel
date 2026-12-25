<?php

namespace App\Http\Controllers\Admin\Configuration;

use App\Services\ActivityLog;
use App\Services\LogLine;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use App\Models\Admin\Configuration\{CloudProvider, Plan};

class CloudProviderPlanController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @param  \App\Models\Admin\Configuration\CloudProvider  $cloudProvider
     * @return \Illuminate\Http\Response
     */
    public function index(CloudProvider $cloudProvider)
    {
        try {
            // Retrieve distinct regions and their codes associated with the cloud provider's plans
            $regions = $cloudProvider->plans()->select('region', 'region_code')->distinct('region')->get();

            // Initialize an array to hold plans organized by region
            $planArray = array();

            // Loop through each distinct region
            foreach($regions as $region) {
                // Get all plans for the current region
                $plans = $cloudProvider->plans()->whereRegion($region->region)->get();

                // Add the region and its associated plans to the planArray
                array_push($planArray, ['region' => $region->region, 'region_code' => $region->region_code, 'plans' => $plans]);
            }

            // Success response
            return response()->json([
                'plans' => $planArray
            ], 200);
        } catch (\Exception $e) {
            // Log and handle exceptions
            report($e);
            return response()->json([
                'message' => "Something went wrong. Please try again."
            ],500);
        }
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Admin\Configuration\CloudProvider  $cloudProvider
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request, CloudProvider $cloudProvider)
    {
        // Validate the incoming request data
        $request->validate([
            "region" => "required|string|max:255",
            "region_code" => "nullable|string|max:255",
            "plans" => "required|array",
            "plans.*" => "array",
            "plans.*.slug" => ["nullable", fn ($attribute, $value, $fail) => is_scalar($value) || $fail('The plans could not be read. Please load the page again.')],
        ]);

        // A plan on sale without its price would be free, with a price below 0 it would even add credits.
        foreach (array_filter($request->plans, fn ($plan) => ! empty($plan['is_visible'])) as $plan) {
            foreach (['amount', 'price'] as $price) {
                if (! is_numeric($plan[$price] ?? null) || $plan[$price] < 0 || $plan[$price] > 999999) {
                    throw ValidationException::withMessages(['plans' => 'Please enter a price for every plan that is on sale.']);
                }
            }
            foreach (['cpu_core', 'ram_size_in_mb', 'disk_size_in_gb'] as $size) {
                if (! is_numeric($plan[$size] ?? null) || $plan[$size] <= 0) {
                    throw ValidationException::withMessages(['plans' => 'The plans could not be read. Please load the page again.']);
                }
            }
        }

        try {
            // Loop through each plan provided in the request
            foreach($request->plans as $plan) {
                // Ensure 'region' and 'slug' are set before proceeding
                if(isset($request->region) && isset($plan['slug'])) {
                    if(isset($plan['is_visible']) && $plan['is_visible']) {
                        // Update or create a new plan entry if the plan is visible
                        $serverPlan = $cloudProvider->plans()->updateOrCreate([
                            'region' => $request->region,
                            'size_slug' => $plan['slug']
                        ],[
                            'region_code' => $request->region_code,
                            'name' => isset($plan['plan_name'])?$plan['plan_name']:null,
                            'type' => $plan['name'] ?? 'standard',
                            'cores' => $plan['cpu_core'],
                            'ram' => $plan['ram_size_in_mb'],
                            'disk' => $plan['disk_size_in_gb'],
                            'bandwidth' => isset($plan['bandwidth'])?$plan['bandwidth']:20,
                            'server_price' => $plan['price'],
                            'price_per_month' => $plan['amount'],
                            'visible' => true,
                        ]);
                    } else if($serverPlan = $cloudProvider->plans()->whereRegion($request->region)->where('size_slug', $plan['slug'])->first()) {
                        // If the plan is not visible, update its visibility status to false
                        $serverPlan->visible = false; 
                        $serverPlan->save();
                    }
                }
            }

            // The page sends every size of the location: one that is not there any more can't be ordered.
            if ($slugs = array_filter(array_column($request->plans, 'slug'))) {
                $cloudProvider->plans()->whereRegion($request->region)->whereNotIn('size_slug', $slugs)->update(['visible' => false]);
            }

            // Store Admin Activity
            $onSale = $cloudProvider->plans()->whereRegion($request->region)->onSale()->count();
            ActivityLog::administrator('Cloud Provider Plan', 'Update', LogLine::of('Plans of :company in the location :region saved. On sale there now: :count.', ['company' => ActivityLog::cloud($cloudProvider), 'region' => $request->region, 'count' => $onSale]));

            // Success response
            return response()->json([
                'message' => "The plans are saved."
            ], 200);
        } catch(\Exception $e) {
            // Log and handle exceptions
            report($e);
            return response()->json([
                'message' => "Something went wrong. Please try again."
            ],500);
        }
    }
}
