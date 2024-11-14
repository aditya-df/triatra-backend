<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Http\Models\EmailQueue;
use App\Http\Models\Employee;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\bcrypt;
use Illuminate\Support\Str;


class MailController extends Controller
{
    public function sendEmailForWebTriatra(Request $request)
    {
        Log::info('Received request to send email to admin from user', ['data' => $request->all()]);
        $parameter = $request->only(['mail_to', 'mail_from', 'cc_email', 'bcc_email', 'subject', 'name', 'phone', 'body']);

        // Retrieve parameters
        $mailTo = $parameter["mail_to"];
        $mailFrom = $parameter["mail_from"];
        $subject = $parameter["subject"];
        $name = $parameter["name"];
        $phone = $parameter["phone"];
        $body = $parameter["body"];
        $cc_email = $parameter["cc_email"];
        $bcc_email = $parameter["bcc_email"];

        // Find the first existing employee by ascending ID
        $employee = Employee::orderBy('id', 'desc')->first();

        if (!$employee) {
            Log::error('Failed to find any employee in the database');
            return response()->json(['error' => 'Employee not found'], 404);
        }


        // User to Admin Email
        $userToAdminEmail = new EmailQueue();
        $userToAdminEmail->recipient_email = $mailTo;
        $userToAdminEmail->cc_email = $cc_email;
        $userToAdminEmail->bcc_email = $bcc_email;
        $userToAdminEmail->subject = $subject;
        $userToAdminEmail->email_type = 'triatra';
        $userToAdminEmail->user_id_target = $employee->user->id;
        $userToAdminEmail->email_body_custom = $body;
        $userToAdminEmail->action_from = 'user_to_admin';
        $userToAdminEmail->email_from = $mailFrom;
        $userToAdminEmail->created_by = $employee->user->id;
        $userToAdminEmail->status_send = false;
        $userToAdminEmail->save();

        Log::info('Saved email queue for user to admin', ['data' => $userToAdminEmail->toArray()]);
        // Sending admin's response to the user
        $subjectAdminToUser = 'Thank You for Contacting Us';
        $bodyAdminToUser = "
                        <div style=\"font-family: Arial, sans-serif; color: #333; line-height: 1.6;\">
                            <p>Dear $name,</p>
                            <p>Thank you for your message. We have received your prompt and will respond shortly.</p>
                            <p>Regards,<br>
                            <strong>PT Triatra Sinergia Pratama</strong></p>
                        </div>
        ";

        $url = env('API1') . '/system-monitoring/add-mail-queue-outside';

        $data = [
            'email_target' => $mailFrom,
            'cc_email' => $cc_email,
            'bcc_email' => $bcc_email,
            'subject' => $subjectAdminToUser,
            'email_body' => $bodyAdminToUser,
            'source' => 'To User',
            'user_id_target' => $employee->user->id,
            'email_type' => 'triatra',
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
        return response()->json(['message' => 'Email sent successfully'], 200);
    }


    public function SendForgotPassword(Request $request)
    {

        $mailTo = $request->input('mail_to');
        $subject = $request->input('subject');
        $body = $request->input('body');
        $link = $request->input('link');

         // Find the first existing employee by ascending ID
         $employee = Employee::orderBy('id', 'desc')->first();

         if (!$employee) {
             Log::error('Failed to find any employee in the database');
             return response()->json(['error' => 'Employee not found'], 404);
         }

        // Tautan reset password
        // $linkReset = url('/api2/reset-password?mail_to=' . urlencode($mailTo));
        // Kirim email
        $emailQueue = new EmailQueue();
        $emailQueue->recipient_email = $mailTo;
        $emailQueue->subject = $subject;
        $emailQueue->email_type = 'triatra';
        $emailQueue->user_id_target = $employee->user->id;
        $emailQueue->email_body_custom = "
                <div style='font-family: Arial, sans-serif; max-width: 600px; margin: auto; background-color: #FFFFFF; border-radius: 8px;'>
                        <div style='text-align: center;'>
                            <p style='color: #666;'>There was a request to reset your password!</p>
                        </div>
                        <div style='text-align: center; margin: 20px 0;'>
                            <a href=\"$link\" style='display: inline-block; padding: 10px 20px; background-color: #E50000; color: #fff; font-size: 16px; text-decoration: none; '>
                                Reset Your Password
                            </a>
                        </div>
                        $body
                    </div>
                ";
        $emailQueue->action_from = 'forgot_password';
        $emailQueue->status_send = false;
        $emailQueue->created_by = $employee->user->id;
        $emailQueue->save();


        return response()->json(['message' => 'Reset password email sent successfully']);
    }

    public function ResetPassword(Request $request)
    {   
        
        $mailTo = $request->input('mail_to');
        $subject = $request->input('subject');
        $body = $request->input('body');
        $newPassword = $request->input('newPassword');

        // Find the first existing employee by ascending ID
        $employee = Employee::orderBy('id', 'desc')->first();

        if (!$employee) {
            Log::error('Failed to find any employee in the database');
            return response()->json(['error' => 'Employee not found'], 404);
        }

        
        $emailQueue = new EmailQueue();
        $emailQueue->recipient_email = $mailTo;
        $emailQueue->subject = $subject;
        $emailQueue->email_type = 'triatra';
        $emailQueue->user_id_target = $employee->user->id;
        $emailQueue->email_body_custom = "       
                <div style='font-family: Arial, sans-serif; max-width: 600px; margin: auto; background-color: #FFFFFF; border-radius: 8px;'>
                    <div style='text-align: center;'>
                        <p style='color: #666;'>Looks like you’re resetting your password. Use this code to get it done:</p>
                    </div>
                    <div style='text-align: center; margin: 20px 0;'>
                        <div style='font-family: Poppins, Arial;  font-weight: 700; display: inline-block; padding: 10px 20px; background-color: #DDDDDD; color: #444444; text-decoration: none; font-size: 16px;'>
                            $newPassword
                        </div>
                    </div>
                    $body
                </div>";
        $emailQueue->action_from = "reset_password";
        $emailQueue->status_send = false;
        $emailQueue->created_by = $employee->user->id;
        $emailQueue->save();

        return response()->json(['message' => 'New password email sent successfully']);
    }

}
