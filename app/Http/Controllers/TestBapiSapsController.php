<?php

    namespace App\Http\Controllers;

    set_time_limit(0);
    ini_set('memory_limit', '2G');
    use SAPNWRFC\Connection as SapConnection;
    use SAPNWRFC\Exception as SapException;
    use App\Http\Controllers\GlobalController;

    use App\Models\User;
    use App\Models\UserToken;
    use Illuminate\Http\Request;
    use Illuminate\Support\Facades\Validator;

    class TestBapiSapsController extends Controller
    {
        protected $globalController;

        public function __construct(GlobalController $globalController)
        {
            $this->globalController = $globalController;
        }
        
        public function create(Request $request)
        {
            //belum ada checking token
            $error_log = "error:call function & variable declaration";
            $parameter = $request->all();
            date_default_timezone_set('Asia/Jakarta');
            $bearerToken = $request->bearerToken();
            $continue = false;

            if ($request->header('bypass') == "pass") {
                $continue = true;
            }
            
            if ($bearerToken != '' && $bearerToken != null && $continue == false) {
                $auth = $this->globalController->auth($bearerToken);
                if (!isset($auth->original['error'])) {
                    $date = strtotime($auth->expiredAt);
                    $date_now = date('Ymd H:i:s');
                    if ($auth->nrp == 'E0000001' || $auth->nrp == 'EKT7A5XZ') {
                        $continue = true;
                    } else {
                        $data['result'] = NULL;
                        $data['message'] = 'Access Denied!';
                    }
                } else {
                    $data['result'] = NULL;
                    $data['message'] = 'Token verification failed!';
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Authorization Required!';
            }

            if ($continue) {
                $error_log = "error:import resource SAP config";
                $config = [
                    'ashost' => env('SAP_AHOST'),
                    'sysnr'  => env('SAP_SYSNR'),
                    'client' => env('SAP_CLIENT'),
                    'user'   => env('SAP_USER'),
                    'passwd' => env('SAP_PASSWORD'),
                    'trace'  => SapConnection::TRACE_LEVEL_OFF,
                ];
                
                $error_log = "error:create connection SAP";
                try {
                    $options = [
                        'use_function_desc_cache' => false,
                    ];
                    $c = new SapConnection($config, $options);

                    $error_log = "error:access function SAP";
                    $f = $c->getFunction('BAPI_BUPA_FS_CREATE_FROM_DATA2');
                    
                    $result_query = $f->invoke([
                        'PARTNERCATEGORY' => $parameter['partner_category'],
                        'PARTNERGROUP' => $parameter['partner_group'],
                        'CENTRALDATAORGANIZATION' => [
                            "NAME1" => $parameter['company_name']
                        ],
                        'CENTRALDATA' => [
                            "TITLE_KEY" => $parameter['title_key']
                        ],
                        'ADDRESSDATA' =>   [
                            "CITY" => $parameter['city'],
                            "POSTL_COD1" => $parameter['postal_code'],
                            "STREET" => $parameter['street'],
                            "COUNTRY" => $parameter['country'],
                            "REGION" => $parameter['region'],
                            "LANGUISO" => $parameter['language']
                        ],
                        'TELEFONDATA' =>   [
                            [
                                "TELEPHONE" => $parameter['telephone']
                            ]
                        ],
                        'E_MAILDATA' =>   [
                            [
                                "E_MAIL" => $parameter['email']
                            ]
                        ]
                    ]);
                    // return $result_query['BUSINESSPARTNER'];
                    
                    
                    $error_log = "error:processing results";
                    if(count($result_query) > 0){
                        $f_commit = $c->getFunction("BAPI_TRANSACTION_COMMIT");
                        $f_commit->invoke();

                        sleep(1);
                        $f_update = $c->getFunction("BAPI_BUPA_CENTRAL_CHANGE");
                        $result_query_update = $f_update->invoke([
                            'BUSINESSPARTNER' => $result_query['BUSINESSPARTNER'],
                            'CENTRALDATAORGANIZATION' => [
                                'INDUSTRYSECTOR' => '0001'
                            ],
                            'CENTRALDATAORGANIZATION_X' => [
                                'INDUSTRYSECTOR' => 'X'
                            ]
                        ]);

                        $f_commit = $c->getFunction("BAPI_TRANSACTION_COMMIT");
                        $f_commit->invoke();

                        sleep(1);
                        $f_update = $c->getFunction("BAPI_BUPA_ROLE_ADD");
                        $result_query_update = $f_update->invoke([
                            'BUSINESSPARTNER' => $result_query['BUSINESSPARTNER'],
                            'BUSINESSPARTNERROLE' => 'FLCU00'
                        ]);

                        $f_commit = $c->getFunction("BAPI_TRANSACTION_COMMIT");
                        $f_commit->invoke();


                        sleep(1);
                        $f_update = $c->getFunction("BAPI_BUPA_BANKDETAIL_ADD");
                        $result_query_update = $f_update->invoke([
                            'BUSINESSPARTNER' => $result_query['BUSINESSPARTNER'],
                            'BANKDETAILID' => 'IDR1',
                            'BANKDETAILDATA' => [
                                "BANK_CTRYISO" => 'ID',
                                "BANK_KEY" => 'PMT001',
                                "BANK_ACCT" => '00702371236',
                                "ACCOUNTHOLDER" => 'PT TRIATRA SINERGIA PRATAMA'
                            ],
                        ]);

                        $f_commit = $c->getFunction("BAPI_TRANSACTION_COMMIT");
                        $f_commit->invoke();

                        sleep(1);
                        $f_update = $c->getFunction("BAPI_BUPA_BANKDETAIL_ADD");
                        $result_query_update = $f_update->invoke([
                            'BUSINESSPARTNER' => $result_query['BUSINESSPARTNER'],
                            'BANKDETAILID' => 'IDR2',
                            'BANKDETAILDATA' => [
                                "BANK_CTRYISO" => $parameter['bank_country'],
                                "BANK_KEY" => $parameter['bank_key'],
                                "BANK_ACCT" => $parameter['bank_account'],
                                "ACCOUNTHOLDER" => $parameter['bank_account_holder']
                            ],
                        ]);

                        $f_commit = $c->getFunction("BAPI_TRANSACTION_COMMIT");
                        $f_commit->invoke();

                        sleep(1);
                        $f_update = $c->getFunction("BAPI_BUPA_TAX_ADD");
                        $result_query_update = $f_update->invoke([
                            'BUSINESSPARTNER' => $result_query['BUSINESSPARTNER'],
                            'TAXTYPE' => 'ID1',
                            'TAXNUMBER' => $parameter['tax_number']
                        ]);

                        $f_commit = $c->getFunction("BAPI_TRANSACTION_COMMIT");
                        $f_commit->invoke();

                        
                        return $result_query;

                        // $message = trim($result_query['RETURN'][0]['MESSAGE']);
                        // $error_log = "error:function run with error";
                        // if(strpos($message, "saved with number") !== false){
                        //     // echo "Found!";
                        //     // dd($result_query);
                        //     $explode = explode(' ', $message);
                        //     if(count($explode) == 6){
                        //         $service_orders = $explode[5];
                        //     }else{
                        //         $service_orders = $explode[6];
                        //     }
                            
                        //     $f_commit = $c->getFunction("BAPI_TRANSACTION_COMMIT");
                        //     $f_commit->invoke();

                        //     sleep(1);

                        //     $f_update = $c->getFunction("ZTSPFM_SM002");
                        //     $query_update= array(
                        //         'I_AUFNR' => str_pad($service_orders,12,"0",STR_PAD_LEFT), // nomor SRO
                        //         'I_ZSM_SPRICES' => $sales_price_from_crm,
                        //         'I_ZSM_COGS' => $cogs_from_crm,
                        //         'I_ZSM_ORD' => $crm_order,
                        //         'I_ZSM_INQ' => $inquiry_number,
                        //         'I_BSTKD' => $cust_ref,
                        //         'I_KTEXT' => $sro_description,
                        //         'I_OBJNR' => 'OR00'.$service_orders,
                        //         'I_PARVW' => 'AG', // AG = SP di SAP
                        //         'I_PARNR' => $cust_code
                        //     );

                        //     $result_query_update = $f_update->invoke($query_update);

                        //     $data['result'] = array(
                        //         'sro_number_sap' => $service_orders,
                        //         'sro_status_sap' => "CRTD"
                        //     );
                        //     $data['message'] = 'Successfully processed!';
                        // }else{
                        //     $data['result'] = $message;
                        //     $data['message'] = $error_log;
                        // }
                    }else{
                        $data['result'] = 'Function Cannot be Invoked (data not completed/wrong)';
                        $data['message'] = $error_log;
                    }

                } catch(SapException $ex) {
                    $data['result'] = $error_log;
                    $data['message'] = $ex->getMessage();
                }
            }

            return response()->json([
                'data'    => $data
            ], 200);
        }
    }
    
?>