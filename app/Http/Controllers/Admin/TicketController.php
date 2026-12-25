<?php

namespace App\Http\Controllers\Admin;

use App\Services\ActivityLog;
use App\Services\LogLine;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\{User, Ticket};
use App\Interfaces\TicketRepositoryInterface;

class TicketController extends Controller
{
    /**
     * TicketController constructor.
     *
     * @param  \App\Interfaces\TicketRepositoryInterface  $ticketRepository
     */
    public function __construct(protected TicketRepositoryInterface $ticketRepository){
        $this->ticketRepository = $ticketRepository;
    }

    /**
     * Display a listing of the tickets.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request){
        try {
            // Retrieve tickets from the repository with filters
            $tickets = $this->ticketRepository->index($request);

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
     * Display the specified ticket.
     *
     * @param  \App\Models\Ticket  $ticket
     * @return \Illuminate\Http\JsonResponse
     */
    public function show(Ticket $ticket){
        try {
            // Retrieve the ticket details from the repository
            $ticket = $this->ticketRepository->show($ticket);

            // Success response with Ticket details
            return response()->json([
                "ticket" => $ticket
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
            $line = LogLine::of($action === 'closed' ? 'Ticket #:id closed.' : 'Ticket #:id opened again.', ['id' => $ticket->id]);
            ActivityLog::administrator('Ticket', 'Update', $ticket->user
                ? LogLine::of($action === 'closed' ? 'Ticket #:id of :who closed.' : 'Ticket #:id of :who opened again.', ['id' => $ticket->id, 'who' => ActivityLog::who($ticket->user)])
                : $line);
            if ($ticket->user) {
                ActivityLog::byAdministrator($ticket->user, 'Ticket', 'Update', $line);
            }

            return response($answer);
        } catch (\Exception $e) {
            // Log and handle exceptions
            report($e);
            return response()->json([
                "message" => "Something went wrong. Please try again."
            ],500);
        }
    }
}
