<?php

namespace App\Http\Controllers\Admin\Installation;

use App\Services\ActivityLog;
use App\Services\LogLine;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Admin\{Smtp, SiteSetting};

class SmtpController extends Controller
{
    /**
     * Store or update SMTP configuration.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        // Validate the incoming request data
        $request->validate([
            'host' => 'required|string|max:255',
            'port' => 'required|integer|digits_between:1,6',
            'username' => 'required|string|max:255',
            'password' => 'required|string|max:255',
            'from_name' => ['required', 'string', 'max:255', 'not_regex:/[<>\p{Cc}]/u'],
            'from_email' => 'required|email|max:255',
            'encryption' => 'required|string|max:255'
        ]);

        try {
            // Check if site settings exist and if no user is authenticated
            if(SiteSetting::exists() && !auth()->user()) {
                return response()->json([
                    'message' => "The panel is already set up. Please log in to change the email settings.",
                ], 500);
            }

            // Check if SMTP configuration exists
            if(Smtp::exists()) {
                Smtp::first()->delete();
            }
            
            // Create a new Smtp model instance
            Smtp::create($request->post());            

            // Restart the queue worker for changes to take effect
            \Artisan::call('queue:restart');

            // Store Activity
            if(auth()->user()) {
                ActivityLog::administrator('Smtp', 'Update', LogLine::of('Email settings saved: server :host, sender :email.', ['host' => $request->host, 'email' => $request->from_email]));
            }

            // ✅ Success response: SMTP configuration has been created/updated successfully
            return response()->json([
                'message' => "The email settings are saved."
            ], 200);

        } catch (\Exception $e) {
            // ❌ Error response: Handle and respond to any exceptions
            report($e);
            return response()->json([
                'message' => "Something went wrong. Please try again."
            ], 500);
        }
    }

    /**
     * Retrieve and return SMTP configuration.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        try {
            // Return SMTP configuration as JSON
            return response()->json([
                'smtp' => Smtp::first()
            ]);

        } catch (\Exception $e) {
            // ❌ Error response: Handle and respond to any exceptions
            report($e);
            return response()->json([
                'message' => "Something went wrong. Please try again."
            ], 500);
        }
    }

    /**
     * Send a test email to verify SMTP configuration.
     *
     * @return \Illuminate\Http\Response
     */
    public function testMail()
    {
        try {
            // Retrieved authenticated user
            $user = auth()->user();

            // Check if SMTP configuration exists
            if (!Smtp::exists()) {
                return response()->json([
                    'message' => "Please save the email settings first."
                ], 500);
            }

            // Send a test email
            \Mail::to($user->email)->send(new \App\Mail\User\SendTestMail($user));

            // ✅ Success response: Test mail sent successfully
            return response()->json([
                'message' => "The test email is sent."
            ], 200);

        } catch (\Exception $e) {
            // ❌ Error response: Handle and respond to any exceptions
            report($e);
            return response()->json([
                'message' => $e->getMessage() ? $e->getMessage() : "Something went wrong. Please try again."
            ], 500);
        }
    }
}