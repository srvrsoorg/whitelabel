<?php

namespace App\Services\Server;

use App\Helpers\MailText;
use App\Mail\Admin\Server\ServerUpgradeFailed;
use App\Mail\Server\ServerNotUpgraded;
use App\Mail\Server\ServerUpgraded;
use App\Models\Admin\Configuration\Plan;
use App\Models\Server\Server;
use App\Models\Server\ServerUpgrade;
use App\Models\User;
use App\Services\ActivityLog;
use App\Services\LogLine;
use App\Services\Cloud\CloudRefused;
use App\Services\Cloud\CloudResize;
use App\Services\Cloud\CloudSilent;
use App\Services\Cloud\ResizeProgress;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Moves a customer's server to a bigger plan, step by step:
 *
 * waiting -> (stopping) -> resizing -> starting -> finished
 *
 * What goes wrong goes to "restoring", which only waits until the machine runs again, and ends as
 * failed. The customer pays the new price from "finished" on, and never for a failed one.
 */
class ServerUpgrades
{
    /** Minutes a step may take. Copying a big disk takes hours. */
    private const LIMITS = ['stopping' => 5, 'resizing' => 360, 'starting' => 15, 'restoring' => 15];

    /** Minutes after which a request nobody saw arrive counts as not arrived. */
    private const ARRIVES = 5;

    /** Seconds between two looks. */
    public const PAUSE = 10;

    public function __construct(private readonly CloudResize $cloud, private readonly ServerRestart $restart) {}

    /** @return string|null why this server can't be upgraded now, for the customer */
    public function problem(Server $server): ?string
    {
        return match (true) {
            ! ServerCreation::isFinished($server) => 'This server is not ready yet.',
            $server->isPausedUntilPaid() => 'Please add credits first. Then you can use this server again.',
            ServerUpgrade::isRunningFor($server) => 'This server is being upgraded now.',
            ! $this->cloud->isPossible($server->serverInstance) || $server->subscription === null || $this->plan($server) === null => 'This server cannot be upgraded.',
            $this->restart->isRunning($server) => 'This server is restarting. Please wait two minutes.',
            default => null,
        };
    }

    /**
     * The bigger plans the reseller sells in the same place, and the cloud company can give now.
     *
     * @return Collection<int, Plan>
     *
     * @throws CloudRefused|CloudSilent
     */
    public function plans(Server $server): Collection
    {
        $now = $this->plan($server);
        $bigger = Plan::query()->where('provider_id', $server->serverInstance->cloud_provider_id)->where('region', $now->region)
            ->where('visible', true)->whereKeyNot($now->id)->where('size_slug', '!=', $now->size_slug)->orderBy('price_per_month')->orderBy('id')->get()
            ->filter(function (Plan $plan) use ($now): bool {
                // Nothing may shrink: a disk can't, and a customer who asks for more gets more.
                $steps = array_map(fn (string $what) => (int) $plan->{$what} <=> (int) $now->{$what}, ['cores', 'ram', 'disk']);

                return min($steps) >= 0 && max($steps) > 0;
            });
        if ($bigger->isEmpty()) {
            return $bigger;
        }
        $possible = $this->cloud->sizes($server->serverInstance);

        return $bigger->filter(fn (Plan $plan) => $possible === null || in_array($plan->size_slug, $possible, true))->values();
    }

