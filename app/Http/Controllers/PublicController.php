<?php

namespace App\Http\Controllers;

use App\Services\ActivityLog;
use App\Services\LogLine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Auth;
use DB;
use App\Http\Helper;
use App\Models\Admin\{Smtp, Database, SiteSetting, BasicDetail, BillingDetail};
use App\Models\Admin\Configuration\Payment;
use App\Enums\PaymentGateway as PaymentGatewayEnum;
use App\Enums\UserStatus as UserStatusEnum;
use App\Models\User;
use App\Models\User\UserMeta;
use App\Mail\User\{EmailVerification, PasswordChanged};
use App\Services\Auth\{LoginAttempts, TwoFactorLogin};
use Illuminate\Support\Facades\File;
use DateTimeZone;
use DateTime;
use Mail;
use Carbon\Carbon;
use App\Rules\NameRule;

class PublicController extends Controller
{

    /**
     * Register a new user.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function register(Request $request)
    {
        // Validate the incoming request data
        $request->validate([
            'name' => ['required', 'string', new NameRule, 'min:3', 'max:255'],
            'email' => 'required|email|max:255|unique:users,email,NULL,id,deleted_at,NULL',
            'country_name' => 'required|string|max:255',
            'country_code' => 'required|string|max:255',
            'region_name' => 'required|string|max:255',
            'region_code' => 'required|string|max:255',
            'password' => 'required|min:8|max:32|regex:/^(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&._+\-])[A-Za-z\d@$!%*?&._+\-]{8,32}$/'
        ],[
            'password.regex' => 'The password must contain at least one uppercase letter, one digit, and one special character (@$!%*?&_+-.).'
        ]);

        try {
            // fetch new registration free credits from admin's billing details
            $freeCredits = BillingDetail::value('new_registration_free_credits') ?? 0;

            // Create a new user record in the database
            $user = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'password' => bcrypt($request->password),
                'avatar' => Helper::gravatar($request->email),
                'status' => UserStatusEnum::PENDING(),
                'country_name' => $request->country_name,
                'country_code' => $request->country_code,
                'credits' => $freeCredits,
                'region_name' => $request->region_name,
                'region_code' => $request->region_code,
                'language' => app()->getLocale(),
            ])->refresh();

            // Create a meta with verification token
            $verificationToken = $user->metas()->updateOrCreate([
                'name' => 'verification_token'
            ],[
                'value' => Helper::generateUniqueToken(32,'user_metas','value')
            ]);
            if(Smtp::exists()) {
                // Send user an E-mail verification link
                Mail::to($user)->queue((new EmailVerification($user, $verificationToken->value))->onQueue('default'));
            }

            // Add 'is_admin' field to the user object
            $user['is_admin'] = $user->isSuperAdmin();

            // Create an authentication token for the user
            $token = $user->createToken('auth_token')->plainTextToken;

            ActivityLog::customer($user, 'Account', 'Create', LogLine::of('Account created.'));

            // Store Login History
            $user->storeLogin();

            // ✅ Success response: User registered successfully
            return response()->json([
                'user' => $user,
                'token' => $token,
                'tokenType' => 'Bearer',
                'message' => 'Your account is ready.'
            ], 200);
        } catch (\Exception $e) {
            // ❌ Error response: Handle and respond to any exceptions
            report($e);
            return response()->json([
                'message' => "Something went wrong. Please try again."
            ], 500);
        }
    }

    /**
     * Handle user login.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function login(Request $request) {
        // Request validation
        $request->validate([
            'email' => 'required|email|max:255|exists:users,email,deleted_at,NULL',
            'password' => 'required|min:8|max:32'
        ],[
            'email.exists' => 'The selected email is not registered.',
        ]);

        $attempts = app(LoginAttempts::class);
        $attempts->password($request->email, $request->ip());

        try {
            if (! Auth::attempt(['email' => $request->email, 'password' => $request->password])) {
                return response()->json(['message' => 'The email or password is wrong.'], 500);
            }

            $attempts->passwordWasRight($request->email, $request->ip());
            $user = auth()->user();
            if ($user->isBlocked()) {
                return response()->json(['message' => "Your account is suspended."], 403);
            }

            $user['is_admin'] = $user->isSuperAdmin();
            if ($user->two_fa_enable) {
                Helper::twoFactorAuthentication($user);

                // Not logged in yet: only what the page of the second step shows.
                return response()->json([
                    'user' => $user->only(['name', 'email', 'avatar', 'two_fa_enable', 'google2fa_enable']),
                    'token' => null,
                    'tokenType' => null,
                    'login_token' => app(TwoFactorLogin::class)->pass($user),
                    'message' => 'Please enter your verification code.',
                ], 200);
            }

            $user->storeLogin();

            return response()->json([
                'user' => $user,
                'token' => $user->createToken('auth_token')->plainTextToken,
                'tokenType' => 'Bearer',
                'message' => 'You are logged in.',
            ], 200);
        } catch (\Exception $e) {
            report($e);

            return response()->json(['message' => 'Something went wrong. Please try again.'], 500);
        }
    }

    /**
     * Retrieve a list of timezones with their offsets from UTC.
     *
     * @return array List of timezones with their offsets from UTC.
     */
    public function timezone()
    {
        try {
            $regions = array(
                DateTimeZone::AFRICA,
                DateTimeZone::AMERICA,
                DateTimeZone::ANTARCTICA,
                DateTimeZone::ASIA,
                DateTimeZone::ATLANTIC,
                DateTimeZone::AUSTRALIA,
                DateTimeZone::EUROPE,
                DateTimeZone::INDIAN,
                DateTimeZone::PACIFIC,
            );

            $timezones = array();
            foreach( $regions as $region ) {
                $timezones = array_merge($timezones, DateTimeZone::listIdentifiers($region));
            }

            $timezone_offsets = array();
            foreach( $timezones as $timezone ) {
                $tz = new DateTimeZone($timezone);
                $timezone_offsets[$timezone] = $tz->getOffset(new DateTime);
            }

            $etcTz = new DateTimeZone("Etc/UTC");
            $timezone_offsets["Etc/UTC"] = $etcTz->getOffset(new DateTime);

            // Sort timezones by offset
            asort($timezone_offsets);
            $timezone_list = array();

            foreach( $timezone_offsets as $timezone => $offset)
            {
                $offset_prefix = $offset < 0 ? '-' : '+';
                $offset_formatted = gmdate('H:i', abs($offset));

                $pretty_offset = "UTC${offset_prefix}${offset_formatted}";

                $timezone_list[$timezone] = "(${pretty_offset}) $timezone";
            }

            return $timezone_list;
        } catch (\Exception $e) {
            report($e);
            // Error response
            return response()->json([
                'message' => "Something went wrong. Please try again."
            ],500);
        }
    }

