<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Kreait\Firebase\Factory;

class NotificationController extends Controller
{
    public function sendPushNotification(Request $request)
    {
        // $userId ='2' $request->attributes->get('userAuth');
        $userId = '4352';

        $findEmployee = User::find($userId);

        return $userId; 
        
        if (!$findEmployee) {
            return response()->json(['message' => 'User not found'], 404);
        }

        $formattedDate = \Carbon\Carbon::now()->isoFormat('D MMMM YYYY');

        $bodyMail = "
            <div style='margin: 20px'>
                Dengan hormat,
                <br>
                <br>
                <b>{$findEmployee->nrp} - {$findEmployee->full_name}</b> telah mengajukan permintaan persetujuan presensi backdate 
                untuk tanggal $formattedDate pada jenjang ke {$request->input('levelProcess')}, 
                Mohon segera melakukan proses pengecekkan.
                <br>
                <br>
                Terima kasih dan Salam Hormat,
                <br>
            </div>
        ";

        Mail::raw($bodyMail, function ($message) use ($findEmployee) {
            $message->to($findEmployee->email)
                    ->subject('Approval Presence Backdate')
                    ->setContentType('text/html');
        });

        $fcmToken = $findEmployee->fcm_token;

        $this->sendNotification($fcmToken, $bodyMail);

        return response()->json(['message' => 'Notification sent successfully']);
    }

    private function sendNotification($token, $message)
    {
        $firebase = (new Factory)->withServiceAccount(config('firebase.key'));
        $messaging = $firebase->createMessaging();

        $notification = [
            'title' => 'Notifikasi Persetujuan',
            'body' => strip_tags($message),
        ];

        $message = CloudMessage::withTarget('token', $token)
            ->withNotification($notification)
            ->withData(['key' => 'value']); 
        try {
            $messaging->send($message);
        } catch (\Exception $e) {
            \Log::error('FCM Notification Error: ' . $e->getMessage());
        }
    }
}
