<?php
namespace App\Http\Controllers\itReport;

set_time_limit(0);
ini_set('memory_limit', '2G');


use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Laravel\Lumen\Routing\Controller as BaseController;
use Illuminate\Http\Request;
use App\Http\Middleware\VerifyTokenMiddleware;
use App\Http\Models\UTSite;
use App\Http\Models\Employee;
use App\Http\Models\OrganizationAssignment;
use App\Http\Models\SystemConfig;
use App\Http\Models\User;
use App\Http\Models\WorkLocation;
use App\Http\Models\Access;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;
use SAPNWRFC\Connection as SapConnection;
use SAPNWRFC\Exception as SapException;

class OrderNumberSyncsController extends BaseController
{
    public function getData(Request $request) {
        $error_log = "error:configuration SAP";
        $config = [
            'ashost' => env('SAP_AHOST'),
            'sysnr'  => env('SAP_SYSNR'),
            'client' => env('SAP_CLIENT'),
            'user'   => env('SAP_USER'),
            'passwd' => env('SAP_PASSWORD'),
            'trace'  => SapConnection::TRACE_LEVEL_OFF,
            // 'saprouter' => env('SAP_SAPROUTER'),
        ];

        $error_log = "error:create connection SAP";

        $options = [
            'use_function_desc_cache' => false,
        ];
        $c = new SapConnection($config, $options);

        $f = $c->getFunction('ZUTRFM_PP001');
        $result_query = $f->invoke(
            [
                'ORDER_TYPE_RANGE' => [
                                    // [
                                    //     "SIGN" => "I",
                                    //     "OPTION" => "EQ",
                                    //     "LOW" => "Z001" //71
                                    // ],
                                    // [
                                    //     "SIGN" => "I",
                                    //     "OPTION" => "EQ",
                                    //     "LOW" => "Z002" //72
                                    // ],
                                    [
                                        "SIGN" => "I",
                                        "OPTION" => "EQ",
                                        "LOW" => "ZM01"
                                    ],
                                    [
                                        "SIGN" => "I",
                                        "OPTION" => "EQ",
                                        "LOW" => "ZM02"
                                    ],
                ],
                'ORDER_HEAD' => [
                                    [
                                        "WERKS" => "9001"
                                    ]
                ]
            ]
        );
        // echo "cek"; exit();
        return $result_query;
        // try{
        //     return response()->json(['status' => 200, 'values' => $result_query, 'message' => 'Successfully processed!']);

        // } catch(SapException $ex) {
        //     // $result = 'Exception: ' . $ex->getMessage() . PHP_EOL;
        //     // $data['result'] = $error_log;
        //     return $ex->getMessage();
        // }
    }
}
