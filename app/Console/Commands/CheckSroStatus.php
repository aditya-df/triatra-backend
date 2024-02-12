<?php

namespace App\Console\Commands;

set_time_limit(0);
ini_set('memory_limit', '2G');
use SAPNWRFC\Connection as SapConnection;
use SAPNWRFC\Exception as SapException;
use Illuminate\Console\Command;
use App\Models\SystemConfig;
use App\Http\Controllers\GlobalController;
 
class CheckSroStatus extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'Sro:status-check';
 
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Check Sro Status';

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
        $status_token = 'on_process';
        $limit_loop = 0;
        while ($status_token == 'on_process' && $limit_loop < 10) {
            $get_token_crm = $this->globalController->get_token_crm();
            if ($get_token_crm != 'failed get token') {
                $status_token = 'finish';
                // break;
            }
            $limit_loop++;
        }

        if ($status_token == 'finish') {
            // Do something with the response (e.g., display or process it)
            $token = $get_token_crm;
            // $url_get_sro = "https://ptpatria.api.crm5.dynamics.com/api/data/v9.2/opportunities?\$select=opportunityid,_kre_srostatus_value,kre_sronosap,kre_sro_status&\$count=true&\$filter=kre_sronosap+ne+null+and+_kre_srostatus_value+ne+2df30ee5-aa5e-ee11-be6f-6045bd55e414+and+kre_transactiontype+eq+3+and+(kre_servicetype+eq+3+or+kre_servicetype+eq+4)"; //dev&prod
            $url_get_sro = SystemConfig::where('id', '18')->first()->value; //dev&prod
            $ch = curl_init();

            curl_setopt($ch, CURLOPT_URL, $url_get_sro);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HTTPGET, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                'Content-type: application/json',
                'Authorization: Bearer '.$token
            ));

            $response2 = curl_exec($ch);
            if (curl_errno($ch)) {
                echo 'cURL error: ' . curl_error($ch);
            }

            curl_close($ch);
            $decode2 = json_decode($response2);
            
            if(isset($decode2->error)) {
                // Handle the case where the cURL request failed
                echo 'Failed to send the request (get sro list).\r\n';
                print_r($decode2->error);
                exit();
            }else {
                // print_r($decode2->value);exit();
                // include_once '../resources/user_sap/CISHELP_PROD.php'; //untuk production
                // include_once '../resources/user_sap/IT_SUPPORT_QA.php'; //untuk development
                $config = [
                            'ashost' => env('SAP_AHOST'),
                            'sysnr'  => env('SAP_SYSNR'),
                            'client' => env('SAP_CLIENT'),
                            'user'   => env('SAP_USER'),
                            'passwd' => env('SAP_PASSWORD'),
                            'trace'  => SapConnection::TRACE_LEVEL_OFF,
                            // 'saprouter' => env('SAP_SAPROUTER'),
                        ];
                $options = [
                                'use_function_desc_cache' => false,
                            ];
                $text = "";
                for ($i=0; $i < count($decode2->value); $i++) { 
                    if($decode2->value[$i]->kre_sronosap != null && $decode2->value[$i]->kre_sro_status != null){
                        $text .= $decode2->value[$i]->kre_sronosap.'~'.$decode2->value[$i]->kre_sro_status;
                        try {
                            $c = new SapConnection($config, $options);

                            $f = $c->getFunction('BAPI_ALM_ORDER_GET_DETAIL');
                            $result = $f->invoke([
                                'NUMBER' => str_pad($decode2->value[$i]->kre_sronosap,12,"0",STR_PAD_LEFT)
                            ]);

                            $service_order_status = $result['ES_HEADER']['SYS_STATUS'];
                            $c->close();
                            
                            if($service_order_status != null && $service_order_status != '' && (strpos($service_order_status, "CRTD") !== false || strpos($service_order_status, "REL") !== false || strpos($service_order_status, "TECO") !== false || strpos($service_order_status, "PTBL") !== false)){
                                if(strpos($service_order_status, "CRTD") !== false) {
                                    $status = "CRTD";
                                }

                                if(strpos($service_order_status, "REL") !== false) {
                                    $status = "REL";
                                }

                                if(strpos($service_order_status, "TECO") !== false) {
                                    $status = "TECO";
                                }

                                if(strpos($service_order_status, "PTBL") !== false) {
                                    $status = "PTBL";
                                }
                            
                                $data = array(
                                            'kre_sronosap' => $decode2->value[$i]->kre_sronosap,
                                            'kre_sro_status' => $status
                                        );
                                // $url_update_sro  = "https://ptpatria.api.crm5.dynamics.com/api/data/v9.2/opportunities(".$decode2->value[$i]->opportunityid.")"; //dev&prod
                                $url_update_sro_before  = SystemConfig::where('id', '19')->first()->value; //dev&prod
                                $url_update_sro = str_replace("<guid_data_crm>", $decode2->value[$i]->opportunityid, $url_update_sro_before);
                                $ch = curl_init();
                                $payload = json_encode($data);

                                curl_setopt($ch, CURLOPT_URL, $url_update_sro);
                                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
                                curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
                                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                                curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                                    'Content-type: application/json',
                                    'Authorization: Bearer '.$token
                                ));

                                $response3 = curl_exec($ch);
                                if (curl_errno($ch)) {
                                    echo 'cURL error: ' . curl_error($ch);
                                }

                                curl_close($ch);
                                $decode3 = json_decode($response3);

                                if (isset($decode3->error)) {
                                    // Handle the case where the cURL request failed
                                    echo "Failed to send the request (Update SRO Status ".$decode2->value[$i]->kre_sronosap.").\r\n";
                                    print_r($decode3->error);
                                    exit();
                                }else{
                                    $text .= "~".$status."\r\n";
                                }
                            }
                        } catch(SapException $ex) {
                            echo $ex->getMessage();exit();
                        }
                    }
                }
                echo $text;
            }
        } else {
            // Handle the case where the cURL request failed
            echo 'Failed to send the request (login).';exit();
        }
    }
}