    /**
     * @param  float  $price  what the customer saw and agreed to
     *
     * @throws UpgradeRefused with the reason, for the customer
     */
    public function start(Server $server, int $planId, float $price): ServerUpgrade
    {
        if ($problem = $this->problem($server)) {
            throw new UpgradeRefused($problem);
        }
        try {
            $plan = $this->plans($server)->firstWhere('id', $planId);
        } catch (Throwable $e) {
            report($e);

            throw new UpgradeRefused('The plans could not be checked. Please try again in a moment.');
        }
        if ($plan === null) {
            throw new UpgradeRefused('This plan is not available now. Please choose another one.');
        }
        if (abs((float) $plan->price_per_month - $price) >= 0.005) {
            throw new UpgradeRefused('The price of this plan has changed. Please look at it again.');
        }

        $upgrade = DB::transaction(function () use ($server, $plan): ServerUpgrade {
            // Two clicks in the same moment wait here for each other.
            Server::query()->lockForUpdate()->findOrFail($server->id);
            if (ServerUpgrade::isRunningFor($server)) {
                throw new UpgradeRefused('This server is being upgraded now.');
            }
            if ((float) $server->user()->value('credits') < (float) $plan->price_per_month) {
                throw new UpgradeRefused('Your credits are too low for this plan. Please add credits first.');
            }

            return ServerUpgrade::create([
                'server_id' => $server->id, 'from_plan_id' => $server->plan_id, 'to_plan_id' => $plan->id,
                'old_price' => $server->subscription->monthly_price, 'new_price' => $plan->price_per_month,
                'status' => ServerUpgrade::RUNNING, 'step' => 'waiting', 'step_at' => now(),
            ]);
        });

        return $upgrade;
    }

    /** One look at a running upgrade, and what follows from it. */
    public function advance(ServerUpgrade $upgrade): void
    {
        // The chain of jobs and the scheduler may both come: one of them looks.
        $isMine = ServerUpgrade::query()->whereKey($upgrade->id)->where('status', ServerUpgrade::RUNNING)
            ->where(fn ($query) => $query->whereNull('checked_at')->orWhere('checked_at', '<=', now()->subSeconds(self::PAUSE - 2)))
            ->update(['checked_at' => now()]) === 1;
        $upgrade->refresh();
        if (! $isMine) {
            return;
        }
        $server = $upgrade->server;
        $machine = $server?->serverInstance;
        if ($machine === null) {
            $upgrade->update(['status' => ServerUpgrade::FAILED, 'error' => 'The server was deleted.', 'finished_at' => now()]);

            return;
        }

        try {
            match ($upgrade->step) {
                'waiting' => $this->begin($upgrade),
                'stopping' => $this->cloud->isOn($machine) ? $this->checkLimit($upgrade, 'The machine did not shut down.') : $this->resize($upgrade),
                'resizing' => $this->look($upgrade),
                'starting', 'restoring' => $this->bringBack($upgrade),
            };
        } catch (CloudRefused $e) {
            $this->restore($upgrade, $e->getMessage());
        } catch (Throwable $e) {
            // No answer, or one nobody understands: look again later.
            if (! $e instanceof CloudSilent) {
                report($e);
            }
            $this->checkLimit($upgrade, $e instanceof CloudSilent ? $e->getMessage() : 'The answer was not understood.');
        }
    }

    private function begin(ServerUpgrade $upgrade): void
    {
        if (! $this->cloud->mustBeOff($upgrade->server->serverInstance)) {
            $this->resize($upgrade);

            return;
        }
        $this->go($upgrade, 'stopping');
        $this->cloud->turnOff($upgrade->server->serverInstance);
    }

    private function resize(ServerUpgrade $upgrade): void
    {
        // Saved before asking: whatever happens in between, it is never asked for twice.
        $this->go($upgrade, 'resizing');
        $upgrade->update(['reference' => $this->cloud->start($upgrade->server->serverInstance, $upgrade->toPlan->size_slug)]);
    }

    private function look(ServerUpgrade $upgrade): void
    {
        $progress = $this->cloud->progress($upgrade->server->serverInstance, $upgrade->toPlan->size_slug, $upgrade->reference, $upgrade->step_at);

        match ($progress) {
            ResizeProgress::DONE => $this->go($upgrade, 'starting'),
            ResizeProgress::BUSY => $this->checkLimit($upgrade, 'It took too long. The cloud company may still be working on it.'),
            ResizeProgress::IDLE => $upgrade->step_at->lte(now()->subMinutes(self::ARRIVES)) ? $this->restore($upgrade, 'The cloud company did not start the change.') : null,
        };
    }

