<?php

namespace App\Http\Controllers\Server;

use App\Http\Controllers\Controller;
use App\Models\Server\Server;
use App\Services\ActivityLog;
use App\Services\Central\CentralApi;
use App\Services\Central\CentralException;
use App\Services\Server\CentralServers;
use App\Services\Server\ServerCreation;

/** Opens a customer's own server: a one-time address that signs in to its panel. */
class PanelController extends Controller
{
    public function __construct()
    {
        $this->middleware('verifyOwnership');
    }

    public function index(Server $server, CentralApi $api, CentralServers $central)
    {
        if ($server->isPausedUntilPaid()) {
            return response()->json(['message' => 'You cannot access this server during the retention period!'], 500);
        }
        if (! ServerCreation::isFinished($server)) {
            return response()->json(['message' => 'This server is not ready yet.'], 409);
        }

        try {
            $url = $api->loginLink($central->idOf($server));
            ActivityLog::customer(auth()->user(), 'Server', 'Open', 'Panel of server '.ActivityLog::server($server).' opened.');

            return response()->json(['url' => $url])->header('Cache-Control', 'no-store, private');
        } catch (CentralException $e) {
            return response()->json(['message' => $e->getMessage()], 500);
        }
    }
}
