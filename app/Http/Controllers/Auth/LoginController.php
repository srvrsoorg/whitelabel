<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\LoginAttempts;
use App\Services\Auth\TwoFactorLogin;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    use AuthenticatesUsers;

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected $redirectTo = '/whitelabel';

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('guest')->except('logout');
    }

    /** For the queue monitor, so for administrators only, and with their second step. */
    protected function attemptLogin(Request $request)
    {
        $user = User::where('email', $request->input('email'))->first();
        if (! $user || ! Hash::check((string) $request->input('password'), $user->password) || ! $user->isSuperAdmin() || $user->isBlocked()) {
            return false;
        }

        if ($user->two_fa_enable) {
            app(LoginAttempts::class)->code($user);
            if (! app(TwoFactorLogin::class)->codeIsRight($user, (string) $request->input('code'))) {
                return false;
            }
            app(LoginAttempts::class)->forgetCodes($user);
        }

        $this->guard()->login($user);

        return true;
    }

    protected function sendFailedLoginResponse(Request $request)
    {
        throw ValidationException::withMessages(['email' => 'The email, the password or the verification code is wrong.']);
    }

    protected function validateLogin(Request $request)
    {
        $request->validate(['email' => 'required|string|max:255', 'password' => 'required|string|max:255', 'code' => 'nullable|string|max:20']);
    }
}
