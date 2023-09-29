<?php

namespace App\Console\Commands;

set_time_limit(0);
ini_set('memory_limit', '2G');
use SAPNWRFC\Connection as SapConnection;
use SAPNWRFC\Exception as SapException;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Http;
use App\Models\SystemConfig;
use App\Http\Controllers\GlobalController;
 
class CheckSnUpdate extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'Sn:update-check';
 
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Check Sn Update';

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
            $token = $get_token_crm;

            // echo $token;
            // exit();

            require_once base_path().'/resources/config/CISHELP_PROD.php';
            $config = [
                    'ashost' => AHOST,
                    'sysnr'  => SYSNR,
                    'client' => CLIENT,
                    'user'   => USER,
                    'passwd' => PASSWORD,
                    'trace'  => SapConnection::TRACE_LEVEL_OFF,
                ];
            try {
                $options = [
                    'use_function_desc_cache' => false,
                ];
                $c = new SapConnection($config, $options);
                
                $error_log = "error_05";
                $f = $c->getFunction('RFC_READ_TABLE');
                
                $area_query = $f->invoke([
                    'QUERY_TABLE' => 'T001K',
                    'DELIMITER' => '|',
                    'OPTIONS' => [
                        [
                            "TEXT" => "BUKRS = '2000'"
                        ]
                    ],
                    'FIELDS' => [
                        [
                            "FIELDNAME" => "BWKEY",
                            "OFFSET" => "000004",
                            "LENGTH" => "000004",
                            "TYPE" => "C",
                            "FIELDTEXT" => "Valuation area"
                        ]
                    ],
                ]);

                $get_date_now = date('Ymd');
                // echo $get_date_now; exit();
                $array_data = array();
                $array_keys = array();
                $array_data[]["TEXT"] = "DATBI = '99991231' AND AEDAT = '$get_date_now'";
                // $array_data[]["TEXT"] = "DATBI = '99991231' AND ERDAT = ";
                $array_keys[] = "TEXT";
                
                $check_loop = "start";
                for ($i=0; $i < count($area_query['DATA']); $i++) { 
                    if ($area_query['DATA'][$i]['WA'] != '' && $area_query['DATA'][$i]['WA'] != null) {
                        if ($i == 0) {
                            $array_data[]['TEXT'] = "AND (IWERK = '".trim($area_query['DATA'][$i]['WA'])."'";
                            $array_keys[] = "TEXT";
                        } else {
                            if ($i == count($area_query['DATA'])-1) {
                                $array_data[]['TEXT'] = " OR IWERK = '".trim($area_query['DATA'][$i]['WA'])."')";
                                $array_keys[] = "TEXT";
                            } else {
                                $array_data[]['TEXT'] = " OR IWERK = '".trim($area_query['DATA'][$i]['WA'])."'";
                                $array_keys[] = "TEXT";
                            }
                        }
                    }
                }
                
                $object = array('OPTIONS' => $array_data);
                $check_obj = array(
                    'QUERY_TABLE' => 'V_EQUI',
                    'DELIMITER' => '|',
                    'OPTIONS' => $array_data,
                    'FIELDS' => [
                        [
                            "FIELDNAME" => "EQUNR",
                            "OFFSET" => "000004",
                            "LENGTH" => "000018",
                            "TYPE" => "C",
                            "FIELDTEXT" => "Equipment Number"
                        ],
                        [
                            "FIELDNAME" => "IWERK",
                            "OFFSET" => "002580",
                            "LENGTH" => "000004",
                            "TYPE" => "C",
                            "FIELDTEXT" => "Maintenance Planning Plant"
                        ],
                        [
                            "FIELDNAME" => "INVNR",
                            "OFFSET" => "000156",
                            "LENGTH" => "000025",
                            "TYPE" => "C",
                            "FIELDTEXT" => "Inventory number"
                        ],
                        [
                            "FIELDNAME" => "CHARGE",
                            "OFFSET" => "001098",
                            "LENGTH" => "000010",
                            "TYPE" => "C",
                            "FIELDTEXT" => "Batch Number"
                        ],
                        [
                            "FIELDNAME" => "MATNR",
                            "OFFSET" => "000966",
                            "LENGTH" => "000040",
                            "TYPE" => "C",
                            "FIELDTEXT" => "Material Number"
                        ],
                        [
                            "FIELDNAME" => "OBJNR",
                            "OFFSET" => "000768",
                            "LENGTH" => "000022",
                            "TYPE" => "C",
                            "FIELDTEXT" => "Object number"
                        ]
                    ]
                );
                
                $result_query = $f->invoke($check_obj);
                $data_send = array();
                $data_print = array();
                $g = $c->getFunction('BAPI_EQUI_GETSTATUS');
                for ($i=0; $i < count($result_query['DATA']); $i++) { 
                    $exp_detail = explode('|', $result_query['DATA'][$i]['WA']);
                    $equi_no = ltrim(trim($exp_detail[0]),'0');
                    $iwerk = trim($exp_detail[1]);
                    $invnr = trim($exp_detail[2]);
                    $charge = trim($exp_detail[3]);
                    $matnr = trim($exp_detail[4]);
                    $objnr = trim($exp_detail[5]);
                    
                    $result_query3 = $g->invoke(['EQUIPMENT' => $equi_no]);
                    $status_from_sap = $result_query3['SYSTEM_STATUS'][0]['TEXT'];

                    
                    /////////   proses get data sn CRM //////////////
                    $url_get_data = SystemConfig::where('id', '14')->first()->value;
                    $exp_url_get_data = explode("<equi_no>", $url_get_data);
                    $url_get_sn = $exp_url_get_data[0].$equi_no.$exp_url_get_data[1];
                    // $url_get_sn = "https://ptpatria.api.crm5.dynamics.com/api/data/v9.2/kre_serialnumbercomponents?\$select=kre_serialnumbercomponentid,kre_serialnumber,kre_serialnumberstatustext&\$filter=kre_serialnumber+eq+'ADR00137'";
                    
                    $ch = curl_init();
                    curl_setopt($ch, CURLOPT_URL, $url_get_sn);
                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                    curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                        'Content-Type: application/json',
                        'Authorization: Bearer '.$token
                    ));

                    $response2 = curl_exec($ch);
                    if(curl_errno($ch)){
                        echo 'cURL error: '. curl_error($ch);
                    }
                    // print_r($response2); exit();
                    
                    curl_close($ch);

                    if ($response2!== false) {
                        $decode = json_decode($response2);
                        // print_r($decode->value); exit();
                        if (count($decode->value) > 0) {
                            // $token = $decode->access_token;
                            $data_array = (array) $decode->value[0];
                            $giud_data_crm = $data_array['kre_serialnumbercomponentid'];
                            $status_from_crm = $data_array['kre_serialnumberstatustext'];
                            

                            if ($status_from_crm != $status_from_sap) {
                                // echo "edit -> ".$giud_data_crm." - ";
                                $data = array(
                                    'kre_serialnumberstatustext' => $status_from_sap
                                );
                                // print_r($data);
                                // exit();
                                $payload = json_encode($data);

                                $url_update_data = SystemConfig::where('id', '15')->first()->value;
                                $exp_url_update_data = explode("<giud_data_crm>", $url_get_data);
                                
                                $url_update_sn = $exp_url_update_data[0].$giud_data_crm.$exp_url_update_data[1];
                                
                                $ch = curl_init();
                                curl_setopt($ch, CURLOPT_URL, $url_update_sn);
                                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                                curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
                                curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
                                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                                curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                                    'Content-Type: application/json',
                                    'Authorization: Bearer '.$token
                                ));

                                $response3 = curl_exec($ch);
                                if(curl_errno($ch)){
                                    echo 'cURL error: '. curl_error($ch);
                                }
                                
                                curl_close($ch);
                                // echo $data_array['kre_serialnumber'].' ~ ';
                                // echo $data_array['kre_serialnumberstatustext'].' + ';
                                // echo $equi_no.'|'.$result_query3['SYSTEM_STATUS'][0]['TEXT'].'      ';
                                // exit();
                            }

                        } else {
                            $data = array(
                                'kre_serialnumber' => $equi_no,
                                'kre_planningplanttext' => $iwerk,
                                'kre_inventoryno' => $invnr,
                                'kre_batch' => $charge,
                                'kre_partnumber' => $matnr,
                                'kre_serialnumberstatustext' => $status_from_sap
                            );
                            // print_r($data);
                            // exit();
                            $payload = json_encode($data);

                            $url_create_sn = SystemConfig::where('id', '16')->first()->value;
                            // $url_update_sn = "https://ptpatria.api.crm5.dynamics.com/api/data/v9.2/kre_serialnumbercomponents";
                           
                            $ch = curl_init();
                            curl_setopt($ch, CURLOPT_URL, $url_create_sn);
                            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
                            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
                            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                            curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                                'Content-Type: application/json',
                                'Authorization: Bearer '.$token
                            ));

                            $response3 = curl_exec($ch);
                            if(curl_errno($ch)){
                                echo 'cURL error: '. curl_error($ch);
                            }
                            
                            curl_close($ch);
                        }
                    } else {
                        echo "Failed to get data";
                    }
                    //////////////////////////////////////////////////////

                }

                $c->close();

                // $data['result'] =  $data_print;
                // $data['message'] = 'Successfully processed!';
            } catch(SapException $ex) {
                
            }
        }
    }
}