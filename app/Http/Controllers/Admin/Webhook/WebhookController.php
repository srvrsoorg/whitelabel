<?php

namespace App\Http\Controllers\Admin\Webhook;

use App\Services\ActivityLog;
use App\Services\LogLine;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Admin\Webhook\Webhook;
use App\Models\Admin\Webhook\WebhookEvent;
use Database\Seeders\WebhookEventSeeder;
use Artisan;
use App\Services\WebhookService;

class WebhookController extends Controller
{
     /**
     * Display a list of all webhooks with their events.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request) {
        try {
            $perPage = $request->input('per_page', 10);
            $webhooks = Webhook::with('events:id,name')
                ->orderByDesc('created_at')
                ->paginate($perPage);

            return response()->json([
                "webhooks" => $webhooks
            ], 200);
        } catch(\Exception $e) {
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again."
            ], 500);
        }
    }

    /**
     * Store a newly created webhook with its associated events.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request) {
        $request->validate([
            'name' => 'required|string',
            'url' => 'required|url',
            'secret' => 'nullable|string',
            'status' => 'required|boolean',
            'event_ids' => 'required|array|min:1',
            'event_ids.*' => 'exists:webhook_events,id',
        ]);
        
        try {
            $webhook = Webhook::create($request->only(['name','url', 'secret', 'status']));

            $webhook->events()->sync($request->event_ids);

            ActivityLog::administrator('Webhook', 'Create', LogLine::of('Webhook :name created.', ['name' => $webhook->name]));

            return response()->json([
                "message" => __('The webhook :name is created.', ['name' => $webhook->name])
            ], 200);
        } catch(\Exception $e) {
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again."
            ], 500);
        }
    }

    /**
     * Display a specific webhook with limited details (id, name, url) 
     * along with its associated events (id, name only).
     *
     * @param  Webhook  $webhook
     * @return \Illuminate\Http\JsonResponse
     */
    public function show(Webhook $webhook) {
        try {
            // Load only the events with id and name
            $webhook->load('events:id,name');

            // Select only the fields you want from webhook
            $webhookData = $webhook->only(['id', 'name', 'url']);

            // Attach the events
            $webhookData['events'] = $webhook->events->map(function($event) {
                return [
                    'id' => $event->id,
                    'name' => $event->name,
                ];
            });

            return response()->json([
                "webhook" => $webhookData
            ], 200);
        } catch(\Exception $e) {
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again."
            ], 500);
        }
    }

    /**
     * Update an existing webhook and its associated events.
     *
     * @param Request $request
     * @param Webhook $webhook
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request, Webhook $webhook) {
        $request->validate([
            'name' => 'required|string',
            'url' => 'required|url',
            'secret' => 'nullable|string',
            'status' => 'required|boolean',
            'event_ids' => 'required|array|min:1',
            'event_ids.*' => 'exists:webhook_events,id',
        ]);

        try {
            $names = ['name' => 'name|text', 'url' => 'address', 'secret' => 'secret', 'status' => 'on or off'];
            $before = $webhook->only(array_keys($names));
            $webhook->update($request->only(['name','url','secret', 'status']));

            $events = array_filter($webhook->events()->sync($request->event_ids));

            $changes = [...ActivityLog::changes($before, $webhook->only(array_keys($names)), $names), ...($events === [] ? [] : [LogLine::of('events')])];
            if ($changes !== []) {
                ActivityLog::administrator('Webhook', 'Update', LogLine::of('Webhook :name changed: :changes.', ['name' => $webhook->name, 'changes' => $changes]));
            }

            return response()->json([
                "message" => __('The webhook :name is saved.', ['name' => $webhook->name])
            ], 200);
        } catch(\Exception $e) {
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again."
            ], 500);
        }
    }

    /**
     * Delete a webhook by its ID.
     *
     * @param Request $request
     * @param Webhook $webhook
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy(Webhook $webhook) {
        try {
            $webhookName = $webhook->name;
            $webhook->delete();
            
            ActivityLog::administrator('Webhook', 'Delete', LogLine::of('Webhook :name deleted.', ['name' => $webhookName]));

            return response()->json([
                "message" => __('The webhook :name is deleted.', ['name' => $webhookName])
            ], 200);
        } catch(\Exception $e) {
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again."
            ], 500);
        }
    }

    /**
     * Toggle the status of a webhook (enable/disable).
     *
     * @param  \App\Models\Admin\Webhook\Webhook  $webhook
     * @return \Illuminate\Http\JsonResponse
     */
    public function toggleWebhook(Webhook $webhook) {
        try {
            // Toggle the status
            $webhook->status = !$webhook->status;
            $webhook->save();

            ActivityLog::administrator('Webhook', 'Update', LogLine::of($webhook->status ? 'Webhook :name switched on.' : 'Webhook :name switched off.', ['name' => $webhook->name]));

            return response()->json([
                'message' => __($webhook->status ? 'The webhook :name is enabled.' : 'The webhook :name is disabled.', ['name' => $webhook->name])
            ], 200);
        } catch(\Exception $e) {
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again."
            ], 500);
        }
    }

     /**
     * Get all available webhook events.
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getEvents() {
        try{
            // Seed only if no events exist
            if (!WebhookEvent::exists()) {
                Artisan::call('db:seed', [
                    '--class' => WebhookEventSeeder::class,
                    '--force' => true,
                ]);
            }

            $events = WebhookEvent::all();

            return response()->json([
                "events" => $events
            ], 200);
        } catch(\Exception $e) {
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again."
            ], 500);
        }
    }

    /**
     * Retrieve the logs/history for a specific webhook.
     *
     * @param Request $request
     * @param Webhook $webhook
     * @return \Illuminate\Http\JsonResponse
     */
    public function getLogs(Request $request, Webhook $webhook) {
        try {
            $perPage = $request->input('per_page', 10);

            $logs = $webhook->logs()
                ->orderByDesc('created_at')
                ->paginate($perPage);

            return response()->json([
                'logs' => $logs
            ], 200);
        } catch(\Exception $e) {
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again."
            ], 500);
        }
    }

    /**
     * Trigger a test webhook for the given webhook.
     * @param  \App\Models\Admin\Webhook\Webhook  $webhook
     * @param  \App\Services\WebhookService       $webhookService
     * @return \Illuminate\Http\JsonResponse
     */
    public function testWebhook(Webhook $webhook, WebhookService $webhookService) {
        try {
            $payload = $webhookService->test($webhook);
            if($payload == null) {
                return response()->json([
                    "message" => __('The webhook :name is disabled. Please enable it to test it.', ['name' => $webhook->name])
                ], 500);
            }
            return response()->json([
                "message" => __('The test for the webhook :name is sent.', ['name' => $webhook->name])
            ], 200);
        } catch(\Exception $e) {
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again."
            ], 500);
        }
    }
}
