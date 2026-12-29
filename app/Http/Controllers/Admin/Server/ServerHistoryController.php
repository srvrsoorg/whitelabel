<?php

namespace App\Http\Controllers\Admin\Server;

use App\Http\Controllers\Controller;
use App\Models\Server\Server;
use App\Services\Server\ServerHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The administrator's pages about one server's charges, upgrades and tickets. They only read. */
class ServerHistoryController extends Controller
{
    public function __construct(private readonly ServerHistory $history) {}

    public function billing(Server $server): JsonResponse
    {
        return response()->json(['billing' => $this->history->billing($server)]);
    }

    public function upgrades(Server $server): JsonResponse
    {
        return response()->json(['upgrades' => $this->history->upgrades($server)]);
    }

    public function tickets(Request $request, Server $server): JsonResponse
    {
        // Sent by the page itself, so there is nobody to explain a wrong number to.
        $perPage = min(100, max(1, $request->integer('per_page', 10)));

        return response()->json(['tickets' => $this->history->tickets($server, $perPage)]);
    }
}
