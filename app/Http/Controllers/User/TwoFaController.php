<?php

namespace App\Http\Controllers\User;

use App\Services\ActivityLog;
use App\Services\LogLine;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User\TwoFa;
use App\Http\Helper;
use PragmaRX\Google2FAQRCode\Google2FA;
use App\Helpers\QrCode;
use App\Interfaces\TwoFaRepositoryInterface;
use App\Services\Auth\{LoginAttempts, TwoFactorLogin};

class TwoFaController extends Controller
{
    /**
     * The TwoFa repository instance.
     *
     * @var TwoFaRepositoryInterface
     */
    private $twoFaRepository;

    /**
     * Create a new controller instance.
     *
     * @param TwoFaRepositoryInterface $twoFaRepository
     * @return void
     */
    public function __construct(TwoFaRepositoryInterface $twoFaRepository) 
    {
        $this->twoFaRepository = $twoFaRepository;
    }

    /**
     * Toggle two-factor authentication.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function toggle()
    {
        try {
            // Get the authenticated user
            $user = auth()->user();

            $twoFa = $this->twoFaRepository->getTwoFa($user);

            // Create activity
            ActivityLog::customer($user, 'Account', $twoFa['two_fa'] ? 'Enable' : 'Disable', LogLine::of($twoFa['two_fa'] ? 'Two-factor login switched on.' : 'Two-factor login switched off.'));

            // Return the status of two-factor authentication for the user
            return response()->json($twoFa);

        } catch (\Exception $e) {
            // Error response in case of an exception
            report($e);
            return response()->json([
                'message' => "Something went wrong. Please try again."
            ], 500);
        }
    }

    /**
     * Show backup codes.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function backupCodeShow()
    {
        try {

            // Return the backup codes for the user
            return response()->json($this->twoFaRepository->getBackupCode(auth()->user()));

        } catch (\Exception $e) {
            // Error response in case of an exception
            report($e);
            return response()->json([
                'message' => "Something went wrong. Please try again."
            ], 500);
        }
    }

    /**
     * Regenerate backup codes.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function regenerateBackupCodes()
    {
        try {
            // Get the authenticated user
            $user = auth()->user();

            $codes = $this->twoFaRepository->getRegeneratedBackupCode($user);
            ActivityLog::customer($user, 'Account', 'Update', LogLine::of('New backup codes for the two-factor login created.'));

            return response()->json($codes);

        } catch (\Exception $e) {
            // Error response in case of an exception
            report($e);
            return response()->json([
                'message' => "Something went wrong. Please try again."
            ], 500);
        }
    }

    /**
     * Send backup codes via email.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function sendBackupCodeViaEmail()
    {
        try {
            // Get the authenticated user
            $user = auth()->user();

            $sent = $this->twoFaRepository->sendBackupCode($user);
            ActivityLog::customer($user, 'Account', 'Update', LogLine::of('Backup codes for the two-factor login sent by email.'));

            return response()->json($sent);
            
        } catch (\Exception $e) {
            // Log the exception
            report($e);
            // Error response in case of an exception
            return response()->json([
                'message' => "Something went wrong. Please try again."
            ], 500);
        }
    }

    /**
     * Generate QR code for two-factor authentication.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function qrCode()
    {
        try {
            $user = auth()->user();

            if (!$user->google2fa_secret) {
                $user->update(['google2fa_secret' => Helper::generateUniqueGoogleSecret(32, 'users', 'google2fa_secret')]);
            }

            // Generate QR code URL
            $google2fa = new Google2FA();
            $google2fa_url = $google2fa->getQRCodeUrl(config('app.title'), $user->email, $user->google2fa_secret);

            // Generate SVG QR code
            $qrCodeSvg = QrCode::svg($google2fa_url, 100);

            // Success response
            return response()->json(["google2fa_url" => (string) $qrCodeSvg], 200);
        } catch (\Exception $e) {
            // Error response
            report($e);
            return response()->json(['message' => "Something went wrong. Please try again."], 500);
        }
    }

    /**
     * Toggle Google two-factor authentication.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function googleTwofaToggle(Request $request)
    {
        $request->validate([
            'verify_code' => 'nullable'
        ]);

        try {
            $user = auth()->user();

            if (!$user->google2fa_enable) {
                if (!$request->verify_code) {
                    return response()->json(["message" => "Please enter the code of your authenticator app."], 400);
                }

                $google2fa = new Google2FA();
                $valid = $google2fa->verifyKey($user->google2fa_secret, $request->verify_code, 0);
                
                if (!$valid) {
                    return response()->json(["message" => "This code is wrong. Please try again."], 400);
                }

                $user->google2fa_enable = true;
                $status = "enabled";
            } else {
                $user->google2fa_enable = false;
                $status = "disabled";
            }

            $user->save();

            // Create activity log for toggling Google two-factor authentication
            $action = $status === 'enabled' ? 'Enable' : 'Disable';
            $message = "The authenticator app is $status.";
            ActivityLog::customer($user, 'Account', $action, LogLine::of($status === 'enabled' ? 'Two-factor login with an authenticator app switched on.' : 'Two-factor login with an authenticator app switched off.'));

            // Success response
            return response()->json(["message" => $message], 200);
        } catch (\Exception $e) {
            // Error response
            report($e);
            return response()->json(['message' => "Something went wrong. Please try again."], 500);
        }
    }

    /** The second step of a login: needs the pass of the first one, which has checked the password. */
    public function twoFaVerify(Request $request, TwoFactorLogin $login, LoginAttempts $attempts)
    {
        $request->validate([
            'login_token' => 'nullable|string|max:255',
            'code' => 'required|string|max:20',
        ]);

        $user = $login->user($request->login_token);
        if (! $user || $user->isBlocked()) {
            return $this->loginAgain();
        }

        $attempts->code($user);

        try {
            if (! $login->codeIsRight($user, $request->code)) {
                return response()->json(['message' => 'This code is wrong. Please try again.'], 500);
            }

            $login->forget($request->login_token);
            $attempts->forgetCodes($user);
            $user->storeLogin();
            $user['is_admin'] = $user->isSuperAdmin();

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

    private function loginAgain()
    {
        return response()->json(['message' => 'Your login has expired. Please log in with your password again.'], 401);
    }

    // Resend token verify
    public function twoFaResend(Request $request)
    {
        $request->validate(['login_token' => 'nullable|string|max:255']);

        $user = app(TwoFactorLogin::class)->user($request->login_token);
        if (! $user || $user->isBlocked()) {
            return $this->loginAgain();
        }

        try {
            // The app makes its own codes.
            if ($user->google2fa_enable) {
                return response()->json(['message' => 'This is not possible at the moment.'], 500);
            }

            $twoFaToken = TwoFa::where('user_id', $user->id)->first();

            if($twoFaToken && $twoFaToken->mail_limit < now()) {
                if($twoFaToken->expires_at >= now()) {
                    // Resend verification code via email
                    \Mail::to($user)->queue((new \App\Mail\User\TwoFactorAuthentication($user, $twoFaToken, request()->ip(), $request->userAgent()))->onQueue('default'));

                    // Update mail limit
                    $twoFaToken->mail_limit = now()->addMinute();
                    $twoFaToken->save();
                } else {
                    // Generate new verification code and resend
                    Helper::twoFactorAuthentication($user);
                }

                // Success response
                return response()->json([
                    'message' => "We have sent you a new code. Please check your email."
                ], 200);
            }

            // Error response
            return response()->json([
                'message' => "We have already sent you a code. Please wait 60 seconds before you ask for a new one."
            ], 500);
        } catch(\Exception $e) {
            // Error response
            report($e);
            return response()->json([
                'message' => "Something went wrong. Please try again."
            ], 500);
        }
    }
}