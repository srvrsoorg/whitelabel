<?php

namespace App\Http\Controllers\User;

use App\Services\ActivityLog;
use App\Services\LogLine;
use App\Http\Controllers\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use App\Mail\User\PasswordChanged;
use App\Services\Billing\CreditsLeft;
use Illuminate\Support\Facades\Mail;
use App\Models\User;
use App\Enums\UserStatus as UserStatusEnum;
use DB;
use App\Rules\NameRule;

class AuthController extends Controller
{
    /**
     * Get the authenticated user.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function show()
    {
        try {
            // Get the authenticated user
            $user = auth()->user();
            $user->effective_country_code = $user->getCountryCodeValue();
            $user->credits_days_left = app(CreditsLeft::class)->days($user);

            // Return user details in JSON response
            return response()->json(['user' => $user], 200);
        } catch (\Exception $e) {
            // ❌ Error response for exceptions
            report($e);
            return response()->json(['message' => 'Your account could not be loaded. Please try again.'], 500);
        }
    }

    /**
     * Update the authenticated user's profile.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request)
    {
        // Validate the request
        $validatedData = $request->validate([
            'name' => ['required', 'string', new NameRule, 'min:3', 'max:255'],
            'country_name' => 'required|string|max:255',
            'country_code' => 'required|string|max:255',
            'region_name' => 'required|string|max:255',
            'region_code' => 'required|string|max:255',
            'timezone' => 'required|string|timezone:all_with_bc',
        ]);

        try {
            // Get the authenticated user
            $user = auth()->user();

            $before = $user->only(array_keys($validatedData));
            $user->fill($validatedData)->save();

            $changes = ActivityLog::changes($before, $user->only(array_keys($validatedData)), ['name' => 'name|text', 'country_name' => 'country|text', 'region_name' => 'region|text', 'timezone' => 'time zone|text']);
            if ($changes !== []) {
                ActivityLog::customer($user, 'Account', 'Update', LogLine::of('Profile changed: :changes.', ['changes' => $changes]));
            }

            // ✅ Fire webhook directly here
            app(\App\Services\WebhookService::class)->send('User', 'Updated', [
                'user' => [
                    'id'           => $user->id,
                    'name'         => $user->name,
                    'email'        => $user->email,
                    'country_name' => $user->country_name,
                    'region_name'  => $user->region_name,
                    'timezone'     => $user->timezone,
                    'updated_at'   => $user->updated_at,
                ]
            ]);

            // ✅ Success response
            return response()->json([
                'message' => 'Your profile is saved.',
            ], 200);
        } catch (\Exception $e) {
            report($e->getMessage());
            // ❌ Error response for exceptions
            return response()->json(['message' => 'Your profile could not be saved. Please try again.'], 500);
        }
    }

    /**
     * Change the existing user password.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function changePassword(Request $request)
    {
        // Validate incoming request data
        $request->validate([
            'current_password'=> [
                'required',
                'min:8',
                'max:32',
                function ($attribute, $value, $fail) {
                    // Check if the provided password matches the user's current password
                    if (!Hash::check($value, auth()->user()->password)) {
                        $fail("The current password you entered is incorrect.");
                    }
                },
            ],
            'new_password'=>'required|min:8|max:32|regex:/^(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&._+\-])[A-Za-z\d@$!%*?&._+\-]{8,32}$/|confirmed|different:current_password',
        ],[
            'new_password.regex' => 'The new password must contain at least one uppercase letter, one digit, and one special character (@$!%*?&_+-.).',
            'new_password.different' => 'The new password must be different from your current password.',
        ]);

        try {
            // Get the authenticated user
            $user = auth()->user();

            // Update the user's password with the new hashed password
            $user->password = bcrypt($request->new_password);
            $user->save();
            // This browser stays logged in.
            $user->logoutEverywhere($user->currentAccessToken()?->id);
            rescue(fn () => Mail::to($user)->queue((new PasswordChanged($user, $request->ip()))->onQueue('default')));
            
            // Log activity
            ActivityLog::customer($user, 'Account', 'Update', LogLine::of('Password changed.'));

            // ✅ Success response: Password changed successfully
            return response()->json([
                "message"=>"Your password is changed.",
            ],200);
        } catch (\Exception $e) {
            // ❌ Error response: Handle and respond to any exceptions
            report($e);
            return response()->json([
                "message"=>"Something went wrong. Please try again.",
            ],500);            
        }
    }

    /**
     * Delete the currently authenticated user's account.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function delete(Request $request)
    {
        // Validate request parameters
        $request->validate([
            'password' => [
                'required',
                'string',
                'min:8',
                'max:32',
                function ($attribute, $value, $fail) {
                    // Retrieve the authenticated user
                    $user = auth()->user();

                    // Check if the provided password matches the user's current password
                    if (!Hash::check($value, $user->password)) {
                        $fail('The password you entered is incorrect.');
                    }
                },
            ],
        ]);

         // Retrieve the authenticated user
        $user = auth()->user();

        try {

            // Prevent account deletion if there are negative credits.
            if ($user->credits < 0) {
                return response()->json([
                    "message" => "Please pay your open balance before you delete your account."
                ], 500);
            }

            // Prevent account deletion if the user has active servers.
            if ($user->servers()->exists()) {
                return response()->json([
                    "message" => "Please delete your servers before you delete your account."
                ], 500);
            }

            // Log activity
            ActivityLog::customer($user, 'Account', 'Delete', LogLine::of('Account deleted.'));

            // Attempt to delete the user account
            $user->delete();

            // Success response if account deletion is successful
            return response()->json([
                'message' => 'Your account is deleted.'
            ], 200);

        } catch (\Exception $e) {
            // Error response if an exception occurs during the deletion process
            report($e);
            return response()->json([
                'message' => 'Something went wrong. Please try again.'
            ], 500);
        }
    }

    /**
     * Logout the authenticated user.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function logout()
    {
        try {
            // Get the authenticated user
            $user = auth()->user();

            // Clear the API token
            $user->tokens()->delete();

            // ✅ Success response
            return response()->json([
                'message' => 'You are logged out.'
            ], 200);
        } catch (\Exception $e) {
            // ❌ Error response for exceptions
            report($e);
            return response()->json(['message' => 'You could not be logged out. Please try again.'], 500);
        }
    }

    /**
     * Update the confirmation timer for the authenticated user.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function updateConfirmationTimer(Request $request)
    {
        $request->validate([
            'confirmation_timer' => 'required|integer|min:0|max:5',
        ]);

        try {
            $user = auth()->user();

            // Update the user's confirmation timer
            $user->update([
                'confirmation_timer' => $request->confirmation_timer,
            ]);

            ActivityLog::customer($user, 'Account', 'Update', LogLine::of((int) $request->confirmation_timer === 1 ? 'Confirmation timer set to :count second.' : 'Confirmation timer set to :count seconds.', ['count' => (int) $request->confirmation_timer]));

            return response()->json([
                "message" => "The confirmation timer is saved."
            ], 200);
        } catch (\Exception $e) {
            report($e->getMessage());
            // ❌ Error response for exceptions
            return response()->json([
                'message' => 'Something went wrong. Please try again.'
            ], 500);
        }
    }

    /** The theme of the pages, for every device of this user. */
    public function updateTheme(Request $request)
    {
        $data = $request->validate(['theme' => 'required|in:light,dark,system']);
        auth()->user()->update($data);

        return response()->json(['message' => 'The theme is saved.']);
    }

