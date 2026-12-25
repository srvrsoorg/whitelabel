<?php

namespace App\Jobs\Subscription;

use App\Services\ActivityLog;
use App\Services\LogLine;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Enums\RemovalReason;
use App\Mail\Admin\Server\ServerNotDeleted;
use App\Models\User;
use App\Models\Admin\BillingDetail;
use App\Mail\User\CreditReminder\CreditReminder as CreditReminderMail;
use App\Mail\User\CreditReminder\{SecondCreditReminderMail, ServerDeletionMail};
use Carbon\Carbon;
use App\Services\Central\CentralException;
use App\Services\Server\ServerRemoval;

class CreditReminder implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    protected $user;

    /**
     * Create a new job instance.
     */
    public function __construct(User $user)
    {
        $this->user = $user;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            $user = $this->user;
            $creditReminders = $user->creditReminders()->whereHas('server')->get();
            $billingDetail = BillingDetail::first();
            $today = today();
            $hasDueMailSentToday = false;
            $hasRetentionMailSentToday = false;

            // Get all credit reminders for the user
            foreach ($creditReminders as $reminder) {
                $start = Carbon::parse($reminder->started_at)->format('Y-m-d');
                $due = Carbon::parse($reminder->due_at)->format('Y-m-d');
                $end = Carbon::parse($reminder->end_at)->format('Y-m-d');
                
                // Send Mails in Due days Period
                if ($today->greaterThanOrEqualTo($start) && $today->lessThan($due)) {
                    // Calculate the number of days since the start date
                    $daysSinceStart = (int) $today->diffInDays($start, true);
                    
                    // Check if the number of days is odd
                    if ($daysSinceStart % 2 == 0 || $daysSinceStart == 0) {
                        if (!$hasDueMailSentToday) {
                            \Mail::to($user)->queue((new CreditReminderMail($user))->onQueue('subscription'));

                            // Mark that an email has been sent today
                            $hasDueMailSentToday = true;
                        }
                    }
                }

                // Send Mail in Retention Period
                if ($today->greaterThanOrEqualTo($due) && $today->lessThan($end)) {
                    // Calculate the number of days since the due date
                    $daysSinceDue = (int) $today->diffInDays($due, true);

                    if ($daysSinceDue % 2 == 0 || $daysSinceDue == 0) {
                        if (!$hasRetentionMailSentToday) {
                            \Mail::to($user)->queue((new SecondCreditReminderMail($user))->onQueue('subscription'));
                            // Mark that an email has been sent today
                            $hasRetentionMailSentToday = true;
                        }
                    }
                }
            }

            $this->deleteUnpaid($user);
        } catch (\Exception $e) {
            report($e);
            $this->fail("Error occur while Sending Email");
        }
    }

    /** On the last day, and once more on the next one. An older server is never deleted by itself. */
    private function deleteUnpaid(User $user): void
    {
        $reminders = $user->creditReminders()->whereHas('server')
            ->whereDate('end_at', '>=', today()->subDay())->whereDate('end_at', '<=', today())
            ->orderBy('id')->get();

        $deleted = [];
        foreach ($reminders as $reminder) {
            // Asked again right before each one: the customer may have paid a moment ago.
            if ((float) User::whereKey($user->id)->value('credits') > 0) {
                break;
            }

            $server = $reminder->server;
            try {
                app(ServerRemoval::class)->remove($server, RemovalReason::UNPAID);
                $deleted[] = ['name' => $server->name, 'ip' => $server->ip];
                ActivityLog::system($user, 'Server', 'Delete', LogLine::of('Server :server deleted, because it was not paid in time.', ['server' => ActivityLog::server($server)]));
            } catch (CentralException $e) {
                // Not deleted. The other servers go on.
                report($e);
                $wasLastTry = Carbon::parse($reminder->end_at)->lt(today());
                if ($wasLastTry && $admin = User::where('role', 'administrator')->first()) {
                    \Mail::to($admin)->queue((new ServerNotDeleted($admin, $user, $server, $e->getMessage()))->onQueue('default'));
                }
            }
        }

        if ($deleted !== []) {
            \Mail::to($user)->queue((new ServerDeletionMail($user, $deleted))->onQueue('subscription'));
        }
    }
}
