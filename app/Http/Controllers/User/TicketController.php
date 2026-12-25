<?php

namespace App\Http\Controllers\User;

use App\Services\ActivityLog;
use App\Services\LogLine;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Models\{User, Ticket};
use Storage;
use App\Interfaces\TicketRepositoryInterface;
use App\Mail\Admin\Ticket\NotifyTicketCreated;
use Mail;

class TicketController extends Controller
{
    /**
     * TicketController constructor.
     *
     * @param  TicketRepositoryInterface  $ticketRepository
     */
    public function __construct(protected TicketRepositoryInterface $ticketRepository){
        $this->ticketRepository = $ticketRepository;
    }

    /**
     * Display a listing of the tickets.
     *
     * @param  Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request){
        try {
            // Retrieve authenticated user's tickets from the repository with filters
            $tickets = $this->ticketRepository->index($request, auth()->user());

            // Success response with Tickets details 
            return response()->json($tickets);
        } catch (\Exception $e) {
            // Log and handle exceptions
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again.",
            ],500);
        }
    }

    /**
     * Store a newly created ticket in database.
     *
     * @param  Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request){
        // Validate the request data
        $request->validate([
            'title' => ['required', 'string', 'max:255', 'not_regex:/\p{Cc}/u'],
            'server_id' => ['nullable', 'integer', Rule::exists('servers', 'id')->where('user_id', auth()->id())->whereNull('deleted_at')],
            'department' => 'required|string|max:255',
            'description' => 'required|string|max:16000',
            'attachment' => 'nullable|mimes:jpeg,jpg,png,webp|max:1024',
        ],[
            'attachment.max' => 'The image must not be greater than 1 MB.'
        ]);

        try {
            // Retrieved authenticated user
            $user = auth()->user();

            // Create a new ticket
            $ticket = $user->tickets()->create([
                'title' => $request->title,
                'server_id' => $request->server_id,
                'department' => $request->department,
            ]);

            // Initialize $attachment variable
            $attachment = null;

            // Check if attachment is present
            if ($request->hasFile('attachment')) {
                // Generate unique filename for attachment
                $attachment = $request->attachment->getUuidName();

                // Store attachment in storage
                Storage::disk('public')->putFileAs('ticket', $request->attachment, $attachment);
            }

            // Create a reply if the ticket was created
            if (filled($ticket)) {
                $ticket->replies()->create([
                    'reply' => $request->description,
                    'attachment' => $attachment,
                ]);
            }

            // notify to admin when user create new ticket
            $adminUser = User::where('role', 'administrator')->first();
            Mail::to($adminUser->email)->queue((new NotifyTicketCreated($adminUser, $ticket))->onQueue('default'));

            // Create activity
            ActivityLog::customer($user, 'Ticket', 'Create', LogLine::of('Ticket #:id created: :title', ['id' => $ticket->id, 'title' => $ticket->title]));

            // Success response
            return response()->json([
                "message" => "Your ticket is created.",
            ],200);
        } catch (\Exception $e) {
            // Log and handle exceptions
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again.",
            ],500);
        }
    }

    /**
     * Display the specified ticket.
     *
     * @param  \App\Models\Ticket  $ticket
     * @return \Illuminate\Http\JsonResponse
     */
    public function show(Ticket $ticket){
        try {
            // Check if the authenticated user owns the ticket
            if(!auth()->user()->tickets()->where("id", $ticket->id)->exists()){
                return response()->json([
                    "message" => "This is not your ticket.",
                ],403);
            }

            // Retrieve the ticket details from the repository
            $ticket = $this->ticketRepository->show($ticket);

            // Success response with Ticket details
            return response()->json([
                "ticket" => $ticket,
            ],200);
        } catch (\Exception $e) {
            // Log and handle exceptions
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again.",
            ],500);
        }
    }

    /**
     * Update the status of the specified ticket.
     *
     * @param  \App\Models\Ticket  $ticket
     * @param  string  $action
     * @return \Illuminate\Http\JsonResponse
     */
    public function statusUpdate(Ticket $ticket, $action){
        try {
            // Check if the authenticated user owns the ticket
            if(!auth()->user()->tickets()->where("id", $ticket->id)->exists()){
                return response()->json([
                    "message" => "This is not your ticket.",
                ],403);
            }

            // Validate the action
            if (!in_array($action, ['open', 'closed'])) {
                return response()->json([
                    "message" => "Invalid status!",
                ],500);
            }
            
            // Check if the ticket is already in the given status
            if ($ticket->status == $action) {
                return response()->json([
                    "message" => "The ticket is already $action."
                ],500);
            }

            $answer = $this->ticketRepository->statusUpdate($ticket, $action);
            ActivityLog::customer(auth()->user(), 'Ticket', 'Update', LogLine::of($action === 'closed' ? 'Ticket #:id closed.' : 'Ticket #:id opened again.', ['id' => $ticket->id]));

            return response()->json($answer);
        } catch (\Exception $e) {
            // Log and handle exceptions
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again."
            ],500);
        }
    }

    /**
     * Get a list of server IDs associated with the authenticated user.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function serverIds(){
        try {
            // fetch authenticated user's server details
            $serverIds = auth()->user()->servers()->where('agent_status', true)->select('id', 'name', 'ip')->get();

            // Success response with server details
            return response()->json([
                "server_ids" => $serverIds
            ],200);
        } catch (\Exception $e) {
            // Log and handle exceptions
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again."
            ],500);
        }
    }
}
