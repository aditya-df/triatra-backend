<?php

namespace App\Console\Commands;

set_time_limit(0);
ini_set('memory_limit', '2G');
use SAPNWRFC\Connection as SapConnection;
use SAPNWRFC\Exception as SapException;
use Illuminate\Console\Command;
use App\Models\SystemConfig;
use App\Http\Controllers\GlobalController;
 
class SyncDataPartNumber extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'PartNumber:data-sync';
 
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sync Data Part Number';
    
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
        // include_once '../resources/user_sap/CISHELP_PROD.php'; //untuk production
        include_once '../resources/user_sap/IT_SUPPORT_QA.php'; //untuk development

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
        try {
            $c = new SapConnection($config, $options);
            $final_result = array();
            $f_mara = $c->getFunction('RFC_READ_TABLE');
            $today = date('Ymd');
            // $today = date('Ymd', strtotime('-1 day'));
            $result_mara = $f_mara->invoke([
                            'QUERY_TABLE' => 'MARA',
                            'DELIMITER' => '|',
                            'OPTIONS' => [
                                [
                                    "TEXT" => "ERSDA = '$today' AND"
                                ],
                                [
                                    "TEXT" => "(MTART = 'ZPRT' OR MTART = 'ZUNT' OR MTART = 'ZDCR' OR"
                                ],
                                [
                                    "TEXT" => "MTART = 'ZRCR' OR MTART = 'ZNCR')"

                                ]
                            ],
                            'FIELDS' => [
                                [
                                    "FIELDNAME" => "MATNR",
                                    "OFFSET" => "000004",
                                    "LENGTH" => "000040",
                                    "TYPE" => "C",
                                    "FIELDTEXT" => "MATERIAL NUMBER"
                                ],
                                [
                                    "FIELDNAME" => "MTART",
                                    "OFFSET" => "000130",
                                    "LENGTH" => "000004",
                                    "TYPE" => "C",
                                    "FIELDTEXT" => "MATERIAL TYPE"
                                ],
                                [
                                    "FIELDNAME" => "PRDHA",
                                    "OFFSET" => "000000",
                                    "LENGTH" => "000000",
                                    "TYPE" => "",
                                    "FIELDTEXT" => ""
                                ],
                                [
                                    "FIELDNAME" => "MSTAE",
                                    "OFFSET" => "000000",
                                    "LENGTH" => "000000",
                                    "TYPE" => "",
                                    "FIELDTEXT" => ""
                                ],
                                [
                                    "FIELDNAME" => "MATKL",
                                    "OFFSET" => "000137",
                                    "LENGTH" => "000009",
                                    "TYPE" => "C",
                                    "FIELDTEXT" => "MATERIAL GROUP"
                                ],
                                [
                                    "FIELDNAME" => "MEINS",
                                    "OFFSET" => "000188",
                                    "LENGTH" => "000003",
                                    "TYPE" => "C",
                                    "FIELDTEXT" => "BASE UNIT OF MEASURE"
                                ]
                            ]
                        ]);
            // print_r($result_mara);exit();
            if(count($result_mara['DATA']) != 0){
                for ($i=0; $i < count($result_mara['DATA']) ; $i++) { 
                    $row = explode('|', $result_mara['DATA'][$i]['WA']);
                    $pn = trim($row[0]);
                    $mat_type = trim($row[1]);
                    $prod_hie = trim($row[2]);
                    $mat_status = trim($row[3]);
                    $mat_group = trim($row[4]);
                    $uom = trim($row[5]);
                    
                    $f_makt = $c->getFunction('RFC_READ_TABLE');
                    $result_makt = $f_makt->invoke([
                                        'QUERY_TABLE' => 'MAKT',
                                        'DELIMITER' => '|',
                                        'OPTIONS' => [
                                            [
                                                "TEXT" => "MATNR = '$pn'"
                                            ]
                                        ],
                                        'FIELDS' => [
                                            [
                                                "FIELDNAME" => "MATNR",
                                                "OFFSET" => "000004",
                                                "LENGTH" => "000040",
                                                "TYPE" => "C",
                                                "FIELDTEXT" => "MATERIAL NUMBER"
                                            ],
                                            [
                                                "FIELDNAME" => "MAKTG",
                                                "OFFSET" => "000088",
                                                "LENGTH" => "000040",
                                                "TYPE" => "C",
                                                "FIELDTEXT" => "Material Description in Uppercase for Matchcodes"
                                            ]
                                        ]
                                    ]);

                    if (count($result_makt['DATA']) > 0) {
                        $sample = explode('|', $result_makt['DATA'][0]['WA']);
                        $pn_desc = trim($sample[1]);
                        $sales_type = '';
                        switch (true) {
                            case $mat_type == 'ZUNT':
                                $sales_type = '1';
                                break;
                            case $mat_type == 'ZPRT' || $mat_type == 'ZRAW':
                                $sales_type = '2';
                                break;
                            case $mat_type == 'ZDCR' || $mat_type == 'ZRCR' || $mat_type == 'ZNCR':
                                $sales_type = '4';
                                break;
                        }

                        $f_conv = $c->getFunction('ZCONVERSION_EXIT_CUNIT_OUTPUT');
                        $result_conv = $f_conv->invoke([
                                        'INPUT' => $uom,
                                        'LANGUAGE' => 'EN'
                                        ]);

                        $final_result[] = array(
                                            'pn_desc' => $pn_desc,
                                            'pn' => $pn,
                                            'sales_type' => $sales_type,
                                            'product_hierarchy' => $prod_hie,
                                            'mat_status' => $mat_status,
                                            'cost_price' => 1,
                                            'material_type' => $mat_type,
                                            'material_group' => $mat_group,
                                            'uom' => trim($result_conv['OUTPUT'])
                                        );
                    }
                }
                // print_r($final_result);exit();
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
                    for ($i=0; $i < count($final_result); $i++) { 
                        $data = array(
                                    "name" => $final_result[$i]['pn_desc'],
                                    "productnumber" => $final_result[$i]['pn'],
                                    "kre_salestype" => $final_result[$i]['sales_type'],
                                    "kre_hierarchycode" => $final_result[$i]['product_hierarchy'],
                                    "kre_sapstatus" => "1",
                                    "kre_costprice" => 1,
                                    "defaultuomscheduleid@odata.bind" => "/uomschedules(f5937dc5-94ad-4c8e-a96f-8e67298aa6ac)", //dev
                                    "defaultuomid@odata.bind" => "/uoms(b6bb7868-a8b2-e911-a84d-000d3a80e519)", //dev
                                    // "defaultuomscheduleid@odata.bind" => "/uomschedules(f244148e-b922-4f62-bc32-9f596ed41b94)", //prod
                                    // "defaultuomid@odata.bind" => "/uoms(7682d310-c1d2-e911-a812-000d3a82bec6)", //prod
                                    "kre_defaultuomtext" => $final_result[$i]['uom'],
                                    "kre_materialgrouptext" => $final_result[$i]['material_group'],
                                    "kre_materialtypetext" => $final_result[$i]['material_type']
                                );
                        // $url_create_product = "https://ptpatria.api.crm5.dynamics.com/api/data/v9.2/products"; //dev&prod
                        $url_create_product = SystemConfig::where('id', '17')->first()->value; //dev&prod
                        
                        $ch = curl_init();
                        $payload = json_encode($data);

                        curl_setopt($ch, CURLOPT_URL, $url_create_product);
                        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
                        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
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
                        
                        if (isset($decode2->error)) {
                            echo "Failed to send data (".$final_result[$i]['pn'].")~\r\n";
                            if(strpos($decode2->error->message, "conflicts") !== true){
                                print_r($decode2->error->message);
                            }
                        }else{
                            echo "Success (".$final_result[$i]['pn'].")~\r\n";
                        }
                    }
                } else {
                    // Handle the case where the cURL request failed
                    echo 'Failed to send the request (login).';exit();
                }
            }
        } catch(SapException $ex) {
            echo $ex->getMessage();exit();
        }
    }
}