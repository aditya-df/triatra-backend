<?php

namespace App\Console\Commands;

set_time_limit(0);
ini_set('memory_limit', '2G');
use Illuminate\Console\Command;
use App\Models\SystemConfig;
use App\Models\CommandLog;
use App\Http\Models\Ticket;
use App\Http\Models\FormEntry;
use App\Http\Models\FormEntryValue;
use App\Http\Models\TicketUser;
use App\Http\Models\TicketStaff;
use App\Http\Controllers\GlobalController;
 
class ChangeDataTicketNumber extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'TicketNumber:data-change';
 
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Change Data Ticket Number';
    
    protected $globalController;

    public function __construct(GlobalController $globalController)
    {
        parent::__construct();

        // Your constructor logic here
        $this->globalController = $globalController;
    }
    /**
     * Execute the console command.
     */
    public function handle()
    {
        $command_log = new CommandLog;
        $command_log->created_by = 1;
        $command_log->command = 'TicketNumber:data-change';
        $command_log->save();
        
        $find_topic_id = SystemConfig::where("id", 38)->first();
        $find_form_id = SystemConfig::where("id", 39)->first();
        $find_field_id = SystemConfig::where("id", 40)->first();
        $explode = explode(',', $find_topic_id->value); 
        for ($i=0; $i < count($explode) ; $i++) { 
            // echo $explode[$i];exit();
            $find_tickets = Ticket::where('topic_id', $explode[$i])->where('number', 'LIKE', 'WEB-LGL%')->get();
            if(count($find_tickets) > 0){
                foreach ($find_tickets as $value) {
                    $numberBefore = $value->number;
                    $replace_ticket_number = str_replace('WEB-LGL', 'LTR/', $value->number);
                    $generate_new_number = '';
                    $generate_new_number .= $replace_ticket_number."/".date("m")."/";
                    $find_form_entry = FormEntry::where('object_id', $value->ticket_id)->where('form_id', $find_form_id->value)->first();
                    $find_form_entry_value = FormEntryValue::where('entry_id', $find_form_entry->id)->where('field_id', $find_field_id->value)->first();
                    $dept = json_decode($find_form_entry_value->value);
                    $key = array_keys((array)$dept)[0];
                    $generate_new_number .= $key."/".date("Y");
                    // echo $generate_new_number;exit();
                    $change_ticket_number = Ticket::where('ticket_id', $value->ticket_id)->update(['number' => $generate_new_number]); 
                    
                    //send notif mail
                    $find_user_email = TicketUser::where('user_id', $value->user_id)->first();
                    $find_staff_email = TicketStaff::where('staff_id', $value->staff_id)->first();
                    $url = env('API1').'/system-monitoring/email-emergency';
                    $subject = 'Ticket Number was Changed '.$numberBefore;
                    $email_body = "Dengan hormat,
                                  <br>
                                  <br>
                                  Berikut ini adalah No Ticket iServe yang sudah dirubah sesuai dengan format ".$generate_new_number." (ex: ".$numberBefore."):
                                  <br>
                                  <br>
                                  Terima kasih dan Salam Hormat,
                                  <br>
                                  <b>Dikantor</b>";
                    // echo $find_user_email->address;exit();
                    $email_list = array($find_user_email->address, $find_staff_email->email);

                    for ($i=0; $i < count($email_list); $i++) { 
                        // Create a cURL resource
                        $ch = curl_init();

                        $data = array(
                            'email_target' => $email_list[$i],
                            'subject' => $subject,
                            'email_body' => $email_body
                        );

                        // Set the cURL options
                        curl_setopt($ch, CURLOPT_URL, $url);
                        curl_setopt($ch, CURLOPT_POST, 1);
                        curl_setopt($ch, CURLOPT_POSTFIELDS, $data);

                        // Disable SSL certificate verification
                        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

                        // Execute the cURL request
                        $response = curl_exec($ch);

                        // Check for cURL errors
                        if (curl_errno($ch)) {
                            echo 'cURL error: ' . curl_error($ch);
                        }

                        // Close the cURL session
                        curl_close($ch);

                        // Handle the response as needed
                        echo $response."~";
                    }
                    //send notif mail

                    echo "Before: ".$numberBefore." -> After: ".$generate_new_number;exit(); 
                }
            }
        }
    }
}