    /**
     * Send a password reset link to the user.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function forgotPassword(Request $request)
    {
        // Request Validations
        $request->validate([
            'email' => 'required|email|max:255|exists:users,email,deleted_at,NULL',
        ],[
            'email.exists' => 'The provided email is not registered.',
        ]);

        try {
            if (!Smtp::exists()) {
                return response()->json([
                    "message" => "Emails can't be sent at the moment. Please try again later."
                ], 500);
            }

            // Retrieve user by email
            $user = User::where('email', $request->email)->first();

            // Retrieve existing password reset record
            $passwordReset = DB::table('password_resets')->where('email', $user->email)->first();

            if ($passwordReset) {
                if (Carbon::parse($passwordReset->created_at)->addMinutes(2) > now()) {
                    return response()->json([
                        "message" => "Please wait 2 minutes before you ask for a new link.",
                    ], 500);
                }
            }

            // Generate a new unique token
            $token = Helper::generateUniqueToken(32, 'password_resets', 'token');

            // Insert or update the token in the password resets table
            DB::table('password_resets')->updateOrInsert(
                ['email' => $user->email],
                ['token' => $token, 'created_at' => now()]
            );
                
            // Send a password reset link to the user via email
            \Mail::to($user->email)->send(new \App\Mail\User\PasswordResetLink($user, $token));

            // Success response
            return response()->json([
                'message' => "You will get an email with a link in a moment."
            ], 200);

        } catch (\Exception $e) {
            // ❌ Error response: Handle and respond to any exceptions
            report($e);
            return response()->json([
                'message' => "Something went wrong. Please try again."
            ], 500);
        }
    }

    /**
     * Reset the user's password using a password reset token.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function resetPassword(Request $request)
    {
        $request->validate([
            'token' => 'required',
        ]);

        $token = DB::table('password_resets')->where('token', $request->token)->where('created_at', '>', now()->subMinutes(60))->first();
        $user = $token ? User::where('email', $token->email)->first() : null;
        if (! $user) {
            // Not found response
            return response()->json([
                'message' => "This link is no longer valid. Please request a new one."
            ], 404);
        }

        // Request Validations
        $request->validate([
            'password' => [
                'required',
                'confirmed',
                'min:8',
                'max:32',
                'regex:/^(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&._+\-])[A-Za-z\d@$!%*?&._+\-]{8,32}$/',
                function($attribute, $value, $fail) use ($user){
                    if(Hash::check($value, $user->password)){
                        $fail("New password must be different from your old password.");
                    }
                }
            ]
        ],[
            'password.regex' => 'The password must contain at least one uppercase letter, one digit, and one special character (@$!%*?&_+-.).'
        ]);

        try {
            $user->password = bcrypt($request->password);
            $user->save();

            ActivityLog::customer($user, 'Account', 'Update', LogLine::of('Password changed with the "Forgot password" link.'));

            $user->logoutEverywhere();
            rescue(fn () => Mail::to($user)->queue((new PasswordChanged($user, $request->ip()))->onQueue('default')));
            app(LoginAttempts::class)->forgetCodes($user);

            // Delete the token
            DB::table('password_resets')->where('token', $request->token)->delete();

            // Success response
            return response()->json([
                'message' => "Your password is changed."
            ], 200);

        } catch (\Exception $e) {
            // ❌ Error response: Handle and respond to any exceptions
            report($e);
            return response()->json([
                'message' => "Something went wrong. Please try again."
            ], 500);
        }
    }

    /**
     * Verify user's email address using the provided token.
     *
     * @param  string  $token
     * @return \Illuminate\Http\JsonResponse
     */
    public function verify($token)
    {
        try {

            // find verification token
           if($verificationToken = UserMeta::where('name', 'verification_token')->where('value', $token)->first()){
                // Update user's email verification timestamp and status
                $user = $verificationToken->user;
                $user->email_verified_at = now();
                // Not for a banned or locked account.
                if ($user->status === UserStatusEnum::PENDING()) {
                    $user->status = UserStatusEnum::ACTIVE();
                }
                $user->save();

                // Create activity
                ActivityLog::customer($user, 'Account', 'Verify', LogLine::of('Email address confirmed.'));

                // Delete token
                $verificationToken->delete();

                // Success response
                return response()->json([
                    'message' => "Your email address is confirmed."
                ],200);
            } else {
                // Not found response
                return response()->json([
                    'message' => "This link is no longer valid. Please log in and request a new one."
                ],404);
            }
        } catch (\Exception $e){
            // Error response
            report($e);
            return response()->json([
                'message' => "Something went wrong. Please try again."
            ],500);
        }
    }

