<?php

namespace App\Http\Controllers\Admin\Installation;

use App\Services\Branding\CentralBrand;
use App\Services\Central\CentralException;
use Illuminate\Http\JsonResponse;
use App\Services\ActivityLog;
use App\Services\LogLine;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Admin\{SiteSetting, BillingDetail, Smtp};
use App\Models\Admin\Configuration\{Payment, Plan};
use App\Http\Helper;
use App\Services\Central\CentralApi;
use App\Services\Branding\ColorPalette;
use Storage;
use App\Rules\NameRule;

class SiteSettingController extends Controller
{
    /** What a change of the brand names in the log. */
    private const BRAND = ['app_name' => 'name|text', 'tag_line' => 'tag line|text', 'color_code' => 'colour|text', 'logo' => 'logo', 'logo_dark' => 'dark logo', 'icon' => 'icon', 'icon_dark' => 'dark icon', 'favicon' => 'favicon'];

    /**
     * Retrieve and return site settings.
     *
     * @return \Illuminate\Http\Response|null
     */
    public function index()
    {
        try {
            // Return the site setting
            return Helper::siteSetting();
        } catch(\Exception $e) {
            // ❌ Error response: Handle and respond to any exceptions
            report($e);
            return null;
        }
    }

    /**
     * Store or update site setting.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request)
    {
        // Validate the incoming request data
        $request->validate([
            'sa_org_id' => 'required|integer',
            'app_name' => ['required', 'string', 'max:255', 'not_regex:/[<>\p{Cc}]/u'],
            'logo' => 'nullable|image|mimes:jpeg,jpg,png,ico',
            'icon' => 'nullable|image|mimes:jpeg,jpg,png,ico',
            'logo_dark' => 'nullable|image|mimes:jpeg,jpg,png,ico',
            'icon_dark' => 'nullable|image|mimes:jpeg,jpg,png,ico',
            'remove_logo_dark' => 'sometimes|boolean',
            'remove_icon_dark' => 'sometimes|boolean',
            'favicon' => 'nullable|image|mimes:jpeg,jpg,png,ico',
            'color_code' => ['required', 'max:255', 'regex:/^([a-f0-9]{6}|[a-f0-9]{3})$/i'],
            'tag_line' => 'required|string',
            'analytics' => 'nullable|string|max:255',
            'header' => 'nullable|string',
            'footer' => 'nullable|string',
        ],[
            'sa_org_id.required' => "The organization field is required." 
        ]);

        try {
            // Retrieved authenticated user
            $user = auth()->user();

            // Check if a SiteSetting exists or create a new one
            if(!$siteSetting = SiteSetting::first()) {
                $siteSetting = new SiteSetting;
            }

            $names = self::BRAND + ['sa_org_id' => 'organization of new servers', 'analytics' => 'analytics', 'header' => 'header code', 'footer' => 'footer code'];
            $before = $siteSetting->only(array_keys($names));

            // Create or Update
            $siteSetting->sa_org_id = $request->sa_org_id;
            $siteSetting->app_name = $request->app_name;
            $siteSetting->tag_line = $request->tag_line;
            $siteSetting->analytics = $request->analytics;
            $siteSetting->header = $request->header;
            $siteSetting->footer = $request->footer;

            $siteSetting->color_code = ltrim($request->color_code, '#');
            $siteSetting->color_palette = (new ColorPalette)->forColor($siteSetting->color_code);

            // Delete old logo, icon, and favicon if new files are uploaded
            $this->deleteOldFile("logo/$siteSetting->logo", $request->file('logo'));
            $this->deleteOldFile("icon/$siteSetting->icon", $request->file('icon'));
            $this->deleteOldFile("favicon/$siteSetting->favicon", $request->file('favicon'));

            // Store logo file
            if(isset($request->logo)) {
                $logo = $request->file('logo');

                if ($logo && $logo->isValid()) {
                    $logoName = $logo->getUuidName();
                    Storage::disk('public')->putFileAs('logo', $logo, $logoName);
                    $siteSetting->logo = $logoName;
                } else {
                    // ❌ Error response: Invalid logo
                    return response()->json([
                        'message' => "This logo can't be used. Please choose another picture."
                    ],500);
                }
            }

            // Store only icon file
            if(isset($request->icon)) {
                $icon = $request->file('icon');

                if ($icon && $icon->isValid()) {
                    $smallLogoName = $icon->getUuidName();
                    Storage::disk('public')->putFileAs('icon', $icon, $smallLogoName);
                    $siteSetting->icon = $smallLogoName;
                } else {
                    // ❌ Error response: Invalid icon
                    return response()->json([
                        'message' => "This icon can't be used. Please choose another picture."
                    ],500);
                }
            }

            // Store favicon file
            if(isset($request->favicon)) {
                $favicon = $request->file('favicon');

                if ($favicon && $favicon->isValid()) {
                    $faviconName = $favicon->getUuidName();
                    Storage::disk('public')->putFileAs('favicon', $favicon, $faviconName);
                    $siteSetting->favicon = $faviconName;
                } else {
                    // ❌ Error response: Invalid favicon icon
                    return response()->json([
                        'message' => "This favicon can't be used. Please choose another picture."
                    ],500);
                }
            }

            // For the dark theme. Without one the normal picture is shown there too.
            foreach (['logo_dark', 'icon_dark'] as $dark) {
                $file = $request->file($dark);
                if ($file === null && ! $request->boolean("remove_{$dark}")) {
                    continue;
                }
                if ($siteSetting->{$dark}) {
                    Storage::disk('public')->delete($dark.'/'.basename($siteSetting->{$dark}));
                }
                $siteSetting->{$dark} = null;
                if ($file !== null) {
                    $name = $file->getUuidName();
                    Storage::disk('public')->putFileAs($dark, $file, $name);
                    $siteSetting->{$dark} = $name;
                }
            }

            // Save the site setting
            $siteSetting->save();
            
            \Artisan::call("queue:restart");
            
            $changes = ActivityLog::changes($before, $siteSetting->only(array_keys($names)), $names);
            if ($changes !== []) {
                ActivityLog::administrator('Whitelabel', 'Update', LogLine::of('Site settings changed: :changes.', ['changes' => $changes]), $user);
            }

            // ✅ Success response
            return response()->json([
                "message" => "The site settings are saved."
            ],200);

        } catch (\Exception $e) {
            // ❌ Error response
            report($e);
            return response()->json([
                'message' => "Something went wrong. Please try again.",
            ],500);
        }
    }
    
    /** Copies the Whitelabel of the reseller's ServerAvatar account over the brand here. */
    public function copyBrand(CentralBrand $central): JsonResponse
    {
        $settings = SiteSetting::query()->firstOrFail();
        $before = $settings->only(array_keys(self::BRAND));
        try {
            $missing = $central->copyTo($settings);
        } catch (CentralException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }
        if ($missing === null) {
            return response()->json(['message' => 'There is no Whitelabel in your ServerAvatar account yet. Please fill it in there first.'], 409);
        }

        // The emails are made by processes that know only the old brand.
        \Artisan::call('queue:restart');
        $changes = ActivityLog::changes($before, $settings->only(array_keys(self::BRAND)), self::BRAND);
        if ($changes !== []) {
            ActivityLog::administrator('Whitelabel', 'Update', LogLine::of('Whitelabel copied from ServerAvatar. Changed: :changes.', ['changes' => $changes]));
        }

        return response()->json([
            'message' => $missing === [] ? 'Your Whitelabel is copied.' : 'Your Whitelabel is copied, but not every picture. Please upload the missing ones here.',
            'missing' => $missing,
        ]);
    }

