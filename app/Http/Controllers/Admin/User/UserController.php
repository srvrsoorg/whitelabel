<?php

namespace App\Http\Controllers\Admin\User;

use App\Services\ActivityLog;
use App\Services\LogLine;
use App\Helpers\MailText;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use App\Http\Helper;
use App\Mail\User\PasswordChanged;
use Illuminate\Support\Facades\Mail;
use App\Enums\UserStatus as UserStatusEnum;
use DB;
use App\Rules\NameRule;

class UserController extends Controller
{
    /** What a change of an account names in the logs. */
    private const LOGGED = [
        'name' => 'name|text', 'email' => 'email|text', 'role' => 'role|word', 'credits' => 'credits|money', 'status' => 'status|word',
        'country_name' => 'country|text', 'region_name' => 'region|text', 'timezone' => 'time zone|text',
    ];


    /**
     * Display a paginated list of users with optional search and associated data.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index()
    {
        try {
            $query = User::when(request('search'), function ($query) {
                    $query->where('name', 'like', '%' . request('search') . '%')
                        ->orWhere('email', 'like', '%' . request('search') . '%');
                })
                ->select('id', 'name', 'email', 'avatar', 'email_verified_at', 'credits', 'status', 'mobile_no', 'region_name', 'region_code', 'country_name', 'country_code', 'created_at')
                ->with('banLockReason')
                ->withCount('servers')
                ->orderByDesc('created_at');

            if (request()->has('per_page') && request()->input('per_page')) {
                $users = $query->paginate(request()->input('per_page'));
            } else {
                $users = $query->get();
            }

            // ✅ Success response: Return paginated users with their associated data
            return response()->json([
                'users' => $users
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
     * Store a newly created user.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        // Validate the incoming request data
        $request->validate([
            'name' => ['required', 'string', new NameRule, 'min:3', 'max:255'],
            'email' => 'required|email|max:255|unique:users,email,NULL,id,deleted_at,NULL',
            'country_name' => 'required|string|max:255',
            'country_code' => 'required|string|max:255',
            'region_name' => 'required|string|max:255',
            'region_code' => 'required|string|max:255',
            'credits' => 'required|numeric|regex:/^-?\d{1,7}(\.\d{0,3})?$/',
            'timezone' => 'required|string|timezone:all_with_bc',
            'password' => 'required|confirmed|min:8|max:32|regex:/^(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&._+\-])[A-Za-z\d@$!%*?&._+\-]{8,32}$/'
        ],[
            'password.regex' => 'The password must contain at least one uppercase letter, one digit, and one special character (@$!%*?&_+-.).'
        ]);

        try {
            // Create a new user record in the database
            $user = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'password' => bcrypt($request->password),
                'avatar' => Helper::gravatar($request->email),
                'status' => UserStatusEnum::PENDING(),
                'country_name' => $request->country_name,
                'country_code' => $request->country_code,
                'region_name' => $request->region_name,
                'region_code' => $request->region_code,
                'credits' => $request->credits,
                'timezone' => $request->timezone,

            ]);

            // Store Activity
            ActivityLog::administrator('User', 'Create', LogLine::of(':who created, with :amount credits.', ['who' => ActivityLog::who($user, true), 'amount' => MailText::money($user->credits)]));
            ActivityLog::byAdministrator($user, 'Account', 'Create', LogLine::of('Account created.'));
    
            // ✅ Success response: User created successfully
            return response()->json([
                'message' => 'The user is created.'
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
     * Display the details of a specific user.
     *
     * @param  \App\Models\User  $user
     * @return \Illuminate\Http\JsonResponse
     */
    public function show(User $user)
    {
        try {
            // Add a custom attribute to indicate if the user is an admin
            $user['is_admin'] = $user->isSuperAdmin();
            
            // ✅ Success response: User detail
            return response()->json([
                "user" => $user
            ]);
        } catch (\Exception $e) {
            // ❌ Error response: Handle and respond to any exceptions
            report($e);
            return response()->json([
                'message' => "Something went wrong. Please try again."
            ], 500);
        }
    }

