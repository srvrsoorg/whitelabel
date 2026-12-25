<?php

namespace App\Http\Controllers\Admin\User;

use App\Services\ActivityLog;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User\TwoFa;
use App\Models\User;
use PragmaRX\Google2FAQRCode\Google2FA;
use App\Interfaces\TwoFaRepositoryInterface;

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

    /** In both logs: the account is the customer's. */
    private function log(User $user, string $action, string $what, string $done): void
    {
        ActivityLog::administrator('Account', $action, "{$what} of ".ActivityLog::who($user)." {$done}.");
        if (! $user->is(auth()->user())) {
            ActivityLog::byAdministrator($user, 'Account', $action, "{$what} {$done}.");
        }
    }

    /**
     * Toggle two-factor authentication.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function toggle(User $user)
    {
        try {
            $twoFa = $this->twoFaRepository->getTwoFa($user);

            $this->log($user, $twoFa['two_fa'] ? 'Enable' : 'Disable', 'Two-factor login', 'switched '.($twoFa['two_fa'] ? 'on' : 'off'));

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
    public function backupCodeShow(User $user)
    {
        try {

            // Return the backup codes for the user
            return response()->json($this->twoFaRepository->getBackupCode($user));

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
    public function regenerateBackupCodes(User $user)
    {
        try {

            $codes = $this->twoFaRepository->getRegeneratedBackupCode($user);
            $this->log($user, 'Update', 'New backup codes for the two-factor login', 'created');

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
    public function sendBackupCodeViaEmail(User $user)
    {
        try {

            $sent = $this->twoFaRepository->sendBackupCode($user);
            $this->log($user, 'Update', 'Backup codes for the two-factor login', 'sent by email');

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
}