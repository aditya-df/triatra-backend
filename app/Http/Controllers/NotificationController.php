<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Http\Request;
use Carbon\Carbon;
use App\Http\Models\User;
use App\Http\Models\Employee;
use App\Http\Models\EmailQueue;
use Kreait\Firebase\Factory;
use Kreait\Firebase\Messaging\CloudMessage;
use Illuminate\Support\Facades\Log;

class NotificationController extends Controller
{
    public function sendApprovalNotification(Request $request, $flowName)
    {
        $userId = 4345; 
        $findNrp = User::where('id', $userId)->first();
        
        if (!$findNrp) {
            return response()->json(['message' => 'User not found'], 404);
        }

        $bodyMail = $this->generateEmailBody($flowName, $findNrp);
        
        if (!$bodyMail) {
            return response()->json(['message' => 'Unknown flow name'], 400);
        }
        $currentDateTime = date('Y-m-d H:i:s');
        $trxData = (object) ['employee_id' => $userId]; 
        
        $findEmployee = Employee::where('nrp', $findNrp->username)->first();
        
        if (!$findEmployee) {
            return response()->json(['status' => 500, 'values' => 'No employee found!']);
        }
        
        $newMail = new EmailQueue; 
        $newMail->recipient_email = $findEmployee->office_email;
        $newMail->subject = 'Approval Request';
        $newMail->user_id_target = $findEmployee->id;
        $newMail->email_body_custom = $bodyMail;
        $newMail->action_from = 'notification';
        $newMail->status_send = false;
        $newMail->created_by = $userId; 
        $newMail->created_at = $currentDateTime;
        $newMail->updated_at = $currentDateTime;
        
        $newMail->save();
        
        $fcmToken = $findNrp->fcm_token;
        if ($fcmToken) {
            $response = $this->sendFCMNotification($fcmToken, $bodyMail);
            if (isset($response['success']) && $response['success'] > 0) {
                Log::info('FCM notification sent successfully: ' . json_encode($response));
            } else {
                Log::error('Failed to send FCM notification: ' . json_encode($response));
            }
        }
            
        // $emailRecipient = $findEmployee->office_email;
        // $subject = 'Approval Request';
        
        // Mail::send([], [], function ($message) use ($emailRecipient, $subject, $bodyMail) {
        //     $message->to($emailRecipient)
        //     ->subject($subject)
        //     ->setBody($bodyMail, 'text/html');  
        // });
        

        return response()->json(['message' => 'Notification sent successfully']);
    }

    private function generateEmailBody($flowName, $findNrp)
    {
        switch ($flowName) {
            case 'Presences':
                $formattedDate = Carbon::now()->isoFormat('D MMMM YYYY');
                return "
                 woooyy
                ";
            case 'E-SPB':
                return "
                  klik wooy
                ";
            case 'MTC TECHNICAL':
                return "
                 test broo
                ";
            case 'Overtimes':
                return null; 
            default:
                return null; 
        }
    }

    private function sendFCMNotification($token, $message)
    {
        try {
            $firebase = (new Factory)
                ->withServiceAccount(base_path('firebase_credentials.json')) 
                ->createMessaging();
            
            $notification = [
                'title' => 'Approval Request',
                'body' => strip_tags($message), 
            ];
    
            $cloudMessage = CloudMessage::withTarget('token', $token)
                ->withNotification($notification)
                ->withData([
                    'click_action' => 'FLUTTER_NOTIFICATION_CLICK',  
                    'link' => 'https://dikantor-mobile.triatra.co.id/'  
                ]);
    
            $response = $firebase->send($cloudMessage);
    
            return $response;
            
        } catch (\Exception $e) {
            Log::error('Notification Error: ' . $e->getMessage());
            return false;
        }
    }
    
    
}