    /**
     * Update the specified user.
     *
     * @param \Illuminate\Http\Request $request
     * @param \App\Models\User $user
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, User $user)
    {
        // Validate incoming request data
        $request->validate([
            'name' => ['required', 'string', new NameRule, 'min:3', 'max:255'],
            'email' => 'required|email|max:255|unique:users,email,' . $user->id . 'NULL,id,deleted_at,NULL',
            'email_verified_at' => 'nullable|boolean',
            'credits' => 'required|numeric|regex:/^-?\d{1,7}(\.\d{0,3})?$/',
            'credits_shown' => 'nullable|numeric',
            'is_admin' => 'required|boolean',
            'country_name' => 'required|string|max:255',
            'country_code' => 'required|string|max:255',
            'region_name' => 'required|string|max:255',
            'region_code' => 'required|string|max:255',
            'status' => 'required|in:'. implode(",", UserStatusEnum::values()),
            'timezone' => 'required|string|timezone:all_with_bc',
            'password' => 'nullable|min:8|max:32|regex:/^(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&._+\-])[A-Za-z\d@$!%*?&._+\-]{8,32}$/'
        ],[
            'password.regex' => 'The password must contain at least one uppercase letter, one digit, and one special character (@$!%*?&_+-.).'
        ]);

        try {
            $before = $user->only(array_keys(self::LOGGED));
            $wasConfirmed = (bool) $user->email_verified_at;

            // Update user with the validated request data
            $user->name = $request->name;
            $user->email = $request->email;
            $user->avatar = Helper::gravatar($request->email);
            $user->role = $request->is_admin ? "administrator" : "customer";
            $this->changeCredits($user, $request);
            $user->country_name = $request->country_name;
            $user->country_code = $request->country_code;
            $user->region_name = $request->region_name;
            $user->region_code = $request->region_code;
            $user->status = $request->status;
            $user->timezone = $request->timezone;

            // Update user password if provided
            if($request->password){
                $user->password = bcrypt($request->password);
            }

            // Handle email verification status and update the user status accordingly
            if(is_null($user->email_verified_at) && $request->email_verified_at){
                $user->email_verified_at = now();
                $user->status = 'active'; 
            }elseif(!$request->email_verified_at){
                $user->email_verified_at = null;
            }
            
            // Token revoke
            if(in_array($request->status, [UserStatusEnum::BANNED(), UserStatusEnum::LOCKED()])) {
                $user->tokens()->delete();
            }

            // Save the updated user details  
            $user->save();

            if ($request->password) {
                $own = $user->is(auth()->user()) ? auth()->user()->currentAccessToken()?->id : null;
                $user->logoutEverywhere($own);
                rescue(fn () => Mail::to($user)->queue((new PasswordChanged($user, $user->is(auth()->user()) ? $request->ip() : null))->onQueue('default')));
            }

            $changes = [
                ...ActivityLog::changes($before, $user->only(array_keys(self::LOGGED)), self::LOGGED),
                ...($wasConfirmed === (bool) $user->email_verified_at ? [] : [LogLine::of($user->email_verified_at ? 'email address confirmed' : 'email address no longer confirmed')]),
                ...($request->password ? [LogLine::of('password')] : []),
            ];
            if ($changes !== []) {
                ActivityLog::administrator('User', 'Update', LogLine::of(':who changed: :changes.', ['who' => ActivityLog::who($user, true), 'changes' => $changes]));
                if (! $user->is(auth()->user())) {
                    ActivityLog::byAdministrator($user, 'Account', 'Update', LogLine::of('Account changed: :changes.', ['changes' => $changes]));
                }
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

            // ✅ Success response: User detail updated successfully
            return response()->json([
                "message" => "The user is saved."
            ]);
        } catch (\Exception $e) {
            // ❌ Error response: Handle and respond to any exceptions
            report($e);
            return response()->json([
                'message' => "Something went wrong. Please try again."
            ], 500);
        }
    }

    /**
     * The credits change every hour, and with each payment, while the form is open. So only what the
     * administrator added or took away counts: from the credits the form showed to the ones it sends.
     */
    private function changeCredits(User $user, Request $request): void
    {
        if (! $request->filled('credits_shown')) {
            $user->credits = $request->credits;

            return;
        }
        $change = round((float) $request->credits - (float) $request->credits_shown, 3);
        if ($change != 0.0) {
            $user->increment('credits', $change);
        }
    }