    private function bringBack(ServerUpgrade $upgrade): void
    {
        $machine = $upgrade->server->serverInstance;
        if ($this->cloud->isOn($machine)) {
            $upgrade->step === 'starting' ? $this->finish($upgrade) : $this->fail($upgrade, runsAgain: true);

            return;
        }
        try {
            $this->cloud->turnOn($machine);
        } catch (CloudRefused) {
            // Usually "it is starting already". The limit ends it when not.
        }
        $this->checkLimit($upgrade, 'The machine has its new size, but it did not start again.');
    }

    private function go(ServerUpgrade $upgrade, string $step): void
    {
        $upgrade->update(['step' => $step, 'step_at' => now()]);
    }

    private function checkLimit(ServerUpgrade $upgrade, string $error): void
    {
        $limit = self::LIMITS[$upgrade->step] ?? self::ARRIVES;
        if ($upgrade->step_at->gt(now()->subMinutes($limit))) {
            return;
        }
        in_array($upgrade->step, ['starting', 'restoring'], true)
            ? $this->fail($upgrade, runsAgain: false, error: $error)
            : $this->restore($upgrade, $error);
    }

    private function restore(ServerUpgrade $upgrade, string $error): void
    {
        if ($upgrade->step === 'restoring') {
            $this->checkLimit($upgrade, $error);

            return;
        }
        $upgrade->update(['error' => $error]);
        $this->go($upgrade, 'restoring');
    }

    private function finish(ServerUpgrade $upgrade): void
    {
        DB::transaction(function () use ($upgrade): void {
            $server = Server::query()->lockForUpdate()->findOrFail($upgrade->server_id);
            $plan = $upgrade->toPlan;
            $server->update(['plan_id' => $plan->id]);
            $server->subscription?->update(['plan_id' => $plan->id, 'amount' => $upgrade->new_price, 'monthly_price' => $upgrade->new_price]);
            $server->serverInstance?->update(['cpu' => (int) $plan->cores, 'memory' => (int) $plan->ram, 'disk_size' => (int) $plan->disk]);
            $upgrade->update(['status' => ServerUpgrade::FINISHED, 'finished_at' => now()]);
        });
        if ($upgrade->server->user) {
            ActivityLog::system($upgrade->server->user, 'Server', 'Upgrade', LogLine::of('Server :server upgraded. Price per month: :new (before: :old).', ['server' => ActivityLog::server($upgrade->server), 'new' => MailText::money($upgrade->new_price), 'old' => MailText::money($upgrade->old_price)]));
            rescue(fn () => Mail::to($upgrade->server->user)->queue((new ServerUpgraded($upgrade))->onQueue('server')));
        }
    }

    private function fail(ServerUpgrade $upgrade, bool $runsAgain, ?string $error = null): void
    {
        $upgrade->update(['status' => ServerUpgrade::FAILED, 'finished_at' => now(), 'error' => $upgrade->error ?? $error]);
        if ($upgrade->server?->user) {
            ActivityLog::system($upgrade->server->user, 'Server', 'Upgrade', LogLine::of('Upgrade of server :server failed. Its plan and its price stay the same.', ['server' => ActivityLog::server($upgrade->server)]));
            rescue(fn () => Mail::to($upgrade->server->user)->queue((new ServerNotUpgraded($upgrade, $runsAgain))->onQueue('server')));
        }
        if ($admin = User::where('role', 'administrator')->first()) {
            rescue(fn () => Mail::to($admin)->queue((new ServerUpgradeFailed($admin, $upgrade, $runsAgain))->onQueue('default')));
        }
    }

    /** Its plan, also when it is no longer sold. */
    private function plan(Server $server): ?Plan
    {
        return $server->plan()->withTrashed()->first();
    }
}