    /** The language of the pages, for every device of this user. */
    public function updateLanguage(Request $request)
    {
        $data = $request->validate(['language' => ['required', Rule::in(config('app.languages'))]]);
        auth()->user()->update($data);
        // The answer is in the new one already.
        app()->setLocale($data['language']);

        return response()->json(['message' => 'The language is saved.']);
    }

    /**
     * Switch back to the original admin account from a switched session.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function switchBackToAdmin()
    {
        try {
            $currentUser = auth()->user();
            $currentToken = $currentUser->currentAccessToken();
            $tokenName = $currentToken?->name ?? '';
            $prefix = ActivityLog::SWITCHED;

            if (!str_starts_with($tokenName, $prefix)) {
                return response()->json([
                    'message' => 'This session is not switched from an admin account.'
                ], 422);
            }

            $adminId = (int) str_replace($prefix, '', $tokenName);
            $admin = User::find($adminId);

            if (!$admin || !$admin->isSuperAdmin()) {
                return response()->json([
                    'message' => 'Admin account not found for switch back.'
                ], 404);
            }

            if (in_array($admin->status, [UserStatusEnum::BANNED(), UserStatusEnum::LOCKED()])) {
                return response()->json([
                    'message' => "Admin account is {$admin->status}. Unable to switch back."
                ], 422);
            }

            $currentToken->delete();
            $admin->storeLogin();

            $token = $admin->createToken('auth_token')->plainTextToken;
            $admin['is_admin'] = true;
            $admin['switched_from_admin'] = false;

            // Store Activity
            ActivityLog::administrator('User', 'Switch', LogLine::of('Left the account of :who.', ['who' => ActivityLog::who($currentUser)]), $admin);

            return response()->json([
                'user' => $admin,
                'token' => $token,
                'tokenType' => 'Bearer',
                'message' => 'You are back in your own account.'
            ], 200);
        } catch (\Exception $e) {
            report($e);
            return response()->json([
                'message' => 'Something went wrong. Please try again.'
            ], 500);
        }
    }
}