    /**
     * Update the status of the specified user.
     *
     * @param \Illuminate\Http\Request $request
     * @param \App\Models\User $user
     * @param string $action The new status to set for the user.
     * @return \Illuminate\Http\JsonResponse
     */
    public function updateUserStatus(Request $request, User $user, $action)
    {
        // Validate the incoming request data
        $rules = [
            'reason' => 'nullable|string',
        ];

        // Check if the action is valid
        $statuses = UserStatusEnum::values(); // Use UserStatus Enum
        if (!in_array($action, $statuses)) {
            return response()->json([
                "message" => "Invalid Parameter!",
            ], 500);
        }

        // If action is not 'active', make 'reason' required
        if ($action != UserStatusEnum::ACTIVE()) {
            $rules['reason'] = 'required|string';
        }

        $request->validate($rules);

        try {
            // Update or create user's meta to store reason for status change if provided
            if ($action != UserStatusEnum::ACTIVE()) {
                $user->metas()->updateOrCreate([
                    "name" => "account_reason"
                ], [
                    "value" => $request->reason,
                ]);
            }

            // Update user's status
            $oldStatus = $user->status;
            $user->update(["status" => $action]);

            // Token revoke
            if(in_array($user->status, [UserStatusEnum::BANNED(), UserStatusEnum::LOCKED()])) {
                $user->tokens()->delete();
            }

            if ($oldStatus !== $action) {
                $changes = ActivityLog::changes(['status' => $oldStatus], ['status' => $action], ['status' => 'status|word']);
                $line = ['who' => ActivityLog::who($user, true), 'changes' => $changes];
                ActivityLog::administrator('User', 'Update', $action === UserStatusEnum::ACTIVE()
                    ? LogLine::of(':who changed: :changes.', $line)
                    : LogLine::of(':who changed: :changes. Reason: :reason', $line + ['reason' => (string) $request->reason]));
                ActivityLog::byAdministrator($user, 'Account', 'Update', LogLine::of('Account changed: :changes.', ['changes' => $changes]));
            }

            // ✅ Success response: User updated successfully
            return response()->json([
                "message" => "The user is {$action} now.",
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
     * Delete the specified user from storage.
     *
     * @param \Illuminate\Http\Request $request
     * @param \App\Models\User $user
     * @return \Illuminate\Http\JsonResponse
     */
    public function destory(Request $request, User $user)
    {
        try {
            // Check if the user is an administrator
            if($user->isSuperAdmin()) {
                // ❌ Not perform
                return response()->json([
                    'message' => "You can't delete an administrator."
                ], 500);
            }

            // Prevent account deletion if the user has active servers.
            if ($user->servers()->exists()) {
                return response()->json([
                    "message" => "Please delete the servers of this user first."
                ], 500);
            }

            // Delete specified user 
            $user->delete();

            // Store Activity
            ActivityLog::administrator('User', 'Delete', LogLine::of(':who deleted. Email address: :email', ['who' => ActivityLog::who($user, true), 'email' => $user->email]));

            // ✅ Success response: User deleted successfully
            return response()->json([
                'message' => "The user is deleted."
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
     * Switch the admin session to a customer account.
     *
     * @param \App\Models\User $user
     * @return \Illuminate\Http\JsonResponse
     */
    public function switchAccount(User $user)
    {
        try {
            $admin = auth()->user();

            if ($admin->id === $user->id) {
                return response()->json([
                    'message' => "You are already logged in with this account."
                ], 422);
            }

            if ($user->isSuperAdmin()) {
                return response()->json([
                    'message' => "You cannot switch into an admin account."
                ], 422);
            }

            if (in_array($user->status, [UserStatusEnum::BANNED(), UserStatusEnum::LOCKED()])) {
                return response()->json([
                    'message' => "You cannot switch into a {$user->status} account."
                ], 422);
            }

            $token = $user->createToken(ActivityLog::SWITCHED.$admin->id)->plainTextToken;

            $user['is_admin'] = false;
            $user['switched_from_admin'] = true;

            // Store Activity
            ActivityLog::administrator('User', 'Switch', LogLine::of('Opened the account of :who.', ['who' => ActivityLog::who($user)]), $admin);

            return response()->json([
                'user' => $user,
                'token' => $token,
                'tokenType' => 'Bearer',
                'message' => __('You are in the account of :email now.', ['email' => $user->email])
            ], 200);
        } catch (\Exception $e) {
            report($e);
            return response()->json([
                'message' => "Something went wrong. Please try again."
            ], 500);
        }
    }
}