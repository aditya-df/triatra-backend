<?php

namespace App\Console\Commands;

set_time_limit(0);
ini_set('memory_limit', '2G');
use SAPNWRFC\Connection as SapConnection;
use SAPNWRFC\Exception as SapException;
use Illuminate\Console\Command;
 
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
 
    /**
     * Execute the console command.
     */
    public function handle()
    {
        $url = "https://login.microsoftonline.com/d020a731-a81e-4c38-a17d-2e07f7647cd9/oauth2/v2.0/token";
        $data = array(
                    'grant_type' => 'client_credentials',
                    'client_id' => '95418c5a-2089-4ee4-90f0-9b56c61a0ed1', //dev&prod
                    'client_secret' => 'vvN8Q~agVWLvVA6NGW~hwFT3z4w~HUS-h9faOaP4', //dev&prod
                    'scope' => 'https://ptpatria.crm5.dynamics.com/.default' //dev&prod
                );
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
            'Content-Type: application/x-www-form-urlencoded'
        ));
        $response = curl_exec($ch);
        if (curl_errno($ch)) {
            echo 'cURL error: ' . curl_error($ch);
        }

        curl_close($ch);

        // Handle the response
        $decode = json_decode($response);
        if (isset($decode->access_token)) {
            // Do something with the response (e.g., display or process it)
            $token = $decode->access_token;
            $url_get_sro = "https://ptpatria.api.crm5.dynamics.com/api/data/v9.2/opportunities?\$select=opportunityid,_kre_srostatus_value,kre_sronosap,kre_sro_status&\$count=true&\$filter=kre_transactiontype+eq+3+and+(kre_servicetype+eq+3+or+kre_servicetype+eq+4)"; //dev&prod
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
                require_once base_path().'/resources/config/IT_SUPPORT_QA.php'; //jgn lupa diganti ke prod
                $config = [
                            'ashost' => AHOST,
                            'sysnr'  => SYSNR,
                            'client' => CLIENT,
                            'user'   => USER,
                            'passwd' => PASSWORD,
                            'trace'  => SapConnection::TRACE_LEVEL_OFF,
                            'saprouter' => SAPROUTER,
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
                                $url_update_sro  = "https://ptpatria.api.crm5.dynamics.com/api/data/v9.2/opportunities(".$decode2->value[$i]->opportunityid.")"; //dev&prod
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