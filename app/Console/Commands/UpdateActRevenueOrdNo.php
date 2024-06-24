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
use App\Models\CommandLog;
use App\Http\Models\OrderNumber;
use App\Http\Controllers\GlobalController;
 
class UpdateActRevenueOrdNo extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'OrderNumber:update-act-rev';
 
    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Update Actual Revenue Order Number Teco';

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
        $command_log->command = 'OrderNumber:update-act-rev';
        $command_log->save();
        
            $config = [
                    'ashost' => env('SAP_AHOST'),
                    'sysnr'  => env('SAP_SYSNR'),
                    'client' => env('SAP_CLIENT'),
                    'user'   => env('SAP_USER'),
                    'passwd' => env('SAP_PASSWORD'),
                    'trace'  => SapConnection::TRACE_LEVEL_OFF,
                ];
            // try {
                $options = [
                    'use_function_desc_cache' => false,
                ];
                $c = new SapConnection($config, $options);
                
                $error_log = "error_05";
                $f = $c->getFunction('RFC_READ_TABLE');
                
                $array_data = array();
                $array_data[]["TEXT"] = "KSTAR = '4100000004'";

                $get_order_number = OrderNumber::select('object_number')
                                               ->where('status', '=', 'TECO')
                                               ->where('actual_revenue', '=', null)
                                               ->get();
                
                foreach ($get_order_number as $order_number) {
                    if (count($array_data) == 1) {
                        $array_data[]['TEXT'] = "AND (OBJNR = '".$order_number->object_number."'";
                    } else {
                        $array_data[]['TEXT'] = " OR OBJNR = '".$order_number->object_number."'";
                    }
                        
                }

                $array_data[]["TEXT"] = ")";

                // print_r($array_data);
                // exit();

                // KSTAR
                
                $object = array('OPTIONS' => $array_data);
                $check_obj = array(
                    'QUERY_TABLE' => 'COEP',
                    'DELIMITER' => '|',
                    'OPTIONS' => $array_data,
                    'FIELDS' => [
                        [
                            "FIELDNAME" => "OBJNR",
                            "OFFSET" => "000154",
                            "LENGTH" => "000022",
                            "TYPE" => "C",
                            "FIELDTEXT" => "Object number"
                        ],
                        [
                            "FIELDNAME" => "WTGBTR",
                            "OFFSET" => "000046",
                            "LENGTH" => "000023",
                            "TYPE" => "P",
                            "FIELDTEXT" => "Total Value in Transaction Currency"
                        ]
                    ]
                );
                
                $result_query = $f->invoke($check_obj);
                $c->close();

                $array_result = $result_query['DATA'];
                $data = array();
                for ($i=0; $i < count($array_result); $i++) { 
                    $exp_result = explode('|', $array_result[$i]['WA']);
                    $data[] = array(
                        'object_number' => trim($exp_result[0]),
                        'revenue' => floatval($exp_result[1])*100
                    );
                }

                $revenueSums = [];

                foreach ($data as $item) {
                    $objectNumber = $item['object_number'];
                    $revenue = $item['revenue'];

                    if (isset($revenueSums[$objectNumber])) {
                        $revenueSums[$objectNumber] += $revenue;
                    } else {
                        $revenueSums[$objectNumber] = $revenue;
                    }
                }

                // Convert the result back to the desired array format
                $result = [];
                foreach ($revenueSums as $objectNumber => $totalRevenue) {
                    $result[] = [
                        'object_number' => $objectNumber,
                        'revenue' => $totalRevenue
                    ];

                    $getIdOrderNumber = OrderNumber::select('id')->where('object_number', '=', $objectNumber)->first();
                    $update_order_number = OrderNumber::find($getIdOrderNumber->id);
                    $update_order_number->actual_revenue = intval($totalRevenue);
                    $update_order_number->save();
                }

                print_r($result);
                echo count($get_order_number);
                // $data['result'] =  $data_print;
                // $data['message'] = 'Successfully processed!';
            // } catch(SapException $ex) {
            //     echo $ex;
            // }
        
    }
}