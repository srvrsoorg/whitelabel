<?php

namespace App\Http\Controllers\Admin\Server;

use App\Services\ActivityLog;
use App\Services\LogLine;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Server\{Server, Subscription};
use App\Models\User;

class SubscriptionController extends Controller
{
    /**
     * Update the subscription details for a specific server and user.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\User  $user
     * @param  \App\Models\Server\Server  $server
     * @param  \App\Models\Server\Subscription  $subscription
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, User $user, Server $server, Subscription $subscription){
        // Validate the incoming request data
        $request->validate([
            "amount" => "required|numeric|min:0|max:999999",
        ]);

        try {
            // Check if the server is associated with the user
            if(!$user->servers()->find($server->id)){
                return response()->json([
                    "message" => "Server is not associated with the user!"
                ],500);
            }

            // Verify that the subscription belongs to the specified server
            if($server->subscription->id != $subscription->id){
                return response()->json([
                    "message" => "Subscription is not associated with the server!"
                ],500);
            }

            $before = $subscription->only('monthly_price');
            $subscription->update(["monthly_price" => $request->amount]);

            $change = ActivityLog::changes($before, $subscription->only('monthly_price'), ['monthly_price' => 'price per month|money']);
            if ($change !== []) {
                $name = ActivityLog::server($server);
                ActivityLog::administrator('Subscription', 'Update', LogLine::of('Server :server of :who changed: :changes.', ['server' => $name, 'who' => ActivityLog::who($user), 'changes' => $change]));
                ActivityLog::byAdministrator($user, 'Server', 'Update', LogLine::of('Server :server changed: :changes.', ['server' => $name, 'changes' => $change]));
            }

            // Return a success response: subscription updated successfully.
            return response()->json([
                "message" => "The new price is saved."
            ],200);
        } catch (\Exception $e) {
            // Log the exception and return JSON response with error message
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again.",
            ],500);
        }
    }
}