    /**
     * Delete the old file if it exists.
     *
     * @param  string|null  $oldPath The path of the old file to be deleted.
     * @param  mixed  $newFile The new file to replace the old one.
     * @return void
     */
    private function deleteOldFile($oldPath, $newFile)
    {
        // Check if there is a new file to replace the old one, and if the old path exists in storage
        if ($newFile && $oldPath && Storage::disk('public')->exists($oldPath)) {
            // If both conditions are met, delete the old file
            Storage::disk('public')->delete($oldPath);
        }
    }

    /**
     * Store or update billing detail.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\Response
     */
    public function billingDetailStore(Request $request)
    {
        // Create Incoming request array
        $validationArray = [
            'name' => ['required', 'string', new NameRule, 'min:3', 'max:255'],
            'email' => 'required|email|max:255',
            'address' => 'required|string',
            'city' => ['required', 'string', new NameRule, 'max:255'],
            'postal_code' => 'required|regex:/^[A-Z0-9\s\-]+$/i|min:3|max:15',
            'country' => 'required|string|max:255',
            'country_code' => 'required|string|max:255',
            'region' => 'required|string|max:255',
            'region_code' => 'required|string|max:255',
            'billing_mode' => 'required|in:prepaid,postpaid',
            'new_registration_free_credits' => 'required|numeric|min:0|max:2000',
            'minimum_recharge_amount' => 'required|numeric|min:0|max:2000',
            'due_days' => 'required|integer|min:0|max:30',
            'retention_period' => 'required|integer|min:0|max:30',
            'currency' => 'required|string|max:255',
            'currency_symbol' => 'required|string|max:255',
            'currency_locale' => 'nullable|string|max:20',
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

        // Define custom error messages
        $messages = [
            "new_registration_free_credits.required" => "The free signup credit field is required.",
            "new_registration_free_credits.numeric" => "The free signup credit field must be a number.",
            "new_registration_free_credits.max" => "The free signup credit field must not be greater than 2000.",
            "minimum_recharge_amount.required" => "The minimum recharge field is required.",
            "minimum_recharge_amount.numeric" => "The minimum recharge field must be a number.",
            "minimum_recharge_amount.max" => "The minimum recharge field must not be greater than 2000.",
            "due_days.required" => "The payment due field is required.",
            "due_days.integer" => "The payment due field must be an integer.",
            "due_days.max" => "The payment due field must not be greater than 30.",
            "retention_period.required" => "The retention time field is required.",
            "retention_period.integer" => "The retention time field must be an integer.",
            "retention_period.max" => "The retention time field must not be greater than 30."
        ];

        // Validate the incoming request
        $request->validate($validationArray, $messages);

        try {
            // Retrieved authenticated user
            $user = auth()->user();

            // Check if a BillingDetail exists or create a new one
            if(!$billingDetail = BillingDetail::first()) {
                $billingDetail = new BillingDetail;
                $billingDetail->currency = $request->currency;
                $billingDetail->currency_symbol = $request->currency_symbol;
            }

            $names = [
                'billing_mode' => 'billing mode|word', 'new_registration_free_credits' => 'free credits for new customers|money', 'minimum_recharge_amount' => 'smallest payment|money', 'due_days' => 'days to pay|text', 'retention_period' => 'days until the deletion after that|text',
                'name' => 'name|text', 'email' => 'email|text', 'address' => 'address', 'city' => 'city', 'postal_code' => 'postal code', 'region' => 'region', 'country' => 'country', 'tax_numbers' => 'tax numbers', 'currency_locale' => 'number format|text',
            ];
            $before = $billingDetail->only(array_keys($names));

            // Create or Update
            $billingDetail->name = $request->name;
            $billingDetail->email = $request->email;
            $billingDetail->address = $request->address;
            $billingDetail->city = $request->city;
            $billingDetail->postal_code = $request->postal_code;
            $billingDetail->country = $request->country;
            $billingDetail->country_code = $request->country_code;
            $billingDetail->region = $request->region;
            $billingDetail->region_code = $request->region_code;
            $billingDetail->billing_mode = $request->billing_mode;
            $billingDetail->tax_numbers = $request->tax_numbers;
            $billingDetail->new_registration_free_credits = $request->new_registration_free_credits;
            $billingDetail->minimum_recharge_amount = $request->minimum_recharge_amount;
            $billingDetail->due_days = $request->due_days;
            $billingDetail->retention_period = $request->retention_period;
            $billingDetail->currency_locale = $request->currency_locale;

            // Save the Billing Details
            $billingDetail->save();

            $changes = ActivityLog::changes($before, $billingDetail->only(array_keys($names)), $names);
            if ($changes !== []) {
                ActivityLog::administrator('Billing', 'Update', LogLine::of('Billing settings changed: :changes.', ['changes' => $changes]), $user);
            }

            // ✅ Success response: Return Billing Detail and a success message
            return response()->json([
                "message" => "The billing settings are saved.",
                "billingDetail" => $billingDetail,
            ],200);
        } catch (\Exception $e) {
            // ❌ Error response: Handle and respond to any exceptions
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again.",
            ],500);
        }
    }

    /**
     * Retrieve and return billing detail.
     *
     * @return \Illuminate\Http\Response
     */
    public function BillingIndex()
    {
        try {
            // Retrieve the first billing detail record from the database
            $billingDetail = BillingDetail::first();
            
            // ✅ Success response: Return Billing Detail
            return response()->json([
                "billingDetail" => $billingDetail,
            ],200);
        } catch (\Exception $e) {
            // ❌ Error response: Handle and respond to any exceptions
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again.",
            ],500);
        }
    }

    /**
     * Fetch and return a list of organizations from an external API.
     *
     * @return \Illuminate\Http\Response
     */
    public function getOrganization(CentralApi $api)
    {
        try {
            return response()->json(['organizations' => $api->organizations()]);
        } catch (CentralException $e) {
            return response()->json(['message' => $e->getMessage()], 500);
        }
    }

    /**
     * Check and return the setup status of various components.
     *
     * @return \Illuminate\Http\Response
     */
    public function setup(){
        try {
            // Check the existence of different setup components
            $setup = [
                "application_setup" => SiteSetting::exists(),
                "billing_management" => BillingDetail::exists(),
                "smtp_setup" => Smtp::exists(),
                "payment_integration" => Payment::exists(),
                "plan_management" => Plan::exists(),
            ];

            // ✅ Success response: Return setup components
            return response()->json([
                "setup" => $setup,
            ],200);
        } catch (\Exception $e) {
            // ❌ Error response: Handle and respond to any exceptions
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again."
            ],500);
        }
    }
}