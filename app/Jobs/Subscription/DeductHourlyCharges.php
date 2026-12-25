<?php

namespace App\Jobs\Subscription;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Models\Server\Subscription;
use App\Models\Admin\BillingDetail;
use Illuminate\Support\Facades\DB;

class DeductHourlyCharges implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    protected $subscription;

    /**
     * Create a new job instance.
     */
    public function __construct(Subscription $subscription)
    {
        $this->subscription = $subscription; 
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            // A late queue holds several jobs for one server: they wait here for each other,
            // and the next one reads what the one before has charged.
            DB::transaction(function () {
                $subscription = Subscription::whereKey($this->subscription->id)->lockForUpdate()->first();
                if ($subscription?->server) {
                    $this->charge($subscription);
                }
            }, 3);
        } catch (\Exception $e) {
            report($e);
            $this->fail("Something went wrong while deduct hourly charges of subscription : " . $this->subscription->id);
        }
    }

    private function charge(Subscription $subscription): void
    {
        $server = $subscription->server;
        $user = $subscription->user;
        $billingDetail = BillingDetail::first();

        // Store User Credit Reminder 
        if ($user->credits <= 0 && !$subscription->creditReminder) {
            if($billingDetail && $billingDetail->billing_mode == 'prepaid'){
                // Create a new record if no existing reminder
                $creditReminder = $user->creditReminders()->create([
                    'server_id' => $server->id,
                    'subscription_id' => $subscription->id,
                    'started_at' => now(),
                    'due_at' => now()->addDays((int) $billingDetail->due_days),
                    'end_at' => now()->addDays((int) $billingDetail->due_days + (int) $billingDetail->retention_period),
                ]);
            } elseif ($billingDetail && $billingDetail->billing_mode == 'postpaid' && now()->isSameDay(now()->startOfMonth())){
               $creditReminder = $user->creditReminders()->create([
                    'server_id' => $server->id,
                    'subscription_id' => $subscription->id,
                    'started_at' => now(),
                    'due_at' => now()->addDays((int) $billingDetail->due_days),
                    'end_at' => now()->addDays((int) $billingDetail->due_days + (int) $billingDetail->retention_period),
                ]);
            }
        }elseif($user->credits > 0 && $subscription->creditReminder) {
            // Delete existing reminders if user credits are positive
            $user->creditReminders()->where('subscription_id', $subscription->id)->delete();
        }

        // Check if there's already an entry for this month
        $currentMonth = now()->startOfMonth()->toDateTimeString(); // First day of the current month
        $activeCharges = $subscription->usageSummaries()->firstOrCreate([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'subscription_id' => $subscription->id, 
            'started_at' => $currentMonth, // Ensure this is for the current month
        ],[
            'deduct_amount' => 0,
            'server_name' => $server->name,
            'server_ip' => $server->ip,
        ]);
        
        $hourlyRate = $subscription->monthly_price / (now()->daysInMonth * 24);

        // A new month goes on where the last one ended, also when the panel was off in between.
        // The first hour of a server is charged when it is ready.
        $lastDeductAt = $activeCharges->last_deduct_at
            ?? $subscription->usageSummaries()->whereKeyNot($activeCharges->id)->max('last_deduct_at')
            ?? now()->subHour()->toDateTimeString();
        // Whole hours only: what is left of an hour is charged when it is over.
        $hoursDiff = max(0, (int) now()->parse($lastDeductAt)->diffInHours(now()));

        if(!$activeCharges->last_deduct_at) {
            $activeCharges->timestamps = false;
            $activeCharges->created_at = $lastDeductAt;
            $activeCharges->last_deduct_at = $lastDeductAt;
            $activeCharges->save();
        }

        if ($hoursDiff > 0) {
            // Credits have three digits. Rounding every hour alone would add up over the month,
            // so an hour costs what the month costs with it, less what it cost without it.
            $before = (int) now()->parse($activeCharges->getRawOriginal('created_at') ?? $lastDeductAt)->diffInHours($lastDeductAt, true);
            $totalDeduction = round(($before + $hoursDiff) * $hourlyRate, 3) - round($before * $hourlyRate, 3);
            $subscription->user->decrement('credits', $totalDeduction);
            $activeCharges->timestamps = false;
            $activeCharges->increment('deduct_amount', $totalDeduction);
            $activeCharges->last_deduct_at = now()->parse($activeCharges->last_deduct_at)->addHours($hoursDiff)->toDateTimeString();
            $activeCharges->save();
        }
        
        // Update started_at separately if needed
        $activeCharges->timestamps = false;
        $activeCharges->forceFill(['started_at' => $currentMonth])->save();
        $activeCharges->timestamps = true;
    }
}