    /**
     * Resend the email verification link to the authenticated user.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function resendVerificationLink(){
        try {
            // Retrieve authenticated user
            $user = auth()->user();

            // Check that email has been already verified 
            if($user->email_verified_at){
                return response()->json([
                    "message" => "Your email address is already confirmed.",
                ],500);
            }

            if (! Smtp::exists()) {
                return response()->json([
                    "message" => "Emails can't be sent at the moment. Please try again later."
                ], 500);
            }

            // Create a meta with verification token
            $verificationToken = $user->metas()->updateOrCreate([
                'name' => 'verification_token'
            ],[
                'value' => Helper::generateUniqueToken(32,'user_metas','value')
            ]);
            
            // Send user an E-mail verification link
            \Mail::to($user)->queue((new EmailVerification($user, $verificationToken->value))->onQueue('default'));

            // Success response
            return response()->json([
                "message" => "We have sent you a new link. Please check your email."
            ],200);
        } catch (\Exception $e) {
            // Error response
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again."
            ],500);
        }
    }

    /**
     * Whether the panel is set up, and what its login page needs to know.
     *
     * @return array{site_setting: bool, smtp: bool}
     */
    public function installationSteps()
    {
        try {
            return ['site_setting' => SiteSetting::exists(), 'smtp' => Smtp::exists()];
        } catch (\Exception $e) {
            // No tables yet.
            report($e);

            return ['site_setting' => false, 'smtp' => false];
        }
    }

