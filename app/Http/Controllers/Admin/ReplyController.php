<?php

namespace App\Http\Controllers\Admin;

use App\Services\ActivityLog;
use App\Services\LogLine;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Interfaces\TicketRepositoryInterface;
use App\Models\{Ticket, Reply, User};
use App\Mail\User\Ticket\TicketAnswered;
use Illuminate\Support\Facades\Mail;

class ReplyController extends Controller
{   
    /**
     * ReplyController constructor.
     *
     * @param  \App\Interfaces\TicketRepositoryInterface  $ticketRepository
     */
    public function __construct(protected TicketRepositoryInterface $ticketRepository){
        $this->ticketRepository = $ticketRepository;
    }

    /**
     * Display a listing of the replies for a specific ticket.
     *
     * @param  \App\Models\Ticket  $ticket
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Ticket $ticket){
        try {
            $user = $ticket->user ? $ticket->user->only('id', 'name', 'email', 'avatar') : null;

            // Retrieve replies from the repository
            $replies = $this->ticketRepository->replyIndex($ticket, auth()->user());

            // Success response with replies details
            return response()->json([
                "user" => $user,
                "replies" => $replies,
            ],200);
        } catch (\Exception $e) {
            // Log and handle exceptions
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again."
            ],500);
        }
    }

    /**
     * Store a newly created reply in database.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \App\Models\Ticket  $ticket
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request, Ticket $ticket){
        // Validate the request data
        $request->validate([
            'reply' => 'nullable|required_without:attachment|string|max:16000',
            'attachment' => 'nullable|required_without:reply|mimes:jpeg,jpg,png,webp|max:1024',
        ],[
            'attachment.max' => 'The image must not be greater than 1 MB.',
        ]);

        try {
            if($ticket->status == 'closed'){
                return response()->json([
                    'message' => 'This ticket is closed. Please open it again to reply.'
                ],500);
            }

            // Check if the user associated with the ticket is deleted
            if (!$ticket->user) {
                return response()->json([
                    'message' => 'The user of this ticket was deleted, so nobody can reply any more.'
                ], 404);
            }

            // Store the reply using the repository
            $reply = $this->ticketRepository->storeReply($request, $ticket);

            // The answer is saved: an email that can't go out changes nothing about that.
            rescue(fn () => Mail::to($ticket->user)->queue((new TicketAnswered($reply))->onQueue('default')));

            // Store Activity
            ActivityLog::administrator('Ticket', 'Create', LogLine::of('Reply to ticket #:id of :who sent.', ['id' => $ticket->id, 'who' => ActivityLog::who($ticket->user)]));

            // Success response
            return response()->json([
                "message" => "Your reply is sent.",
            ],200);
        } catch (\Exception $e) {
            // Log and handle exceptions
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again.",
            ],500);
        }
    }
}
