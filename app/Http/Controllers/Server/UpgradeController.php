<?php

namespace App\Http\Controllers\Server;

use App\Http\Controllers\Controller;
use App\Jobs\Server\AdvanceUpgrade;
use App\Models\Admin\Configuration\Plan;
use App\Models\Server\Server;
use App\Services\ActivityLog;
use App\Services\LogLine;
use App\Services\Server\ServerPage;
use App\Services\Server\ServerUpgrades;
use App\Services\Server\UpgradeRefused;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/** A customer moves an own server to a bigger plan. */
class UpgradeController extends Controller
{
    public function __construct()
    {
        $this->middleware('verifyOwnership');
    }

    /** The plans to choose from. */
    public function index(Server $server, ServerUpgrades $upgrades): JsonResponse
    {
        if ($problem = $upgrades->problem($server)) {
            return response()->json(['message' => $problem], 409);
        }
        try {
            $plans = $upgrades->plans($server);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'The plans could not be loaded. Please try again in a moment.'], 503);
        }
        $credits = (float) auth()->user()->credits;

        return response()->json([
            'credits' => $credits,
            'current' => ServerPage::plan($server->plan()->withTrashed()->first()) + ['monthly' => (float) $server->subscription->monthly_price],
            'plans' => $plans->map(fn (Plan $plan) => ['id' => $plan->id] + ServerPage::plan($plan) + [
                'monthly' => (float) $plan->price_per_month,
                'enough_credits' => $credits >= (float) $plan->price_per_month,
            ]),
        ]);
    }

    public function store(Request $request, Server $server, ServerUpgrades $upgrades): JsonResponse
    {
        $data = $request->validate(['plan_id' => 'required|integer', 'monthly' => 'required|numeric']);

        try {
            $upgrade = $upgrades->start($server, (int) $data['plan_id'], (float) $data['monthly']);
        } catch (UpgradeRefused $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }
        $plan = ServerPage::plan($upgrade->toPlan);
        ActivityLog::customer(auth()->user(), 'Server', 'Upgrade', LogLine::of('Upgrade of server :server started: :cores CPU, :ram GB RAM, :disk GB disk.', ['server' => ActivityLog::server($server), 'cores' => $plan['cores'], 'ram' => round($plan['ram_mb'] / 1024, 1), 'disk' => $plan['disk_gb']]));
        AdvanceUpgrade::dispatch($upgrade)->onQueue('server');

        return response()->json(['message' => 'The upgrade has started. Your server is offline for some minutes.'], 202);
    }
}
