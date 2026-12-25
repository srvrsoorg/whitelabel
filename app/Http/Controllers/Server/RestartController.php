<?php

namespace App\Http\Controllers\Server;

use App\Http\Controllers\Controller;
use App\Models\Server\Server;
use App\Services\ActivityLog;
use App\Services\LogLine;
use App\Services\Server\ServerRestart;
use Illuminate\Http\JsonResponse;

/** Restarts a customer's own server. */
class RestartController extends Controller
{
    public function __construct()
    {
        $this->middleware('verifyOwnership');
    }

    public function __invoke(Server $server, ServerRestart $restart): JsonResponse
    {
        $problem = $restart->start($server);
        if ($problem !== null) {
            return response()->json(['message' => $problem], 409);
        }
        ActivityLog::customer(auth()->user(), 'Server', 'Restart', LogLine::of('Server :server restarted.', ['server' => ActivityLog::server($server)]));

        return response()->json(['message' => 'Your server is restarting. It will be back in one or two minutes.']);
    }
}
