<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Http\Models\EmailQueue;
use App\Http\Models\Employee;
use Illuminate\Support\Facades\Log;

class MailController extends Controller
{
    public function sendEmailForWebTriatra(Request $request)
    {
        Log::info('Received request to send email to admin from user', ['data' => $request->all()]);
        $parameter = $request->only(['mail_to', 'mail_from', 'subject', 'name', 'phone', 'body']);

        // Retrieve parameters
        $mailTo = $parameter["mail_to"];
        $mailFrom = $parameter["mail_from"];
        $subject = $parameter["subject"];
        $name = $parameter["name"];
        $phone = $parameter["phone"];
        $body = $parameter["body"];

        // Find target employee
        $employee = Employee::where('office_email', $mailTo)->first();

        if (!$employee) {
            Log::error('Failed to find employee by office email', ['email' => $mailTo]);
            return response()->json(['error' => 'Employee not found'], 404);
        }

        // User to Admin Email
        $userToAdminEmail = new EmailQueue();
        $userToAdminEmail->recipient_email = $mailTo;
        $userToAdminEmail->subject = $subject;
        $userToAdminEmail->user_id_target = $employee->user->id;
        $userToAdminEmail->email_body_custom = "<p>Name: $name<br/><br/>Phone: $phone<br/><br/>Body: $body</p>";
        $userToAdminEmail->action_from = 'user_to_admin';
        $userToAdminEmail->email_from = $mailFrom;
        $userToAdminEmail->created_by = $employee->user->id;
        $userToAdminEmail->status_send = false;
        $userToAdminEmail->save();

        Log::info('Saved email queue for user to admin', ['data' => $userToAdminEmail->toArray()]);
        // Sending admin's response to the user
        $subjectAdminToUser = 'Thank You for Contacting Us';
        $bodyAdminToUser = "Hello $name,\n\nThank you for your message. We have received your inquiry and will respond shortly.\n\nBest regards,\nAdmin Team";

        $url = env('API1') . '/system-monitoring/add-mail-queue-outside';

        $data = [
            'email_target' => $mailFrom,
            'subject' => $subjectAdminToUser,
            'email_body' => $bodyAdminToUser,
            'source' => 'To User',
            'user_id_target' => $employee->user->id,
        ];

        Log::info('Sending admin response email to user', ['data' => $data]);

        $ch = curl_init();

        // cURL configuration
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($data),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
        ]);

        $response = curl_exec($ch);
        Log::info('cURL response: ' . $response);

        if (curl_errno($ch)) {
            // Log cURL error
            Log::error('cURL error: ' . curl_error($ch));
            curl_close($ch);
            return response()->json(['error' => 'Failed to send email to user'], 500);
        }

        curl_close($ch);

        // Check if the response was successful
        if ($response === false) {
            Log::error('Failed to send admin response email to user');
            return response()->json(['error' => 'Failed to send email to user'], 500);
        }

        Log::info('Sent admin response email to user successfully');
        return response()->json(['message' => 'Emails sent successfully'], 200);
    }
}
