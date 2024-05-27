<?php

namespace App\Console\Commands;

set_time_limit(0);
ini_set('memory_limit', '2G');
use SAPNWRFC\Connection as SapConnection;
use SAPNWRFC\Exception as SapException;
use Illuminate\Console\Command;
use App\Models\SystemConfig;
use App\Models\CommandLog;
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
        $command_log = new CommandLog;
        $command_log->created_by = 1;
        $command_log->command = 'Sro:status-check';
        $command_log->save();
        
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

            //get sro status list
            $url_get_sro_status = SystemConfig::where('id', '41')->first()->value; //dev&prod
            $ch = curl_init();

            curl_setopt($ch, CURLOPT_URL, $url_get_sro_status);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HTTPGET, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                'Content-type: application/json',
                'Authorization: Bearer '.$token
            ));

            $response = curl_exec($ch);
            if (curl_errno($ch)) {
                echo 'cURL error: ' . curl_error($ch);
            }

            curl_close($ch);
            $decode = json_decode($response);
            
            if(isset($decode->error)) {
                // Handle the case where the cURL request failed
                echo "Failed to send the request (get sro status list)"."\r\n";
                print_r($decode->error);
                exit();
            }else {
                // print_r($decode);exit();
                $sro_status = array();
                $i = 0; 
                foreach ($decode->value as $key => $value) {
                    $sro_status[$i]['code'] = $value->kre_code;
                    $sro_status[$i]['id'] = $value->kre_servicesorderstatusid;
                    $i++;
                }
                echo "get sro status"."\r\n";
            }
            //get sro status list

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
                echo "Failed to send the request (get sro list - Oppty)"."\r\n";
                print_r($decode2->error);
                exit();
            }else {
                // print_r($decode2->value);exit();
                echo "get sro list from oppty"."\r\n";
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
                    if($decode2->value[$i]->kre_sronosap != null && $decode2->value[$i]->kre_sro_status != "PTBL"){
                        $text .= $decode2->value[$i]->kre_sronosap.'~'.$decode2->value[$i]->kre_sro_status."\r\n";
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
                                $url_update_sro_before = SystemConfig::where('id', '19')->first()->value; //dev&prod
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
                                    echo "Failed to send the request (Update SRO Status - Oppty)".$decode2->value[$i]->kre_sronosap.").\r\n";
                                    print_r($decode3->error);
                                    exit();
                                }else{
                                    echo "update sro status by oppty success ".$decode2->value[$i]->kre_sronosap."\r\n";
                                    $opportunityid = $decode2->value[$i]->opportunityid;
                                    
                                    //search quote by oppty
                                    $url_get_quote_before = SystemConfig::where('id', '42')->first()->value; //dev&prod
                                    $url_get_quote = str_replace("<guid_data_crm>", $opportunityid, $url_get_quote_before);
                                    
                                    $ch = curl_init();

                                    curl_setopt($ch, CURLOPT_URL, $url_get_quote);
                                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                                    curl_setopt($ch, CURLOPT_HTTPGET, true);
                                    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                                    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                                        'Content-type: application/json',
                                        'Authorization: Bearer '.$token
                                    ));

                                    $response4 = curl_exec($ch);
                                    if (curl_errno($ch)) {
                                        echo 'cURL error: ' . curl_error($ch);
                                    }

                                    curl_close($ch);
                                    $decode4 = json_decode($response4);
                                    
                                    if(isset($decode4->error)) {
                                        // Handle the case where the cURL request failed
                                        echo 'Failed to send the request (get sro list - Quote).\r\n';
                                        print_r($decode4->error);
                                        exit();
                                    }else {
                                        // print_r($decode4->value[0]->quoteid);exit();
                                        if(!$decode4->value){
                                            continue;
                                        }
                                        if(count($decode4->value) > 1){
                                            $latest = count($decode4->value) - 1;
                                        }else{
                                            $latest = 0;
                                        }
                                        echo "search quote by oppty success ".$decode4->value[$latest]->statuscode." ".$decode2->value[$i]->kre_sronosap."\r\n";
                                        //update sro status quote
                                        $url_update_sro_before = SystemConfig::where('id', '43')->first()->value; //dev&prod
                                        $url_update_sro = str_replace("<guid_data_crm>", $decode4->value[$latest]->quoteid, $url_update_sro_before);
                                        $ch = curl_init();
                                        for ($j=0; $j < count($sro_status); $j++) { 
                                            if($sro_status[$j]['code'] == $status){
                                                $status_id = $sro_status[$j]['id'];
                                                break;
                                            }
                                        }
                                        $data = array(
                                            'kre_sronosap' => $decode2->value[$i]->kre_sronosap,
                                            'kre_srostatus@odata.bind' => "/kre_servicesorderstatuses(".$status_id.")"
                                        );

                                        $payload = json_encode($data);
                                        // print_r($payload);exit();

                                        curl_setopt($ch, CURLOPT_URL, $url_update_sro);
                                        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                                        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
                                        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
                                        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                                        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                                            'Content-type: application/json',
                                            'Authorization: Bearer '.$token
                                        ));

                                        $response5 = curl_exec($ch);
                                        if (curl_errno($ch)) {
                                            echo 'cURL error: ' . curl_error($ch);
                                        }

                                        curl_close($ch);
                                        $decode5 = json_decode($response5);

                                        if (isset($decode5->error)) {
                                            // Handle the case where the cURL request failed
                                            echo "Failed to send the request (Update SRO Status Quote ".$decode2->value[$i]->kre_sronosap.").\r\n";
                                            print_r($decode5->error);
                                            exit();
                                        }else{
                                            echo "update sro status by quote success ".$decode2->value[$i]->kre_sronosap."\r\n";
                                        
                                            $quoteid = $decode4->value[$latest]->quoteid;
                                            // kre_purchaseorder
                                            //search po by quote
                                            $url_get_po_before = SystemConfig::where('id', '44')->first()->value; //dev&prod
                                            $url_get_po = str_replace("<guid_data_crm>", $quoteid, $url_get_po_before);
                                            
                                            $ch = curl_init();

                                            curl_setopt($ch, CURLOPT_URL, $url_get_po);
                                            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                                            curl_setopt($ch, CURLOPT_HTTPGET, true);
                                            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                                            curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                                                'Content-type: application/json',
                                                'Authorization: Bearer '.$token
                                            ));

                                            $response6 = curl_exec($ch);
                                            if (curl_errno($ch)) {
                                                echo 'cURL error: ' . curl_error($ch);
                                            }

                                            curl_close($ch);
                                            $decode6 = json_decode($response6);
                                            
                                            if(isset($decode6->error)) {
                                                // Handle the case where the cURL request failed
                                                echo 'Failed to send the request (get sro list - PO).\r\n';
                                                print_r($decode6->error);
                                                exit();
                                            }else {
                                                if(!$decode6->value){
                                                    continue;
                                                }

                                                echo "search po by quote success ".$decode2->value[$i]->kre_sronosap."\r\n";
                                                // print_r($decode6->value);exit();
                                                //update sro status po

                                                $url_update_sro_before  = SystemConfig::where('id', '45')->first()->value; //dev&prod
                                                $url_update_sro = str_replace("<guid_data_crm>", $decode6->value[0]->kre_purchaseorderid, $url_update_sro_before);
                                                $ch = curl_init();
                                                for ($j=0; $j < count($sro_status); $j++) { 
                                                    if($sro_status[$i]['code'] == $status){
                                                        $status_id = $sro_status[$j]['id'];
                                                        break;
                                                    }
                                                }
                                                $data = array(
                                                    'kre_sronosap' => $decode2->value[$i]->kre_sronosap,
                                                    'kre_srostatus@odata.bind' => "/kre_servicesorderstatuses(".$status_id.")"
                                                );

                                                $payload = json_encode($data);
                                                // print_r($payload);exit();

                                                curl_setopt($ch, CURLOPT_URL, $url_update_sro);
                                                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                                                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
                                                curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
                                                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                                                curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                                                    'Content-type: application/json',
                                                    'Authorization: Bearer '.$token
                                                ));

                                                $response7 = curl_exec($ch);
                                                if (curl_errno($ch)) {
                                                    echo 'cURL error: ' . curl_error($ch);
                                                }

                                                curl_close($ch);
                                                $decode7 = json_decode($response7);

                                                if (isset($decode7->error)) {
                                                    // Handle the case where the cURL request failed
                                                    echo "Failed to send the request (Update SRO Status PO ".$decode2->value[$i]->kre_sronosap.").\r\n";
                                                    print_r($decode7->error);
                                                    exit();
                                                }else{
                                                    echo "update sro status by po success ".$decode2->value[$i]->kre_sronosap."\r\n";
                                                }
                                                //update sro status po
                                            }
                                            //search po by quote
                                        }
                                        //update sro status quote
                                    }
                                    //search quote by oppty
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