    // Enable Providers
    public function enableProviders()
    {
        try {
            $providers = [
                'payment' => json_decode(Payment::where('enabled', true)->pluck('provider')),
                'basic_details' => BillingDetail::select('minimum_recharge_amount', 'currency', 'currency_symbol')->first(),
                'razorpay_client_id' => Payment::where('provider',PaymentGatewayEnum::RAZORPAY())->value('client_id')
            ];

            return $providers;
        } catch(\Exception $e) {
            report($e);
        }
    }

    /**
     * Retrieve the countries.
     *
     * @return array
     */
    public function countries()
    {
        try{
            $countriesWithStates = \DB::table('countries')
                ->select('countries.name as country_name', 'countries.iso2 as country_iso2', 'states.name as state_name', 'states.iso2 as state_iso2')
                ->join('states', 'countries.iso2', '=', 'states.country_code')
                ->orderBy('countries.name')
                ->orderBy('states.name')
                ->get()
                ->groupBy('country_name') // Group by country name
                ->map(function ($country) {
                    return [
                        'country_name' => $country->first()->country_name,
                        'iso2' => $country->first()->country_iso2,
                        'states' => $country->filter(function ($state) {
                            return !is_null($state->state_name); // Filter out null states
                        })->map(function ($state) {
                            return [
                                'state_name' => $state->state_name,
                                'state_iso2' => $state->state_iso2
                            ];
                        })->values()->all()
                    ];
                })->values()->all();


            return response()->json([
                'countries' => $countriesWithStates
            ]);
        }catch(\Exception $e) {
            report($e);
            return response()->json([
                'message' => 'Something went wrong. Please try again.'
            ], 500);
        }
    }

    /**
     * Retrieve the currencies.
     *
     * @return array
     */
    public function currencies()
    {
        try {
            // Path to the JSON file
            $path = base_path('config/currencies.json');

            // Check if the file exists
            if (!File::exists($path)) {
                return response()->json([
                    'message' => 'Currency file not found!'
                ], 404);
            }

            // Read the file content
            $json = File::get($path);

            // Decode JSON into an associative array
            $currencies = json_decode($json, true);

            // Return a JSON response with the data in the expected format
            return response()->json([
                'currencies' => $currencies
            ]);
        } catch (\Exception $e) {
            // Log the exception
            report($e);

            // Return a JSON response with an error message
            return response()->json([
                'message' => $e->getMessage() ? $e->getMessage() : 'Something went wrong. Please try again.'
            ], 500);
        }
    }

    /**
     * Retrieve the available locales.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function locales()
    {
        try {
            $path = base_path('config/locales.json');

            if (!File::exists($path)) {
                return response()->json([
                    'message' => 'Locale file not found!'
                ], 404);
            }

            $json = File::get($path);
            $locales = json_decode($json, true);

            return response()->json([
                'locales' => $locales
            ]);
        } catch (\Exception $e) {
            report($e);

            return response()->json([
                'message' => $e->getMessage() ? $e->getMessage() : 'Something went wrong. Please try again.'
            ], 500);
        }
    }
}