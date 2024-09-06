<?php

namespace App\Http\Controllers;

set_time_limit(0);
ini_set('memory_limit', '2G');

use SAPNWRFC\Connection as SapConnection;
use SAPNWRFC\Exception as SapException;
use App\Http\Controllers\GlobalController;

use App\Models\User;
use App\Models\UserToken;
use App\Http\Models\Employee;
use App\Http\Models\OrganizationAssignment;
use App\Http\Models\SystemConfig;
use App\Http\Models\WorkArea;
use App\Http\Models\Customer;
use App\Http\Models\CustomerStorage;
use App\Http\Models\VHSRequest;
use App\Http\Models\VHSRequestDetail;
use App\Http\Models\VHSRequestLog;
use Illuminate\Http\Request;
// use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Validator;
use Illuminate\Support\Facades\Log;

class VendorHeldStocksController extends Controller
{
    protected $globalController;

    public function __construct(GlobalController $globalController)
    {
        $this->globalController = $globalController;
    }

    public function getTotalTransaction(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                // Check organization assignments
                $workLocation = $data_user['findOra']->work_location_id;
                $seeAllDataLocation = SystemConfig::where('id', 26)->first();

                $month = $parameter['month'];
                $year = $parameter['year'];

                if ($workLocation != $seeAllDataLocation->value) {
                    $data['totalTransaction'] = VHSRequest::whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->where('work_location_id', $workLocation)
                        ->count();
                    $data['totalPending'] = VHSRequest::whereIn('latest_status', ['Submitted', 'Released', 'Reconsilled', 'BA Receipt', 'Ready to Billed'])
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->where('work_location_id', $workLocation)
                        ->count();
                    $data['totalBilled'] = VHSRequest::where('latest_status', 'Billed')
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->where('work_location_id', $workLocation)
                        ->count();
                    $data['billingManagement']['totalItems'] = VHSRequest::whereIn('latest_status', ['Submitted', 'Released', 'Reconsilled'])
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->where('work_location_id', $workLocation)
                        ->count();
                    $data['billingManagement']['outstandingRelease']['totalAmount'] = VHSRequest::where('latest_status', 'Submitted')
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->where('work_location_id', $workLocation)
                        ->sum('amount');
                    $data['billingManagement']['outstandingRelease']['totalItems'] = VHSRequest::where('latest_status', 'Submitted')
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->where('work_location_id', $workLocation)
                        ->count();
                    $data['billingManagement']['unbilled']['totalAmount'] = VHSRequest::where('latest_status', 'Released')
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->where('work_location_id', $workLocation)
                        ->sum('amount');
                    $data['billingManagement']['unbilled']['totalItems'] = VHSRequest::where('latest_status', 'Released')
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->where('work_location_id', $workLocation)
                        ->count();
                    $data['billingManagement']['reconsilled']['totalAmount'] = VHSRequest::where('latest_status', 'Reconsilled')
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->where('work_location_id', $workLocation)
                        ->sum('amount');
                    $data['billingManagement']['reconsilled']['totalItems'] = VHSRequest::where('latest_status', 'Reconsilled')
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->where('work_location_id', $workLocation)
                        ->count();
                    $data['billingMonitoring']['totalItems'] = VHSRequest::whereIn('latest_status', ['BA Receipt', 'Ready to Billed', 'Billed'])
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->where('work_location_id', $workLocation)
                        ->count();
                    $data['billingMonitoring']['baReceipt']['totalAmount'] = VHSRequest::where('latest_status', 'BA Receipt')
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->where('work_location_id', $workLocation)
                        ->sum('amount');
                    $data['billingMonitoring']['baReceipt']['totalItems'] = VHSRequest::where('latest_status', 'BA Receipt')
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->where('work_location_id', $workLocation)
                        ->count();
                    $data['billingMonitoring']['readytoBilled']['totalAmount'] = VHSRequest::where('latest_status', 'Ready to Billed')
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->where('work_location_id', $workLocation)
                        ->sum('amount');
                    $data['billingMonitoring']['readytoBilled']['totalItems'] = VHSRequest::where('latest_status', 'Ready to Billed')
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->where('work_location_id', $workLocation)
                        ->count();
                    $data['billingMonitoring']['totalBilled']['totalAmount'] = VHSRequest::where('latest_status', 'Billed')
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->where('work_location_id', $workLocation)
                        ->sum('amount');
                    $data['billingMonitoring']['totalBilled']['totalItems'] = VHSRequest::where('latest_status', 'Billed')
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->where('work_location_id', $workLocation)
                        ->count();
                } else {
                    $data['totalTransaction'] = VHSRequest::whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->count();
                    $data['totalPending'] = VHSRequest::whereIn('latest_status', ['Submitted', 'Released', 'Reconsilled', 'BA Receipt', 'Ready to Billed'])
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->count();
                    $data['totalBilled'] = VHSRequest::where('latest_status', 'Billed')
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->count();
                    $data['billingManagement']['totalItems'] = VHSRequest::whereIn('latest_status', ['Submitted', 'Released', 'Reconsilled'])
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->count();
                    $data['billingManagement']['outstandingRelease']['totalAmount'] = VHSRequest::where('latest_status', 'Submitted')
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->sum('amount');
                    $data['billingManagement']['outstandingRelease']['totalItems'] = VHSRequest::where('latest_status', 'Submitted')
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->count();
                    $data['billingManagement']['unbilled']['totalAmount'] = VHSRequest::where('latest_status', 'Released')
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->sum('amount');
                    $data['billingManagement']['unbilled']['totalItems'] = VHSRequest::where('latest_status', 'Released')
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->count();
                    $data['billingManagement']['reconsilled']['totalAmount'] = VHSRequest::where('latest_status', 'Reconsilled')
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->sum('amount');
                    $data['billingManagement']['reconsilled']['totalItems'] = VHSRequest::where('latest_status', 'Reconsilled')
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->count();
                    $data['billingMonitoring']['totalItems'] = VHSRequest::whereIn('latest_status', ['BA Receipt', 'Ready to Billed', 'Billed'])
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->count();
                    $data['billingMonitoring']['baReceipt']['totalAmount'] = VHSRequest::where('latest_status', 'BA Receipt')
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->sum('amount');
                    $data['billingMonitoring']['baReceipt']['totalItems'] = VHSRequest::where('latest_status', 'BA Receipt')
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->count();
                    $data['billingMonitoring']['readytoBilled']['totalAmount'] = VHSRequest::where('latest_status', 'Ready to Billed')
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->sum('amount');
                    $data['billingMonitoring']['readytoBilled']['totalItems'] = VHSRequest::where('latest_status', 'Ready to Billed')
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->count();
                    $data['billingMonitoring']['totalBilled']['totalAmount'] = VHSRequest::where('latest_status', 'Billed')
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->sum('amount');
                    $data['billingMonitoring']['totalBilled']['totalItems'] = VHSRequest::where('latest_status', 'Billed')
                        ->whereMonth('created_at', $month)
                        ->whereYear('created_at', $year)
                        ->count();
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }
        return response()->json(['data' => $data], 200);
    }

    public function getRecentWR(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                // Check organization assignments
                $workLocation = $data_user['findOra']->work_location_id;
                $seeAllDataLocation = SystemConfig::where('id', 26)->first();

                $month = $parameter['month'];
                $year = $parameter['year'];
                $availableStatus = $parameter['availableStatus'] ?? null;

                $query = VHSRequest::whereMonth('trx_vhs_requests.created_at', $month)
                    ->whereYear('trx_vhs_requests.created_at', $year);

                if ($availableStatus) {
                    $query->where('available_status', $availableStatus);
                }

                if ($workLocation != $seeAllDataLocation->value) {
                    $query->where('work_location_id', $workLocation);
                }

                $query->select(
                    'trx_vhs_requests.*',
                    DB::raw('trx_vhs_requests.customer_id as customerId'),
                    DB::raw('trx_vhs_requests.latest_status as latestStatus'),
                    DB::raw('SUM(trx_vhs_request_details.qty_request) as totalItems'),
                    DB::raw('customers.company_name as companyName')
                )
                    ->join('trx_vhs_request_details', 'trx_vhs_requests.id', '=', 'trx_vhs_request_details.vhs_request_id')
                    ->join(DB::connection('customer')->getDatabaseName() . '.ms_customers as customers', 'trx_vhs_requests.customer_id', '=', 'customers.id')
                    ->groupBy('trx_vhs_requests.id')
                    ->orderBy('trx_vhs_requests.created_at', 'desc');


                if (isset($parameter['limit'])) {
                    $limit = (int) $parameter['limit'];
                    $offset = isset($parameter['offset']) ? (int) $parameter['offset'] : 0;
                    $data = $query->skip($offset)->take($limit)->get();
                } else {
                    $data = $query->get();
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }
        return response()->json(['data' => $data], 200);
    }

    public function getCustomers(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                // Check organization assignments
                $workLocation = $data_user['findOra']->work_location_id;

                $customerName = strtolower($request->input('customerName'));
                $customerStorage = CustomerStorage::where('work_locations_id', $workLocation);

                // Dapatkan semua ID customer dari customerStorage
                $customerIds = $customerStorage->pluck('customer_id')->toArray();

                // Filter customers berdasarkan customer_ids dan nama yang mengandung kata tertentu
                $customers = Customer::whereIn('id', $customerIds)
                    ->whereRaw('company_name LIKE ?', ["%$customerName%"])
                    ->get();

                if (count($customers) != 0) {
                    $data['result'] = $customers;
                } else {
                    $data['result'] = NULL;
                    $data['message'] = 'Customer not found!';
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }
        return response()->json(['data' => $data], 200);
    }

    public function createWR(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $error_log = "error:call function & variable declaration";
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $userId = $auth->userId;

                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                // Check organization assignments
                $workLocation = $data_user['findOra']->work_location_id;

                $requestReference = $parameter['requestReference'];
                $customerId = $parameter['customerId'];
                $requestBy = $parameter['requestBy'];
                $requestDate = $parameter['requestDate'];
                $items = $parameter['items'];

                $customer = Customer::where('id', $customerId)->first();

                if (isset($customer)) {
                    $customerStorage = CustomerStorage::where('customer_id', $customerId)
                        ->where('work_locations_id', $workLocation)
                        ->with('workLocation')
                        ->first();
                    $site = $customerStorage->workLocation->code;
                    $sname = strtolower($customerStorage->workLocation->sname);
                    $plant = preg_match('/^\d+/', $sname, $matches) ? $matches[0] : 0;

                    $lastRequest = VHSRequest::whereRaw('vhs_number LIKE ?', ["%$site%"])
                        ->orderByRaw('CAST(SUBSTRING_INDEX(vhs_number, "/", -1) AS UNSIGNED) DESC')
                        ->first();
                    $nextNumber = $lastRequest ? (int) substr(strrchr($lastRequest->vhs_number, "/"), 1) + 1 : 1;

                    $weightUnit = SystemConfig::where('id', 62)->first();
                    $checkRule = SystemConfig::where('id', 66)->first();

                    $error_log = "error:import resource SAP config";
                    $config = [
                        'ashost' => env('SAP_AHOST'),
                        'sysnr' => env('SAP_SYSNR'),
                        'client' => env('SAP_CLIENT'),
                        'user' => env('SAP_USER'),
                        'passwd' => env('SAP_PASSWORD'),
                        'trace' => SapConnection::TRACE_LEVEL_OFF,
                        // 'saprouter' => env('SAP_SAPROUTER'),
                    ];

                    $error_log = "error:create connection SAP";
                    try {
                        $options = [
                            'use_function_desc_cache' => false,
                        ];
                        $c = new SapConnection($config, $options);

                        $error_log = "error:access function SAP";
                        $f = $c->getFunction('BAPI_MATERIAL_AVAILABILITY');

                        $result_status = array();

                        foreach ($items as $item) {
                            $result = $f->invoke([
                                'PLANT' => strval($plant),
                                'MATERIAL' => strval($item["partNumber"]),
                                'UNIT' => array_keys($this->convertValueToArray($weightUnit->value))[0],
                                'CHECK_RULE' => array_keys($this->convertValueToArray($checkRule->value))[0],
                                'STGE_LOC' => strval($customerStorage->storage_location)
                            ]);

                            if (!isset($result['WMDVEX'][0])) {
                                // Jika material tidak ditemukan dalam SAP
                                // $unavailableItems[] = [
                                //     'partNumber' => $item['partNumber'],
                                //     'description' => $item["description"],
                                //     'qty' => $item['qty']
                                // ];
                                $data['result'] = NULL;
                                $data['message'] = trim($result['RETURN']['MESSAGE']);
                                return response()->json(['data' => $data], 200);
                            } else {
                                $result_status[] = $result;
                            }
                        }

                        $c->close();

                        if (count($result_status) != 0) {
                            $availableItems = [];
                            $unavailableItems = [];

                            for ($i = 0; $i < count($result_status); $i++) {
                                $value = $result_status[$i]['WMDVEX'][0];
                                $item = $items[$i];

                                // Jika stok kurang dari permintaan
                                if ($value['COM_QTY'] < $item['qty']) {
                                    // Barang yang tersedia
                                    if ($value['COM_QTY'] > 0) {
                                        $availableItems[] = [
                                            'partNumber' => $item['partNumber'],
                                            'description' => $item["description"],
                                            'qty' => $value['COM_QTY']
                                        ];
                                    }

                                    // Barang yang tidak tersedia
                                    $unavailableItems[] = [
                                        'partNumber' => $item['partNumber'],
                                        'description' => $item["description"],
                                        'qty' => $item['qty'] - $value['COM_QTY']
                                    ];
                                } else {
                                    // Jika stok mencukupi
                                    $availableItems[] = [
                                        'partNumber' => $item['partNumber'],
                                        'description' => $item["description"],
                                        'qty' => $item['qty']
                                    ];
                                }
                            }

                            DB::beginTransaction();

                            try {
                                $error_log = "error:processing results";

                                if (!empty($availableItems)) {
                                    $request = VHSRequest::create([
                                        "created_by" => $userId,
                                        "updated_by" => $userId,
                                        "request_reference" => $requestReference,
                                        "customer_id" => $customer->id,
                                        "request_by" => $requestBy,
                                        "vhs_number" => "VHS/$site/$nextNumber",
                                        "request_date" => $requestDate,
                                        "available_status" => "Yes",
                                        "latest_status" => "Submitted",
                                        "work_location_id" => $workLocation
                                    ]);

                                    foreach ($availableItems as $item) {
                                        VHSRequestDetail::create([
                                            "created_by" => $userId,
                                            "updated_by" => $userId,
                                            "vhs_request_id" => $request->id,
                                            "part_number" => $item["partNumber"],
                                            "part_description" => $item["description"],
                                            "qty_request" => $item["qty"]
                                        ]);
                                    }

                                    VHSRequestLog::create([
                                        "created_by" => $userId,
                                        "updated_by" => $userId,
                                        "vhs_request_id" => $request->id,
                                        "status" => "Submitted"
                                    ]);
                                }

                                if (!empty($unavailableItems)) {
                                    $nextNumber++;
                                    $request = VHSRequest::create([
                                        "created_by" => $userId,
                                        "updated_by" => $userId,
                                        "request_reference" => $requestReference,
                                        "customer_id" => $customer->id,
                                        "request_by" => $requestBy,
                                        "vhs_number" => "VHS/$site/$nextNumber",
                                        "request_date" => $requestDate,
                                        "available_status" => "No",
                                        "latest_status" => "Submitted",
                                        "work_location_id" => $workLocation
                                    ]);

                                    foreach ($unavailableItems as $item) {
                                        VHSRequestDetail::create([
                                            "created_by" => $userId,
                                            "updated_by" => $userId,
                                            "vhs_request_id" => $request->id,
                                            "part_number" => $item["partNumber"],
                                            "part_description" => $item["description"],
                                            "qty_request" => $item["qty"]
                                        ]);
                                    }

                                    VHSRequestLog::create([
                                        "created_by" => $userId,
                                        "updated_by" => $userId,
                                        "vhs_request_id" => $request->id,
                                        "status" => "Submitted"
                                    ]);
                                }

                                DB::commit();

                                $vhsRequests = VHSRequest::with('details')
                                    ->where('request_reference', $requestReference)
                                    ->get();

                                if ($vhsRequests->isEmpty()) {
                                    $data['result'] = NULL;
                                    $data['message'] = 'No requests!';
                                    return response()->json(['data' => $data], 200);
                                }

                                $combinedDetails = [];
                                foreach ($vhsRequests as $vhsRequest) {
                                    foreach ($vhsRequest->details as $detail) {
                                        $combinedDetails[] = [
                                            'part_number' => $detail->part_number,
                                            'part_description' => $detail->part_description,
                                            'qty_request' => $detail->qty_request,
                                            'date' => $vhsRequests->first()->created_at->format('d M Y'),
                                            'time' => $vhsRequests->first()->created_at->format('H.i')
                                        ];
                                    }
                                }

                                $data = [
                                    'request_reference' => $requestReference,
                                    'request_by' => $vhsRequests->first()->request_by,
                                    'request_date' => $vhsRequests->first()->request_date,
                                    'latest_status' => $vhsRequests->first()->latest_status,
                                    'vhs_request_details' => $combinedDetails
                                ];
                            } catch (\Exception $e) {
                                DB::rollBack();
                                $data['result'] = 'error:processing results';
                                $data['message'] = $e->getMessage();
                            }
                        }
                    } catch (SapException $ex) {
                        $data['result'] = $error_log;
                        $data['message'] = $ex->getMessage();
                    }
                } else {
                    $data['result'] = NULL;
                    $data['message'] = 'Customer not found!';
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }
        return response()->json(['data' => $data], 200);
    }

    public function getWRDetailById(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                // Check organization assignments
                $workLocation = $data_user['findOra']->work_location_id;
                $seeAllDataLocation = SystemConfig::where('id', 26)->first();

                $vhsRequest = VHSRequest::with(['details', 'customer'])
                    ->where('id', $id)
                    ->first();

                if ($workLocation != $seeAllDataLocation->value && $workLocation != $vhsRequest->work_location_id) {
                    $data['result'] = NULL;
                    $data['message'] = 'You are not allowed to access this data';
                    return response()->json(['data' => $data], 403);
                }

                if (!$vhsRequest) {
                    $data['result'] = NULL;
                    $data['message'] = 'No request found!';
                    return response()->json(['data' => $data], 404);
                }

                $combinedDetails = [];
                foreach ($vhsRequest->details as $detail) {
                    $combinedDetails[] = [
                        'part_number' => $detail->part_number,
                        'part_description' => $detail->part_description,
                        'qty_request' => $detail->qty_request,
                        'date' => $vhsRequest->created_at->format('d M Y'),
                        'time' => $vhsRequest->created_at->format('H.i')
                    ];
                }

                $data = [
                    'request_reference' => $vhsRequest->request_reference,
                    'vhs_number' => $vhsRequest->vhs_number,
                    'request_by' => $vhsRequest->request_by,
                    'available_status' => $vhsRequest->available_status,
                    'customer' => $vhsRequest->customer,
                    'request_date' => $vhsRequest->request_date,
                    'date_created' => $vhsRequest->created_at->format('Y-m-d'),
                    'time_created' => $vhsRequest->created_at->format('H:i:s'),
                    'latest_status' => $vhsRequest->latest_status,
                    'vhs_request_details' => $combinedDetails
                ];
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }
        return response()->json(['data' => $data], 200);
    }

    // Billing management index
    public function billingManagementIndex(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();
        $parameter = $request->all();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                // Check organization assignments
                $workLocation = $data_user['findOra']->work_location_id;
                $seeAllDataLocation = SystemConfig::where('id', 26)->first();

                $perPage = $parameter['perPage'] ?? 5;
                $page = $parameter['page'] ?? 1;
                $status = $parameter['status'];
                $requestReference = $parameter['requestReference'] ?? null;
                $isAvailable = $parameter['isAvailable'] ?? null;
                $requestBy = $parameter['requestBy'] ?? null;
                $vhsNumber = $parameter['vhsNumber'] ?? null;
                $requestDate = $parameter['requestDate'] ?? null;
                $salesOrder = $parameter['salesOrder'] ?? null;
                $deliveryOrder = $parameter['deliveryOrder'] ?? null;
                $transferOrder = $parameter['transferOrder'] ?? null;
                $billingDoc = $parameter['billingDoc'] ?? null;
                $billingDate = $parameter['billingDate'] ?? null;

                if ($status != "Submitted" && $status != "Released" && $status != "Reconsilled") {
                    $data['result'] = NULL;
                    $data['message'] = 'Invalid status!';
                    return response()->json(['data' => $data], 200);
                }

                $query = VHSRequest::with([
                    'details',
                    'customer'
                ])
                    ->where('latest_status', $status);

                if ($workLocation != $seeAllDataLocation->value) {
                    $query->where('work_location_id', $workLocation);
                }

                if ($requestReference) {
                    $query->where('request_reference', 'like', "%$requestReference%");
                }
                if ($isAvailable) {
                    $query->where('available_status', $isAvailable);
                }
                if ($requestBy) {
                    $query->where('request_by', 'like', "%$requestBy%");
                }
                if ($vhsNumber) {
                    $query->where('vhs_number', 'like', "%$vhsNumber%");
                }
                if ($requestDate) {
                    $query->whereDate('request_date', $requestDate);
                }
                if ($salesOrder) {
                    $query->where('sales_order', 'like', "%$salesOrder%");
                }
                if ($deliveryOrder) {
                    $query->where('delivery_order', 'like', "%$deliveryOrder%");
                }
                if ($transferOrder) {
                    $query->where('transfer_order', 'like', "%$transferOrder%");
                }
                if ($billingDoc) {
                    $query->where('biling_doc', 'like', "%$billingDoc%");
                }
                if ($billingDate) {
                    $query->whereDate('billing_date', $billingDate);
                }

                $query->orderBy("request_date", "desc")
                    ->orderBy("request_reference")
                    ->orderBy("available_status", "desc");

                $data = $query->paginate($perPage, ['*'], 'page', $page);

                if ($data->isEmpty()) {
                    $data['result'] = NULL;
                    $data['message'] = 'No requests found!';
                    return response()->json(['data' => $data], 200);
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }
        return response()->json(['data' => $data], 200);
    }

    // Outstanding release
    public function editWRDetail(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();
        $parameter = $request->all();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $userId = $auth->userId;

                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                // Check organization assignments
                $workLocation = $data_user['findOra']->work_location_id;

                $newQty = $parameter['newQty'];
                $detail = VHSRequestDetail::find($id);
                if (!$detail) {
                    $data['result'] = NULL;
                    $data['message'] = 'Request Detail not found!';
                    return response()->json(['data' => $data], 404);
                }

                $request = VHSRequest::find($detail->vhs_request_id);
                if (!$request) {
                    $data['result'] = NULL;
                    $data['message'] = 'Request not found!';
                    return response()->json(['data' => $data], 404);
                }

                if ($workLocation != $request->work_location_id) {
                    $data['result'] = NULL;
                    $data['message'] = 'You are not allowed to access this data';
                    return response()->json(['data' => $data], 403);
                }

                // Jika status 'available_status' adalah 'No', update qty_request tanpa pengecekan stok
                if ($request->available_status == 'No') {
                    $detail->qty_request = $newQty;
                    $detail->updated_by = $userId;
                    $detail->save();

                    $data['result'] = $detail;
                    $data['message'] = 'Detail updated successfully without stock check!';
                    return response()->json(['data' => $data], 200);
                }

                // Proses cek stok jika 'available_status' bukan 'Yes'
                $materialNumber = $detail->part_number;
                $customerStorage = CustomerStorage::where('customer_id', $request->customer_id)
                    ->where('work_locations_id', $workLocation)
                    ->with('workLocation')
                    ->first();
                $site = $customerStorage->workLocation->code;
                $sname = strtolower($customerStorage->workLocation->sname);
                $plant = preg_match('/^\d+/', $sname, $matches) ? $matches[0] : 0;

                $weightUnit = SystemConfig::where('id', 62)->first();
                $checkRule = SystemConfig::where('id', 66)->first();

                $error_log = "error:import resource SAP config";
                $config = [
                    'ashost' => env('SAP_AHOST'),
                    'sysnr' => env('SAP_SYSNR'),
                    'client' => env('SAP_CLIENT'),
                    'user' => env('SAP_USER'),
                    'passwd' => env('SAP_PASSWORD'),
                    'trace' => SapConnection::TRACE_LEVEL_OFF,
                    // 'saprouter' => env('SAP_SAPROUTER'),
                ];

                $error_log = "error:create connection SAP";
                try {
                    $options = ['use_function_desc_cache' => false];
                    $c = new SapConnection($config, $options);

                    $error_log = "error:access function SAP";
                    $f = $c->getFunction('BAPI_MATERIAL_AVAILABILITY');
                    $result_status = $f->invoke([
                        'PLANT' => strval($plant),
                        'MATERIAL' => strval($materialNumber),
                        'UNIT' => array_keys($this->convertValueToArray($weightUnit->value))[0],
                        'CHECK_RULE' => array_keys($this->convertValueToArray($checkRule->value))[0],
                        'STGE_LOC' => strval($customerStorage->storage_location)
                    ]);
                    $c->close();

                    $stock = (int) $result_status['WMDVEX'][0]['COM_QTY'];

                    if ($newQty <= $stock) {
                        // Qty baru kurang dari atau sama dengan stok
                        // Update request detail yang sudah ada
                        $detail->qty_request = $newQty;
                        $detail->updated_by = $userId;
                        $detail->save();

                        $data['result'] = [
                            "available" => $detail,
                            "notAvailable" => null
                        ];
                        $data['message'] = 'Detail updated successfully!';
                        return response()->json(['data' => $data], 200);
                    } else {
                        // Qty baru lebih dari stok
                        $extraQty = $newQty - $stock;

                        // Update request detail ke stok available
                        if ($request->available_status == 'Yes') {
                            $detail->qty_request = $stock;
                            $detail->updated_by = $userId;
                            $detail->save();
                        }

                        // Menangani request dengan stok not available
                        $noStatusRequest = VHSRequest::where('request_reference', $request->request_reference)
                            ->where('customer_id', $request->customer_id)
                            ->where('available_status', 'No')
                            ->first();

                        // Mengecek apakah sudah ada request status No
                        if ($noStatusRequest) {
                            // Jika ada request status No
                            $noStatusDetail = VHSRequestDetail::where('vhs_request_id', $noStatusRequest->id)
                                ->where('part_number', $materialNumber)
                                ->first();

                            // Mengecek apakah sudah ada item di request status No
                            if ($noStatusDetail) {
                                $noStatusDetail->qty_request = $extraQty;
                                $detail->updated_by = $userId;
                                $noStatusDetail->save();

                                $data['result'] = [
                                    "available" => $detail,
                                    "notAvailable" => $noStatusDetail
                                ];
                                $data['message'] = 'Detail updated successfully!';
                            } else {
                                $newDetail = VHSRequestDetail::create([
                                    "created_by" => $userId,
                                    "updated_by" => $userId,
                                    "vhs_request_id" => $noStatusRequest->id,
                                    "part_number" => $detail->part_number,
                                    "part_description" => $detail->part_description,
                                    "qty_request" => $extraQty
                                ]);

                                $data['result'] = [
                                    "available" => $detail,
                                    "notAvailable" => $newDetail
                                ];
                                $data['message'] = 'Detail updated successfully with new request created!';
                            }
                        } else {
                            // Jika tidak ada request status No
                            $lastRequest = VHSRequest::whereRaw('vhs_number LIKE ?', ["%$site%"])
                                ->orderByRaw('CAST(SUBSTRING_INDEX(vhs_number, "/", -1) AS UNSIGNED) DESC')
                                ->first();
                            $nextNumber = $lastRequest ? (int) substr(strrchr($lastRequest->vhs_number, "/"), 1) + 1 : 1;

                            $newRequest = VHSRequest::create([
                                "created_by" => $userId,
                                "updated_by" => $userId,
                                "request_reference" => $request->request_reference,
                                "customer_id" => $request->customer_id,
                                "request_by" => $request->request_by,
                                "vhs_number" => 'VHS/' . $site . '/' . $nextNumber,
                                "request_date" => $request->request_date,
                                "available_status" => "No",
                                "latest_status" => "Submitted",
                                "work_location_id" => $workLocation
                            ]);

                            $newDetail = VHSRequestDetail::create([
                                "created_by" => $userId,
                                "updated_by" => $userId,
                                "vhs_request_id" => $newRequest->id,
                                "part_number" => $detail->part_number,
                                "part_description" => $detail->part_description,
                                "qty_request" => $extraQty
                            ]);

                            VHSRequestLog::create([
                                "created_by" => $userId,
                                "updated_by" => $userId,
                                "vhs_request_id" => $newRequest->id,
                                "status" => "Submitted"
                            ]);

                            $data['result'] = [
                                "available" => $detail,
                                "notAvailable" => $newDetail
                            ];
                            $data['message'] = 'Detail updated successfully with new request created!';
                        }
                        return response()->json(['data' => $data], 200);
                    }
                } catch (SapException $ex) {
                    $data['result'] = $error_log;
                    $data['message'] = $ex->getMessage();
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }
        return response()->json(['data' => $data], 200);
    }

    public function deleteWRDetail(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                // Check organization assignments
                $workLocation = $data_user['findOra']->work_location_id;

                $vhsDetail = VHSRequestDetail::find($id);

                $vhsRequest = VHSRequest::find($vhsDetail->vhs_request_id);

                if ($workLocation != $vhsRequest->work_location_id) {
                    $data['result'] = NULL;
                    $data['message'] = 'You are not allowed to access this data';
                    return response()->json(['data' => $data], 403);
                }

                if ($vhsDetail) {
                    $requestId = $vhsDetail->vhs_request_id;

                    $vhsDetail->delete();

                    $remainingDetails = VHSRequestDetail::where('vhs_request_id', $requestId)->count();

                    if ($remainingDetails == 0) {
                        VHSRequest::where('id', $requestId)->delete();

                        $data['result'] = NULL;
                        $data['message'] = 'Detail deleted successfully with request deleted!';
                    } else {
                        $data['result'] = NULL;
                        $data['message'] = 'Detail deleted successfully!';
                    }
                } else {
                    $data['result'] = NULL;
                    $data['message'] = 'Detail not found!';
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }
        return response()->json(['data' => $data], 200);
    }

    public function getEmployees(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                $employeeName = $parameter['employeeName'];

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                // Check organization assignments
                $workLocation = $data_user['findOra']->work_location_id;
                $seeAllDataLocation = SystemConfig::where('id', 26)->first();

                $employees = Employee::where('employee_status', 1)
                    ->whereRaw('full_name LIKE ?', ["%$employeeName%"])
                    ->with('organizationAssignments');

                if ($workLocation != $seeAllDataLocation->value) {
                    $employees->whereHas('organizationAssignments', function ($query) use ($workLocation) {
                        $query->where('work_location_id', $workLocation);
                    });
                }

                $employees = $employees->get();

                if (count($employees) != 0) {
                    $data['result'] = $employees;
                } else {
                    $data['result'] = NULL;
                    $data['message'] = 'Employee not found!';
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }
        return response()->json(['data' => $data], 200);
    }

    public function getReleaseData(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                // Check organization assignments
                $workLocation = $data_user['findOra']->work_location_id;
                $seeAllDataLocation = SystemConfig::where('id', 26)->first();

                $vhsRequest = VHSRequest::where('id', $id)
                    ->where('available_status', 'Yes')
                    ->where('latest_status', 'Submitted')
                    ->first();

                if ($workLocation != $seeAllDataLocation->value && $workLocation != $vhsRequest->work_location_id) {
                    $data['result'] = NULL;
                    $data['message'] = 'You are not allowed to access this data';
                    return response()->json(['data' => $data], 403);
                }

                if (!$vhsRequest) {
                    $data['result'] = NULL;
                    $data['message'] = 'Request not found or not in the correct status.';
                    return response()->json(['data' => $data], 404);
                }

                $customerStorage = CustomerStorage::where('customer_id', $vhsRequest->customer_id)
                    ->with('workLocation')
                    ->with('customer')
                    ->first();

                $sname = strtolower($customerStorage->workLocation->sname);
                $plant = preg_match('/^\d+/', $sname, $matches) ? $matches[0] : 0;

                $salesDocumentType = SystemConfig::where('id', 53)->first();
                $salesOrganization = SystemConfig::where('id', 54)->first();
                $distributionChannel = SystemConfig::where('id', 55)->first();
                $division = SystemConfig::where('id', 56)->first();
                $salesGroup = SystemConfig::where('id', 57)->first();
                $incoterm1 = SystemConfig::where('id', 58)->first();
                $paymentTerm = SystemConfig::where('id', 59)->first();
                $customerGroup1 = SystemConfig::where('id', 60)->first();
                $documentCurrency = SystemConfig::where('id', 61)->first();
                $targetQtyUom = SystemConfig::where('id', 62)->first();
                $weightUnit = SystemConfig::where('id', 62)->first();
                $shippingType = SystemConfig::where('id', 63)->first();
                $partnerFunction = SystemConfig::where('id', 64)->first();
                $route = SystemConfig::where('id', 65)->first();

                // ORDER_PARTNERS
                $pairs = explode("|", $partnerFunction->value);

                // Ambil hanya elemen pertama dari setiap pasangan (misalnya "SP", "SH", dll.)
                $partnerFunctions = array_map(function ($pair) {
                    return explode(":", $pair);
                }, $pairs);

                $order_partners = array();
                foreach ($partnerFunctions as $pf) {
                    $order_partners[$pf[1]] = $pf[0];
                }

                $data['result'] = [
                    "salesDocumentType" => $salesDocumentType->value,
                    "salesOrganization" => $salesOrganization->value,
                    "distributionChannel" => $this->convertValueToArray($distributionChannel->value)[array_keys($this->convertValueToArray($distributionChannel->value))[0]],
                    "division" => $this->convertValueToArray($division->value)[array_keys($this->convertValueToArray($division->value))[1]],
                    "salesGroup" => $this->convertValueToArray($salesGroup->value)[strval($plant)] ?? "",
                    "salesOffice" => $plant,
                    "incoterm1" => array_keys($this->convertValueToArray($incoterm1->value))[0],
                    "paymentTerm" => array_keys($this->convertValueToArray($paymentTerm->value))[0],
                    "customerGroup1" => array_keys($this->convertValueToArray($customerGroup1->value))[0],
                    "documentCurrency" => array_keys($this->convertValueToArray($documentCurrency->value))[0],
                    "targetQtyUom" => $this->convertValueToArray($targetQtyUom->value)[array_keys($this->convertValueToArray($targetQtyUom->value))[0]],
                    "weightUnit" => array_keys($this->convertValueToArray($weightUnit->value))[1],
                    "route" => $this->convertValueToArray($route->value)[$plant],
                    "shippingType" => strval(array_keys($this->convertValueToArray($shippingType->value))[0]),
                    "orderPartners" => $order_partners
                ];
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }
        return response()->json(['data' => $data], 200);
    }

    public function release(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();
        $data = array();
        $statusCode = 200;

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $userId = $auth->userId;
                $parameter = $request->all();

                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                // Check organization assignments
                $workLocation = $data_user['findOra']->work_location_id;

                $reqDeliveryDate = $parameter["reqDeliveryDate"];
                $custReferenceDate = $parameter["custReferenceDate"];
                $salesEmployee = $parameter["salesEmployee"];
                $salesEmployee2 = $parameter["salesEmployee2"];
                $marketingRepresentative = $parameter["marketingRepresentative"];

                $data['releaseBody'] = array(
                    "reqDeliveryDate" => $reqDeliveryDate,
                    "custReferenceDate" => $custReferenceDate,
                    "salesEmployee" => $salesEmployee,
                    "salesEmployee2" => $salesEmployee2,
                    "marketingRepresentative" => $marketingRepresentative
                );

                // Dapatkan request berdasarkan ID
                $vhsRequest = VHSRequest::with('details')->where('id', $id)
                    ->where('available_status', 'Yes')
                    ->where('latest_status', 'Submitted')
                    ->first();

                if (!$vhsRequest) {
                    $data['result'] = NULL;
                    $data['message'] = 'Request not found or not in the correct status.';
                    return response()->json(['data' => $data], 404);
                }

                if ($workLocation != $vhsRequest->work_location_id) {
                    $data['result'] = NULL;
                    $data['message'] = 'You are not allowed to access this data';
                    return response()->json(['data' => $data], 403);
                }

                $attachment = $vhsRequest->attachment;

                if ($attachment == null) {
                    $data['result'] = NULL;
                    $data['message'] = 'Please upload attachment file first before release!';
                    return response()->json(['data' => $data], 400);
                }

                $filePath = app()->basePath("public/uploads/vhs/$attachment");

                if (!file_exists($filePath)) {
                    $data['result'] = NULL;
                    $data['message'] = 'No attachment in storage found, please reupload the file!';
                    return response()->json(['data' => $data], 400);
                }

                $customerStorage = CustomerStorage::where('customer_id', $vhsRequest->customer_id)
                    ->where('work_locations_id', $workLocation)
                    ->with('workLocation')
                    ->with('customer')
                    ->first();
                $site = $customerStorage->workLocation->code;

                $sname = strtolower($customerStorage->workLocation->sname);
                $plant = preg_match('/^\d+/', $sname, $matches) ? $matches[0] : 0;

                $workArea = WorkArea::where('work_location_id', $customerStorage->work_locations_id)->first();

                $salesDocumentType = SystemConfig::where('id', 53)->first();
                $salesOrganization = SystemConfig::where('id', 54)->first();
                $distributionChannel = SystemConfig::where('id', 55)->first();
                $division = SystemConfig::where('id', 56)->first();
                $salesGroup = SystemConfig::where('id', 57)->first();
                $incoterm1 = SystemConfig::where('id', 58)->first();
                $paymentTerm = SystemConfig::where('id', 59)->first();
                $customerGroup1 = SystemConfig::where('id', 60)->first();
                $documentCurrency = SystemConfig::where('id', 61)->first();
                $targetQtyUom = SystemConfig::where('id', 62)->first();
                $weightUnit = SystemConfig::where('id', 62)->first();
                $shippingType = SystemConfig::where('id', 63)->first();
                $partnerFunction = SystemConfig::where('id', 64)->first();
                $route = SystemConfig::where('id', 65)->first();
                $checkRule = SystemConfig::where('id', 66)->first();

                // Buat koneksi ke SAP
                $error_log = "error:import resource SAP config";
                $config = [
                    'ashost' => env('SAP_AHOST'),
                    'sysnr' => env('SAP_SYSNR'),
                    'client' => env('SAP_CLIENT'),
                    'user' => env('SAP_USER'),
                    'passwd' => env('SAP_PASSWORD'),
                    'trace' => SapConnection::TRACE_LEVEL_OFF,
                ];

                $error_log = "error:create connection SAP";
                try {
                    $options = ['use_function_desc_cache' => false];
                    $c = new SapConnection($config, $options);

                    if ($vhsRequest->sales_order == null) {
                        $error_log = "error:access function SAP (Check Stock)";
                        $f = $c->getFunction('BAPI_MATERIAL_AVAILABILITY');

                        // Cek stok barang di SAP dan hitung stok yang mencukupi
                        $sufficientStockItems = [];
                        $insufficientStockItems = [];
                        foreach ($vhsRequest->details as $item) {
                            $result = $f->invoke([
                                'PLANT' => strval($plant),
                                'MATERIAL' => strval($item->part_number),
                                'UNIT' => array_keys($this->convertValueToArray($weightUnit->value))[0],
                                'CHECK_RULE' => array_keys($this->convertValueToArray($checkRule->value))[0],
                                'STGE_LOC' => strval($customerStorage->storage_location)
                            ]);

                            $availableStock = $result['WMDVEX'][0]['COM_QTY'];
                            if ($availableStock >= $item->qty_request) {
                                $sufficientStockItems[] = $item;
                            } else {
                                $insufficientStockItems[] = [
                                    'item' => $item,
                                    'availableStock' => $availableStock
                                ];
                            }
                        }

                        // Jika ada item yang stoknya tidak mencukupi
                        if (count($insufficientStockItems) > 0) {
                            // Buat array untuk menyimpan detail barang yang membutuhkan restock
                            $restockItems = array();

                            foreach ($insufficientStockItems as $insufficientItem) {
                                $item = $insufficientItem['item'];
                                $oldQty = $item->qty_request;
                                $availableStock = $insufficientItem['availableStock'];

                                // Update detail request dengan stok yang tersedia
                                if ($availableStock > 0) {
                                    $item->qty_request = $availableStock;
                                    $item->save();
                                    $sufficientStockItems[] = $item;
                                }

                                // Hitung sisa jumlah yang tidak terpenuhi
                                $remainingQty = $oldQty - $availableStock;
                                if ($remainingQty > 0) {
                                    // Tambahkan item yang membutuhkan restock ke dalam array
                                    $restockItems[] = array(
                                        "part_number" => $item->part_number,
                                        "part_description" => $item->part_description,
                                        "qty_request" => $remainingQty
                                    );
                                }

                                // Jika stok benar-benar 0, hapus item dari request yang available
                                if ($availableStock <= 0) {
                                    $item->delete();
                                }
                            }

                            // Jika ada barang yang perlu direquest ulang
                            if (count($restockItems) > 0) {
                                // Cek apakah sudah ada request dengan request_reference yang sama dan status 'No'
                                $existingRequest = VHSRequest::where('request_reference', $vhsRequest->request_reference)
                                    ->where('available_status', 'No')
                                    ->first();

                                if ($existingRequest) {
                                    // Tambahkan ke jumlah item yang tidak tersedia jika request sudah ada
                                    foreach ($restockItems as $restockItem) {
                                        $existingDetail = VHSRequestDetail::where('vhs_request_id', $existingRequest->id)
                                            ->where('part_number', $restockItem['part_number'])
                                            ->first();

                                        if ($existingDetail) {
                                            $existingDetail->qty_request += $restockItem['qty_request'];
                                            $existingDetail->save();
                                        } else {
                                            VHSRequestDetail::create([
                                                "created_by" => $userId,
                                                "updated_by" => $userId,
                                                "vhs_request_id" => $existingRequest->id,
                                                "part_number" => $restockItem['part_number'],
                                                "part_description" => $restockItem['part_description'],
                                                "qty_request" => $restockItem['qty_request']
                                            ]);
                                        }
                                    }
                                } else {
                                    // Buat satu request baru untuk semua barang yang kekurangan stok
                                    $lastRequest = VHSRequest::whereRaw('vhs_number LIKE ?', ["%$site%"])
                                        ->orderByRaw('CAST(SUBSTRING_INDEX(vhs_number, "/", -1) AS UNSIGNED) DESC')
                                        ->first();
                                    $nextNumber = $lastRequest ? (int) substr(strrchr($lastRequest->vhs_number, "/"), 1) + 1 : 1;
                                    $newRequest = VHSRequest::create([
                                        "created_by" => $userId,
                                        "updated_by" => $userId,
                                        "request_reference" => $vhsRequest->request_reference,
                                        "customer_id" => $vhsRequest->customer_id,
                                        "request_by" => $vhsRequest->request_by,
                                        "vhs_number" => 'VHS/' . $site . '/' . $nextNumber,
                                        "request_date" => $vhsRequest->request_date,
                                        "available_status" => "No",
                                        "latest_status" => "Submitted",
                                        "work_location_id" => $workLocation
                                    ]);

                                    // Tambahkan semua item yang kekurangan stok ke request baru
                                    foreach ($restockItems as $restockItem) {
                                        VHSRequestDetail::create([
                                            "created_by" => $userId,
                                            "updated_by" => $userId,
                                            "vhs_request_id" => $newRequest->id,
                                            "part_number" => $restockItem['part_number'],
                                            "part_description" => $restockItem['part_description'],
                                            "qty_request" => $restockItem['qty_request']
                                        ]);
                                    }

                                    VHSRequestLog::create([
                                        "created_by" => $userId,
                                        "updated_by" => $userId,
                                        "vhs_request_id" => $newRequest->id,
                                        "status" => "Submitted"
                                    ]);
                                }
                            }
                        }

                        if (count($sufficientStockItems) == 0) {
                            $vhsRequest->delete();
                            $data['result'] = 'Failed to release';
                            $data['message'] = 'All items are out of stock';
                            return response()->json(['data' => $data], 500);
                        } else {
                            if (!array_key_exists(strval($plant), $this->convertValueToArray($salesGroup->value))) {
                                throw new \Exception("Work location is invalid!");
                            }

                            $salesOrder = '';
                            if ($vhsRequest->sales_order == null) {
                                // BAPI Create Sales Order
                                $order_header_in = array();
                                $order_header_inx = array();
                                $order_items_in = array();
                                $order_items_inx = array();
                                $order_partners = array();
                                $order_schedule_in = array();
                                $order_schedule_inx = array();

                                $error_log = "error:access function SAP (Create SO)";
                                $f = $c->getFunction('BAPI_SALESORDER_CREATEFROMDAT2');

                                // ORDER_HEADER_IN
                                $order_header_in = array(
                                    "DOC_TYPE" => $salesDocumentType->value,
                                    "SALES_ORG" => $salesOrganization->value,
                                    "DISTR_CHAN" => $this->convertValueToArray($distributionChannel->value)[array_keys($this->convertValueToArray($distributionChannel->value))[0]],
                                    "DIVISION" => $this->convertValueToArray($division->value)[array_keys($this->convertValueToArray($division->value))[1]],
                                    "SALES_GRP" => $this->convertValueToArray($salesGroup->value)[strval($plant)],
                                    "SALES_OFF" => $plant,
                                    "REQ_DATE_H" => date('Ymd', strtotime($reqDeliveryDate)),
                                    "PURCH_DATE" => date('Ymd', strtotime($custReferenceDate)),
                                    "INCOTERMS1" => array_keys($this->convertValueToArray($incoterm1->value))[0],
                                    "INCOTERMS2" => $workArea->code,
                                    "PMNTTRMS" => array_keys($this->convertValueToArray($paymentTerm->value))[0],
                                    "PRICE_DATE" => date('Ymd'),
                                    "CUST_GRP1" => array_keys($this->convertValueToArray($customerGroup1->value))[0],
                                    "PURCH_NO_C" => "PO VHS",
                                    "CURRENCY" => array_keys($this->convertValueToArray($documentCurrency->value))[0]
                                );

                                // ORDER_HEADER_INX
                                $order_header_inx = array(
                                    "UPDATEFLAG" => "I",
                                    "DOC_TYPE" => "X",
                                    "SALES_ORG" => "X",
                                    "DISTR_CHAN" => "X",
                                    "DIVISION" => "X",
                                    "SALES_GRP" => "X",
                                    "SALES_OFF" => "X",
                                    "REQ_DATE_H" => "X",
                                    "PURCH_DATE" => "X",
                                    "INCOTERMS1" => "X",
                                    "INCOTERMS2" => "X",
                                    "PMNTTRMS" => "X",
                                    "PRICE_DATE" => "X",
                                    "CUST_GRP1" => "X",
                                    "PURCH_NO_C" => "X",
                                    "CURRENCY" => "X"
                                );

                                // ORDER_PARTNERS
                                $pairs = explode("|", $partnerFunction->value);

                                // Ambil hanya elemen pertama dari setiap pasangan (misalnya "SP", "SH", dll.)
                                $keys = array_map(function ($pair) {
                                    return explode(":", $pair)[0];
                                }, $pairs);

                                $cust_no_pad = str_pad($customerStorage->customer->code, 10, "0", STR_PAD_LEFT);

                                foreach ($keys as $key) {
                                    if ($key == "SE" || $key == "VE") {
                                        $order_partners[] = array(
                                            "PARTN_ROLE" => $key,
                                            "PARTN_NUMB" => str_pad($salesEmployee, 10, "0", STR_PAD_LEFT)
                                        );
                                    } else if ($key == "S2") {
                                        $order_partners[] = array(
                                            "PARTN_ROLE" => $key,
                                            "PARTN_NUMB" => str_pad($salesEmployee2, 10, "0", STR_PAD_LEFT)
                                        );
                                    } else if ($key == "ZM") {
                                        $order_partners[] = array(
                                            "PARTN_ROLE" => $key,
                                            "PARTN_NUMB" => str_pad($marketingRepresentative, 10, "0", STR_PAD_LEFT)
                                        );
                                    } else {
                                        $order_partners[] = array(
                                            "PARTN_ROLE" => $key,
                                            "PARTN_NUMB" => $cust_no_pad,
                                        );
                                    }
                                }

                                $item_no = 10;

                                // ORDER ITEMS
                                $list_item = VHSRequestDetail::where('vhs_request_id', $id)->get();
                                foreach ($list_item as $item) {
                                    $item_no_pad = str_pad($item_no, 6, "0", STR_PAD_LEFT);

                                    $order_items_in[] = array(
                                        "ITM_NUMBER" => $item_no_pad,
                                        "MATERIAL" => $item['part_number'],
                                        "PLANT" => $plant,
                                        "STORE_LOC" => $customerStorage->storage_location,
                                        "TARGET_QTY" => $item['qty_request'],
                                        "TARGET_QU" => $this->convertValueToArray($targetQtyUom->value)[array_keys($this->convertValueToArray($targetQtyUom->value))[0]],
                                        "GROSS_WGHT" => 100,
                                        "NET_WEIGHT" => 100,
                                        "UNTOF_WGHT" => array_keys($this->convertValueToArray($weightUnit->value))[1],
                                        "SHIP_TYPE" => strval(array_keys($this->convertValueToArray($shippingType->value))[0]),
                                        "ROUTE" => $this->convertValueToArray($route->value)[$plant]
                                    );

                                    $order_items_inx[] = array(
                                        "ITM_NUMBER" => $item_no_pad,
                                        "MATERIAL" => "X",
                                        "PLANT" => "X",
                                        "STORE_LOC" => "X",
                                        "TARGET_QTY" => "X",
                                        "TARGET_QU" => "X",
                                        "GROSS_WGHT" => "X",
                                        "NET_WEIGHT" => "X",
                                        "UNTOF_WGHT" => "X",
                                        "SHIP_TYPE" => "X",
                                        "ROUTE" => "X"
                                    );

                                    $order_schedule_in[] = array(
                                        "ITM_NUMBER" => $item_no_pad,
                                        "REQ_QTY" => $item['qty_request']
                                    );

                                    $order_schedule_inx[] = array(
                                        "ITM_NUMBER" => $item_no_pad,
                                        "REQ_QTY" => "X"
                                    );

                                    VHSRequestDetail::where('id', $item['id'])->update(["item_no" => $item_no]);

                                    $item_no += 10;
                                }

                                $query = array(
                                    'ORDER_HEADER_IN' => $order_header_in,
                                    'ORDER_HEADER_INX' => $order_header_inx,
                                    'ORDER_ITEMS_IN' => $order_items_in,
                                    'ORDER_ITEMS_INX' => $order_items_inx,
                                    'ORDER_PARTNERS' => $order_partners,
                                    'ORDER_SCHEDULES_IN' => $order_schedule_in,
                                    'ORDER_SCHEDULES_INX' => $order_schedule_inx,
                                );

                                $result_query = $f->invoke($query);

                                $salesOrder = $result_query['SALESDOCUMENT'];

                                $error_log = "error:processing results (Create SO)";
                                if (strlen(trim($salesOrder)) != 0 && $salesOrder != null) {
                                    $f_commit = $c->getFunction('BAPI_TRANSACTION_COMMIT');
                                    $f_commit->invoke();
                                } else {
                                    $return = $result_query['RETURN'];
                                    $errorMessages = [];

                                    // Untuk mendapatkan list error message
                                    foreach ($return as $entry) {
                                        if ($entry['TYPE'] == 'E') {
                                            $errorMessages[] = trim($entry['MESSAGE']);
                                        }
                                    }

                                    if (!empty($errorMessages)) {
                                        $errorDetails = implode(', ', $errorMessages);
                                    } else {
                                        $errorDetails = 'Unknown error';
                                    }
                                    $data['result'] = $errorDetails;
                                    $data['message'] = $error_log;
                                    return response()->json(['data' => $data], 500);
                                }

                                $vhsRequest->update([
                                    'sales_order' => $salesOrder,
                                    'updated_by' => $userId
                                ]);
                            } else {
                                $salesOrder = $vhsRequest->sales_order;
                            }

                            $deliveryOrder = '';
                            if ($vhsRequest->delivery_order == null) {
                                // BAPI Create Delivery Order
                                $sales_order_items = array();

                                $error_log = "error:access function SAP (Create DO)";
                                $f = $c->getFunction('BAPI_OUTB_DELIVERY_CREATE_SLS');

                                $list_item = VHSRequestDetail::where('vhs_request_id', $id)->get();

                                foreach ($list_item as $item) {
                                    $sales_order_items[] = array(
                                        "REF_DOC" => $salesOrder,
                                        "REF_ITEM" => $item['item_no'],
                                        "DLV_QTY" => $item['qty_request'],
                                        "SALES_UNIT" => $this->convertValueToArray($targetQtyUom->value)[array_keys($this->convertValueToArray($targetQtyUom->value))[0]]
                                    );
                                }

                                $query = array(
                                    'SHIP_POINT' => $plant,
                                    'DUE_DATE' => date('Ymd', strtotime($reqDeliveryDate)),
                                    'SALES_ORDER_ITEMS' => $sales_order_items,
                                );

                                $result_query = $f->invoke($query);

                                $error_log = "error:processing results (Create DO)";
                                if (strlen(trim($result_query['DELIVERY'])) != 0 && $result_query['DELIVERY'] != null) {
                                    $f_commit = $c->getFunction('BAPI_TRANSACTION_COMMIT');
                                    $f_commit->invoke();
                                } else {
                                    $return = $result_query['RETURN'];
                                    $errorMessages = [];

                                    // Untuk mendapatkan list error message
                                    foreach ($return as $entry) {
                                        if ($entry['TYPE'] == 'E') {
                                            $errorMessages[] = trim($entry['MESSAGE']);
                                        }
                                    }

                                    if (!empty($errorMessages)) {
                                        $errorDetails = implode(', ', $errorMessages);
                                    } else {
                                        $errorDetails = 'Unknown error';
                                    }
                                    $data['result'] = $errorDetails;
                                    $data['message'] = $error_log;
                                    return response()->json(['data' => $data], 500);
                                }

                                $deliveryOrder = $result_query['DELIVERY'];

                                $vhsRequest->update([
                                    'delivery_order' => $deliveryOrder,
                                    'updated_by' => $userId
                                ]);
                            } else {
                                $deliveryOrder = $vhsRequest->delivery_order;
                            }

                            // Untuk mendapatkan warehouse number (LGNUM)
                            $error_log = "error:processing results (Get Warehouse Number)";
                            $f_likp = $c->getFunction('RFC_READ_TABLE');
                            $result_likp = $f_likp->invoke([
                                'QUERY_TABLE' => 'LIKP',
                                'DELIMITER' => '|',
                                'OPTIONS' => [
                                    [
                                        "TEXT" => "VBELN = '$deliveryOrder'"
                                    ]
                                ],
                                'FIELDS' => [
                                    [
                                        "FIELDNAME" => "LGNUM",
                                        "OFFSET" => "000000",
                                        "LENGTH" => "000003", //000000
                                        "TYPE" => "C",
                                        "FIELDTEXT" => "Warehouse Number / Warehouse Complex"
                                    ],
                                ]
                            ]);

                            if (count($result_likp['DATA']) == 0) {
                                $data['result'] = "Warehouse number not found";
                                $data['message'] = $error_log;
                                return response()->json(['data' => $data], 500);
                            }

                            $warehouseNumber = trim($result_likp['DATA'][0]["WA"]);

                            $transferOrder = '';
                            if ($vhsRequest->transfer_order == null) {

                                // BAPI Create Transfer Order
                                $error_log = "error:access function SAP (Create TO)";
                                $f = $c->getFunction('L_TO_CREATE_DN');

                                $query = array(
                                    'I_LGNUM' => $warehouseNumber,
                                    'I_VBELN' => $deliveryOrder,
                                    'I_COMMIT_WORK' => "X",
                                );

                                $result_query = $f->invoke($query);

                                $error_log = "error:processing results (Create TO)";
                                if (trim($result_query['E_TANUM']) == '' || $result_query['E_TANUM'] == null) {
                                    $return = $result_query['RETURN'];
                                    $errorMessages = [];

                                    // Untuk mendapatkan list error message
                                    foreach ($return as $entry) {
                                        if ($entry['TYPE'] == 'E') {
                                            $errorMessages[] = trim($entry['MESSAGE']);
                                        }
                                    }

                                    if (!empty($errorMessages)) {
                                        $errorDetails = implode(', ', $errorMessages);
                                    } else {
                                        $errorDetails = 'Unknown error';
                                    }
                                    $data['result'] = $errorDetails;
                                    $data['message'] = $error_log;
                                    return response()->json(['data' => $data], 500);
                                }

                                $transferOrder = $result_query['E_TANUM'];

                                $vhsRequest->update([
                                    'transfer_order' => $transferOrder,
                                    'updated_by' => $userId
                                ]);
                            } else {
                                $transferOrder = $vhsRequest->transfer_order;
                            }

                            // Untuk mengecek apakah sudah Confirm TO
                            $error_log = "error:processing results (Check Confirm TO)";
                            $f_ltap = $c->getFunction('RFC_READ_TABLE');
                            $result_ltap = $f_ltap->invoke([
                                'QUERY_TABLE' => 'LTAP',
                                'DELIMITER' => '|',
                                'OPTIONS' => [
                                    [
                                        "TEXT" => "LGNUM = '$warehouseNumber' AND TANUM = '$transferOrder'"
                                    ]
                                ],
                                'FIELDS' => [
                                    [
                                        "FIELDNAME" => "PQUIT",
                                        "OFFSET" => "000000",
                                        "LENGTH" => "000001", //000000
                                        "TYPE" => "C",
                                        "FIELDTEXT" => "Indicator: confirmation complete"
                                    ],
                                ]
                            ]);

                            $checkConfirmTO = trim($result_ltap['DATA'][0]["WA"]);

                            if ($checkConfirmTO != "X") {
                                // BAPI Confirm Transfer Order
                                $t_ltap_conf = array();

                                $error_log = "error:access function SAP (Confirm TO)";
                                $f = $c->getFunction('L_TO_CONFIRM');

                                // Jika Picking Quantity = Deliv Quantity
                                $query = array(
                                    'I_LGNUM' => $warehouseNumber,
                                    'I_TANUM' => $transferOrder,
                                    'I_SQUIT' => "X",
                                    'I_COMMIT_WORK' => "X",
                                );

                                // // Jika Picking Quantity tidak sama dengan Deliv Quantity
                                // foreach ($list_item as $item) {
                                //     $t_ltap_conf[] = array(
                                //         "TANUM" => $transferOrder,
                                //         "TAPOS" => str_pad($item['item_no'] / 10, 4, "0", STR_PAD_LEFT),
                                //         "NISTA" => $item['qty_request'],
                                //         "NDIFA" => $item['qty_request'],
                                //         "ALTME" => $this->convertValueToArray($targetQtyUom->value)[array_keys($this->convertValueToArray($targetQtyUom->value))[0]]
                                //     );
                                // }

                                // $query = array(
                                //     'I_LGNUM' => $warehouseNumber,
                                //     'I_TANUM' => $transferOrder,
                                //     'I_COMMIT_WORK' => "X",
                                //     'T_LTAP_CONF' => $t_ltap_conf
                                // );

                                $result_query = $f->invoke($query);
                            }

                            // Untuk mengecek apakah sudah Post GI
                            $error_log = "error:processing results (Check Post GI)";
                            $f_vbfa = $c->getFunction('RFC_READ_TABLE');
                            $result_vbfa = $f_vbfa->invoke([
                                'QUERY_TABLE' => 'VBFA',
                                'DELIMITER' => '|',
                                'OPTIONS' => [
                                    [
                                        "TEXT" => "VBELV = '$deliveryOrder' AND POSNV = 10 AND VBTYP_V = 'J' AND VBTYP_N = 'R'"
                                    ]
                                ]
                            ]);

                            $checkPostGI = isset($result_vbfa['DATA'][0]["WA"]);

                            if (!$checkPostGI) {
                                // BAPI Post Goods Issue
                                $vbkok_wa = array();

                                $error_log = "error:access function SAP (Post GI)";
                                $f = $c->getFunction('WS_DELIVERY_UPDATE');

                                $vbkok_wa = array(
                                    "VBELN_VL" => $deliveryOrder,
                                    "WABUC" => "X",
                                    "WADAT_IST" => date('Ymd')
                                );

                                $query = array(
                                    'VBKOK_WA' => $vbkok_wa,
                                    'COMMIT' => "X",
                                    'DELIVERY' => $deliveryOrder
                                );

                                $result_query = $f->invoke($query);
                            }

                            // Get amount
                            $f_vbak = $c->getFunction('RFC_READ_TABLE');
                            $result_vbak = $f_vbak->invoke([
                                'QUERY_TABLE' => 'VBAK',
                                'DELIMITER' => '|',
                                'OPTIONS' => [
                                    [
                                        "TEXT" => "VBELN = '$salesOrder'"
                                    ]
                                ],
                                'FIELDS' => [
                                    [
                                        "FIELDNAME" => "NETWR",
                                        "OFFSET" => "000000",
                                        "LENGTH" => "000015", //000000
                                        "TYPE" => "C",
                                        "FIELDTEXT" => "Net Value of the Sales Order in Document Currency"
                                    ],
                                ]
                            ]);

                            $amount = trim($result_vbak['DATA'][0]["WA"]) * 100;

                            // Update status menjadi Released
                            $vhsRequest->update([
                                'latest_status' => 'Released',
                                'amount' => $amount,
                                'updated_by' => $userId
                            ]);

                            VHSRequestLog::create([
                                "created_by" => $userId,
                                "updated_by" => $userId,
                                "vhs_request_id" => $request->id,
                                "status" => "Released"
                            ]);

                            $data['result'] = NULL;
                            $data['message'] = 'Request released successfully.';
                            $statusCode = 200;
                        }
                    } else {
                        if (!array_key_exists(strval($plant), $this->convertValueToArray($salesGroup->value))) {
                            throw new \Exception("Work location is invalid!");
                        }

                        $salesOrder = '';
                        if ($vhsRequest->sales_order == null) {
                            // BAPI Create Sales Order
                            $order_header_in = array();
                            $order_header_inx = array();
                            $order_items_in = array();
                            $order_items_inx = array();
                            $order_partners = array();
                            $order_schedule_in = array();
                            $order_schedule_inx = array();

                            $error_log = "error:access function SAP (Create SO)";
                            $f = $c->getFunction('BAPI_SALESORDER_CREATEFROMDAT2');

                            // ORDER_HEADER_IN
                            $order_header_in = array(
                                "DOC_TYPE" => $salesDocumentType->value,
                                "SALES_ORG" => $salesOrganization->value,
                                "DISTR_CHAN" => $this->convertValueToArray($distributionChannel->value)[array_keys($this->convertValueToArray($distributionChannel->value))[0]],
                                "DIVISION" => $this->convertValueToArray($division->value)[array_keys($this->convertValueToArray($division->value))[1]],
                                "SALES_GRP" => $this->convertValueToArray($salesGroup->value)[strval($plant)],
                                "SALES_OFF" => $plant,
                                "REQ_DATE_H" => date('Ymd', strtotime($reqDeliveryDate)),
                                "PURCH_DATE" => date('Ymd', strtotime($custReferenceDate)),
                                "INCOTERMS1" => array_keys($this->convertValueToArray($incoterm1->value))[0],
                                "INCOTERMS2" => $workArea->code,
                                "PMNTTRMS" => array_keys($this->convertValueToArray($paymentTerm->value))[0],
                                "PRICE_DATE" => date('Ymd'),
                                "CUST_GRP1" => array_keys($this->convertValueToArray($customerGroup1->value))[0],
                                "PURCH_NO_C" => "PO VHS",
                                "CURRENCY" => array_keys($this->convertValueToArray($documentCurrency->value))[0]
                            );

                            // ORDER_HEADER_INX
                            $order_header_inx = array(
                                "UPDATEFLAG" => "I",
                                "DOC_TYPE" => "X",
                                "SALES_ORG" => "X",
                                "DISTR_CHAN" => "X",
                                "DIVISION" => "X",
                                "SALES_GRP" => "X",
                                "SALES_OFF" => "X",
                                "REQ_DATE_H" => "X",
                                "PURCH_DATE" => "X",
                                "INCOTERMS1" => "X",
                                "INCOTERMS2" => "X",
                                "PMNTTRMS" => "X",
                                "PRICE_DATE" => "X",
                                "CUST_GRP1" => "X",
                                "PURCH_NO_C" => "X",
                                "CURRENCY" => "X"
                            );

                            // ORDER_PARTNERS
                            $pairs = explode("|", $partnerFunction->value);

                            // Ambil hanya elemen pertama dari setiap pasangan (misalnya "SP", "SH", dll.)
                            $keys = array_map(function ($pair) {
                                return explode(":", $pair)[0];
                            }, $pairs);

                            $cust_no_pad = str_pad($customerStorage->customer->code, 10, "0", STR_PAD_LEFT);

                            foreach ($keys as $key) {
                                if ($key == "SE" || $key == "VE") {
                                    $order_partners[] = array(
                                        "PARTN_ROLE" => $key,
                                        "PARTN_NUMB" => str_pad($salesEmployee, 10, "0", STR_PAD_LEFT)
                                    );
                                } else if ($key == "S2") {
                                    $order_partners[] = array(
                                        "PARTN_ROLE" => $key,
                                        "PARTN_NUMB" => str_pad($salesEmployee2, 10, "0", STR_PAD_LEFT)
                                    );
                                } else if ($key == "ZM") {
                                    $order_partners[] = array(
                                        "PARTN_ROLE" => $key,
                                        "PARTN_NUMB" => str_pad($marketingRepresentative, 10, "0", STR_PAD_LEFT)
                                    );
                                } else {
                                    $order_partners[] = array(
                                        "PARTN_ROLE" => $key,
                                        "PARTN_NUMB" => $cust_no_pad,
                                    );
                                }
                            }

                            $item_no = 10;

                            // ORDER ITEMS
                            $list_item = VHSRequestDetail::where('vhs_request_id', $id)->get();
                            foreach ($list_item as $item) {
                                $item_no_pad = str_pad($item_no, 6, "0", STR_PAD_LEFT);

                                $order_items_in[] = array(
                                    "ITM_NUMBER" => $item_no_pad,
                                    "MATERIAL" => $item['part_number'],
                                    "PLANT" => $plant,
                                    "STORE_LOC" => $customerStorage->storage_location,
                                    "TARGET_QTY" => $item['qty_request'],
                                    "TARGET_QU" => $this->convertValueToArray($targetQtyUom->value)[array_keys($this->convertValueToArray($targetQtyUom->value))[0]],
                                    "GROSS_WGHT" => 100,
                                    "NET_WEIGHT" => 100,
                                    "UNTOF_WGHT" => array_keys($this->convertValueToArray($weightUnit->value))[1],
                                    "SHIP_TYPE" => strval(array_keys($this->convertValueToArray($shippingType->value))[0]),
                                    "ROUTE" => $this->convertValueToArray($route->value)[$plant]
                                );

                                $order_items_inx[] = array(
                                    "ITM_NUMBER" => $item_no_pad,
                                    "MATERIAL" => "X",
                                    "PLANT" => "X",
                                    "STORE_LOC" => "X",
                                    "TARGET_QTY" => "X",
                                    "TARGET_QU" => "X",
                                    "GROSS_WGHT" => "X",
                                    "NET_WEIGHT" => "X",
                                    "UNTOF_WGHT" => "X",
                                    "SHIP_TYPE" => "X",
                                    "ROUTE" => "X"
                                );

                                $order_schedule_in[] = array(
                                    "ITM_NUMBER" => $item_no_pad,
                                    "REQ_QTY" => $item['qty_request']
                                );

                                $order_schedule_inx[] = array(
                                    "ITM_NUMBER" => $item_no_pad,
                                    "REQ_QTY" => "X"
                                );

                                VHSRequestDetail::where('id', $item['id'])->update(["item_no" => $item_no]);

                                $item_no += 10;
                            }

                            $query = array(
                                'ORDER_HEADER_IN' => $order_header_in,
                                'ORDER_HEADER_INX' => $order_header_inx,
                                'ORDER_ITEMS_IN' => $order_items_in,
                                'ORDER_ITEMS_INX' => $order_items_inx,
                                'ORDER_PARTNERS' => $order_partners,
                                'ORDER_SCHEDULES_IN' => $order_schedule_in,
                                'ORDER_SCHEDULES_INX' => $order_schedule_inx,
                            );

                            $result_query = $f->invoke($query);

                            $salesOrder = $result_query['SALESDOCUMENT'];

                            $error_log = "error:processing results (Create SO)";
                            if (strlen(trim($salesOrder)) != 0 && $salesOrder != null) {
                                $f_commit = $c->getFunction('BAPI_TRANSACTION_COMMIT');
                                $f_commit->invoke();
                            } else {
                                $return = $result_query['RETURN'];
                                $errorMessages = [];

                                // Untuk mendapatkan list error message
                                foreach ($return as $entry) {
                                    if ($entry['TYPE'] == 'E') {
                                        $errorMessages[] = trim($entry['MESSAGE']);
                                    }
                                }

                                if (!empty($errorMessages)) {
                                    $errorDetails = implode(', ', $errorMessages);
                                } else {
                                    $errorDetails = 'Unknown error';
                                }
                                $data['result'] = $errorDetails;
                                $data['message'] = $error_log;
                                return response()->json(['data' => $data], 500);
                            }

                            $vhsRequest->update([
                                'sales_order' => $salesOrder,
                                'updated_by' => $userId
                            ]);
                        } else {
                            $salesOrder = $vhsRequest->sales_order;
                        }

                        $deliveryOrder = '';
                        if ($vhsRequest->delivery_order == null) {
                            // BAPI Create Delivery Order
                            $sales_order_items = array();

                            $error_log = "error:access function SAP (Create DO)";
                            $f = $c->getFunction('BAPI_OUTB_DELIVERY_CREATE_SLS');

                            $list_item = VHSRequestDetail::where('vhs_request_id', $id)->get();

                            foreach ($list_item as $item) {
                                $sales_order_items[] = array(
                                    "REF_DOC" => $salesOrder,
                                    "REF_ITEM" => $item['item_no'],
                                    "DLV_QTY" => $item['qty_request'],
                                    "SALES_UNIT" => $this->convertValueToArray($targetQtyUom->value)[array_keys($this->convertValueToArray($targetQtyUom->value))[0]]
                                );
                            }

                            $query = array(
                                'SHIP_POINT' => $plant,
                                'DUE_DATE' => date('Ymd', strtotime($reqDeliveryDate)),
                                'SALES_ORDER_ITEMS' => $sales_order_items,
                            );

                            $result_query = $f->invoke($query);

                            $error_log = "error:processing results (Create DO)";
                            if (strlen(trim($result_query['DELIVERY'])) != 0 && $result_query['DELIVERY'] != null) {
                                $f_commit = $c->getFunction('BAPI_TRANSACTION_COMMIT');
                                $f_commit->invoke();
                            } else {
                                $return = $result_query['RETURN'];
                                $errorMessages = [];

                                // Untuk mendapatkan list error message
                                foreach ($return as $entry) {
                                    if ($entry['TYPE'] == 'E') {
                                        $errorMessages[] = trim($entry['MESSAGE']);
                                    }
                                }

                                if (!empty($errorMessages)) {
                                    $errorDetails = implode(', ', $errorMessages);
                                } else {
                                    $errorDetails = 'Unknown error';
                                }
                                $data['result'] = $errorDetails;
                                $data['message'] = $error_log;
                                return response()->json(['data' => $data], 500);
                            }

                            $deliveryOrder = $result_query['DELIVERY'];

                            $vhsRequest->update([
                                'delivery_order' => $deliveryOrder,
                                'updated_by' => $userId
                            ]);
                        } else {
                            $deliveryOrder = $vhsRequest->delivery_order;
                        }

                        // Untuk mendapatkan warehouse number (LGNUM)
                        $error_log = "error:processing results (Get Warehouse Number)";
                        $f_likp = $c->getFunction('RFC_READ_TABLE');
                        $result_likp = $f_likp->invoke([
                            'QUERY_TABLE' => 'LIKP',
                            'DELIMITER' => '|',
                            'OPTIONS' => [
                                [
                                    "TEXT" => "VBELN = '$deliveryOrder'"
                                ]
                            ],
                            'FIELDS' => [
                                [
                                    "FIELDNAME" => "LGNUM",
                                    "OFFSET" => "000000",
                                    "LENGTH" => "000003", //000000
                                    "TYPE" => "C",
                                    "FIELDTEXT" => "Warehouse Number / Warehouse Complex"
                                ],
                            ]
                        ]);

                        if (count($result_likp['DATA']) == 0) {
                            $data['result'] = "Warehouse number not found";
                            $data['message'] = $error_log;
                            return response()->json(['data' => $data], 500);
                        }

                        $warehouseNumber = trim($result_likp['DATA'][0]["WA"]);

                        $transferOrder = '';
                        if ($vhsRequest->transfer_order == null) {

                            // BAPI Create Transfer Order
                            $error_log = "error:access function SAP (Create TO)";
                            $f = $c->getFunction('L_TO_CREATE_DN');

                            $query = array(
                                'I_LGNUM' => $warehouseNumber,
                                'I_VBELN' => $deliveryOrder,
                                'I_COMMIT_WORK' => "X",
                            );

                            $result_query = $f->invoke($query);

                            $error_log = "error:processing results (Create TO)";
                            if (trim($result_query['E_TANUM']) == '' || $result_query['E_TANUM'] == null) {
                                $return = $result_query['RETURN'];
                                $errorMessages = [];

                                // Untuk mendapatkan list error message
                                foreach ($return as $entry) {
                                    if ($entry['TYPE'] == 'E') {
                                        $errorMessages[] = trim($entry['MESSAGE']);
                                    }
                                }

                                if (!empty($errorMessages)) {
                                    $errorDetails = implode(', ', $errorMessages);
                                } else {
                                    $errorDetails = 'Unknown error';
                                }
                                $data['result'] = $errorDetails;
                                $data['message'] = $error_log;
                                return response()->json(['data' => $data], 500);
                            }

                            $transferOrder = $result_query['E_TANUM'];

                            $vhsRequest->update([
                                'transfer_order' => $transferOrder,
                                'updated_by' => $userId
                            ]);
                        } else {
                            $transferOrder = $vhsRequest->transfer_order;
                        }

                        // Untuk mengecek apakah sudah Confirm TO
                        $error_log = "error:processing results (Check Confirm TO)";
                        $f_ltap = $c->getFunction('RFC_READ_TABLE');
                        $result_ltap = $f_ltap->invoke([
                            'QUERY_TABLE' => 'LTAP',
                            'DELIMITER' => '|',
                            'OPTIONS' => [
                                [
                                    "TEXT" => "LGNUM = '$warehouseNumber' AND TANUM = '$transferOrder'"
                                ]
                            ],
                            'FIELDS' => [
                                [
                                    "FIELDNAME" => "PQUIT",
                                    "OFFSET" => "000000",
                                    "LENGTH" => "000001", //000000
                                    "TYPE" => "C",
                                    "FIELDTEXT" => "Indicator: confirmation complete"
                                ],
                            ]
                        ]);

                        $checkConfirmTO = trim($result_ltap['DATA'][0]["WA"]);

                        if ($checkConfirmTO != "X") {
                            // BAPI Confirm Transfer Order
                            $t_ltap_conf = array();

                            $error_log = "error:access function SAP (Confirm TO)";
                            $f = $c->getFunction('L_TO_CONFIRM');

                            // Jika Picking Quantity = Deliv Quantity
                            $query = array(
                                'I_LGNUM' => $warehouseNumber,
                                'I_TANUM' => $transferOrder,
                                'I_SQUIT' => "X",
                                'I_COMMIT_WORK' => "X",
                            );

                            // // Jika Picking Quantity tidak sama dengan Deliv Quantity
                            // foreach ($list_item as $item) {
                            //     $t_ltap_conf[] = array(
                            //         "TANUM" => $transferOrder,
                            //         "TAPOS" => str_pad($item['item_no'] / 10, 4, "0", STR_PAD_LEFT),
                            //         "NISTA" => $item['qty_request'],
                            //         "NDIFA" => $item['qty_request'],
                            //         "ALTME" => $this->convertValueToArray($targetQtyUom->value)[array_keys($this->convertValueToArray($targetQtyUom->value))[0]]
                            //     );
                            // }

                            // $query = array(
                            //     'I_LGNUM' => $warehouseNumber,
                            //     'I_TANUM' => $transferOrder,
                            //     'I_COMMIT_WORK' => "X",
                            //     'T_LTAP_CONF' => $t_ltap_conf
                            // );

                            $result_query = $f->invoke($query);
                        }

                        // Untuk mengecek apakah sudah Post GI
                        $error_log = "error:processing results (Check Post GI)";
                        $f_vbfa = $c->getFunction('RFC_READ_TABLE');
                        $result_vbfa = $f_vbfa->invoke([
                            'QUERY_TABLE' => 'VBFA',
                            'DELIMITER' => '|',
                            'OPTIONS' => [
                                [
                                    "TEXT" => "VBELV = '$deliveryOrder' AND POSNV = 10 AND VBTYP_V = 'J' AND VBTYP_N = 'R'"
                                ]
                            ]
                        ]);

                        $checkPostGI = isset($result_vbfa['DATA'][0]["WA"]);

                        if (!$checkPostGI) {
                            // BAPI Post Goods Issue
                            $vbkok_wa = array();

                            $error_log = "error:access function SAP (Post GI)";
                            $f = $c->getFunction('WS_DELIVERY_UPDATE');

                            $vbkok_wa = array(
                                "VBELN_VL" => $deliveryOrder,
                                "WABUC" => "X",
                                "WADAT_IST" => date('Ymd')
                            );

                            $query = array(
                                'VBKOK_WA' => $vbkok_wa,
                                'COMMIT' => "X",
                                'DELIVERY' => $deliveryOrder
                            );

                            $result_query = $f->invoke($query);
                        }

                        // Get amount
                        $f_vbak = $c->getFunction('RFC_READ_TABLE');
                        $result_vbak = $f_vbak->invoke([
                            'QUERY_TABLE' => 'VBAK',
                            'DELIMITER' => '|',
                            'OPTIONS' => [
                                [
                                    "TEXT" => "VBELN = '$salesOrder'"
                                ]
                            ],
                            'FIELDS' => [
                                [
                                    "FIELDNAME" => "NETWR",
                                    "OFFSET" => "000000",
                                    "LENGTH" => "000015", //000000
                                    "TYPE" => "C",
                                    "FIELDTEXT" => "Net Value of the Sales Order in Document Currency"
                                ],
                            ]
                        ]);

                        $amount = trim($result_vbak['DATA'][0]["WA"]) * 100;

                        // Update status menjadi Released
                        $vhsRequest->update([
                            'latest_status' => 'Released',
                            'amount' => $amount,
                            'updated_by' => $userId
                        ]);

                        VHSRequestLog::create([
                            "created_by" => $userId,
                            "updated_by" => $userId,
                            "vhs_request_id" => $request->id,
                            "status" => "Released"
                        ]);

                        $data['result'] = NULL;
                        $data['message'] = 'Request released successfully.';
                        $statusCode = 200;
                    }
                } catch (SapException $ex) {
                    $data['result'] = $ex->getErrorInfo()["key"] . ": " . $ex->getErrorInfo()["message"];
                    $data['message'] = $error_log;
                    $statusCode = 500;
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
                $statusCode = 401;
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
            $statusCode = 401;
        }
        return response()->json(['data' => $data], $statusCode);
    }

    public function bulkRelease(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $userId = $auth->userId;
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                // Check organization assignments
                $workLocation = $data_user['findOra']->work_location_id;

                $parameter = $request->all();

                $requests = $parameter['requests'];
                $results = []; // Array untuk menyimpan hasil proses setiap request
                $releaseBody = array();

                foreach ($requests as $request) {
                    try {
                        $vhsRequest = VHSRequest::with('details')->where('id', $request["id"])
                            ->where('available_status', 'Yes')
                            ->where('latest_status', 'Submitted')
                            ->first();

                        if (!$vhsRequest) {
                            throw new \Exception("Request with ID " . $request["id"] . " not found or not in the correct status.");
                        }

                        if ($workLocation != $vhsRequest->work_location_id) {
                            throw new \Exception("You are not allowed to access this data");
                        }

                        $releaseBody = array(
                            "reqDeliveryDate" => $request["reqDeliveryDate"],
                            "custReferenceDate" => $request["custReferenceDate"],
                            "salesEmployee" => $request["salesEmployee"],
                            "salesEmployee2" => $request["salesEmployee2"],
                            "marketingRepresentative" => $request["marketingRepresentative"]
                        );

                        $attachment = $vhsRequest->attachment;

                        if ($attachment == null) {
                            throw new \Exception("Please upload attachment file first before release!");
                        }

                        $filePath = app()->basePath("public/uploads/vhs/$attachment");

                        if (!file_exists($filePath)) {
                            throw new \Exception("No attachment in storage found, please reupload the file!");
                        }

                        $customerStorage = CustomerStorage::where('customer_id', $vhsRequest->customer_id)
                            ->where('work_locations_id', $workLocation)
                            ->with('workLocation')
                            ->with('customer')
                            ->first();
                        $site = $customerStorage->workLocation->code;

                        $sname = strtolower($customerStorage->workLocation->sname);
                        $plant = preg_match('/^\d+/', $sname, $matches) ? $matches[0] : 0;

                        $workArea = WorkArea::where('work_location_id', $customerStorage->work_locations_id)->first();

                        $salesDocumentType = SystemConfig::where('id', 53)->first();
                        $salesOrganization = SystemConfig::where('id', 54)->first();
                        $distributionChannel = SystemConfig::where('id', 55)->first();
                        $division = SystemConfig::where('id', 56)->first();
                        $salesGroup = SystemConfig::where('id', 57)->first();
                        $incoterm1 = SystemConfig::where('id', 58)->first();
                        $paymentTerm = SystemConfig::where('id', 59)->first();
                        $customerGroup1 = SystemConfig::where('id', 60)->first();
                        $documentCurrency = SystemConfig::where('id', 61)->first();
                        $targetQtyUom = SystemConfig::where('id', 62)->first();
                        $weightUnit = SystemConfig::where('id', 62)->first();
                        $shippingType = SystemConfig::where('id', 63)->first();
                        $partnerFunction = SystemConfig::where('id', 64)->first();
                        $route = SystemConfig::where('id', 65)->first();
                        $checkRule = SystemConfig::where('id', 66)->first();

                        // Buat koneksi ke SAP
                        $error_log = "error:import resource SAP config";
                        $config = [
                            'ashost' => env('SAP_AHOST'),
                            'sysnr' => env('SAP_SYSNR'),
                            'client' => env('SAP_CLIENT'),
                            'user' => env('SAP_USER'),
                            'passwd' => env('SAP_PASSWORD'),
                            'trace' => SapConnection::TRACE_LEVEL_OFF,
                        ];

                        $error_log = "error:create connection SAP";
                        try {
                            $options = ['use_function_desc_cache' => false];
                            $c = new SapConnection($config, $options);

                            if ($vhsRequest->sales_order == null) {
                                $error_log = "error:access function SAP (Check Stock)";
                                $f = $c->getFunction('BAPI_MATERIAL_AVAILABILITY');

                                // Cek stok barang di SAP dan hitung stok yang mencukupi
                                $sufficientStockItems = [];
                                $insufficientStockItems = [];
                                foreach ($vhsRequest->details as $item) {
                                    $result = $f->invoke([
                                        'PLANT' => strval($plant),
                                        'MATERIAL' => strval($item->part_number),
                                        'UNIT' => array_keys($this->convertValueToArray($weightUnit->value))[0],
                                        'CHECK_RULE' => array_keys($this->convertValueToArray($checkRule->value))[0],
                                        'STGE_LOC' => strval($customerStorage->storage_location)
                                    ]);

                                    $availableStock = $result['WMDVEX'][0]['COM_QTY'];
                                    if ($availableStock >= $item->qty_request) {
                                        $sufficientStockItems[] = $item;
                                    } else {
                                        $insufficientStockItems[] = [
                                            'item' => $item,
                                            'availableStock' => $availableStock
                                        ];
                                    }
                                }

                                // Jika ada item yang stoknya tidak mencukupi
                                if (count($insufficientStockItems) > 0) {
                                    // Buat array untuk menyimpan detail barang yang membutuhkan restock
                                    $restockItems = array();

                                    foreach ($insufficientStockItems as $insufficientItem) {
                                        $item = $insufficientItem['item'];
                                        $oldQty = $item->qty_request;
                                        $availableStock = $insufficientItem['availableStock'];

                                        // Update detail request dengan stok yang tersedia
                                        if ($availableStock > 0) {
                                            $item->qty_request = $availableStock;
                                            $item->save();
                                            $sufficientStockItems[] = $item;
                                        }

                                        // Hitung sisa jumlah yang tidak terpenuhi
                                        $remainingQty = $oldQty - $availableStock;
                                        if ($remainingQty > 0) {
                                            // Tambahkan item yang membutuhkan restock ke dalam array
                                            $restockItems[] = array(
                                                "part_number" => $item->part_number,
                                                "part_description" => $item->part_description,
                                                "qty_request" => $remainingQty
                                            );
                                        }

                                        // Jika stok benar-benar 0, hapus item dari request yang available
                                        if ($availableStock <= 0) {
                                            $item->delete();
                                        }
                                    }

                                    // Jika ada barang yang perlu direquest ulang
                                    if (count($restockItems) > 0) {
                                        // Cek apakah sudah ada request dengan request_reference yang sama dan status 'No'
                                        $existingRequest = VHSRequest::where('request_reference', $vhsRequest->request_reference)
                                            ->where('available_status', 'No')
                                            ->first();

                                        if ($existingRequest) {
                                            // Tambahkan ke jumlah item yang tidak tersedia jika request sudah ada
                                            foreach ($restockItems as $restockItem) {
                                                $existingDetail = VHSRequestDetail::where('vhs_request_id', $existingRequest->id)
                                                    ->where('part_number', $restockItem['part_number'])
                                                    ->first();

                                                if ($existingDetail) {
                                                    $existingDetail->qty_request += $restockItem['qty_request'];
                                                    $existingDetail->save();
                                                } else {
                                                    VHSRequestDetail::create([
                                                        "created_by" => $userId,
                                                        "updated_by" => $userId,
                                                        "vhs_request_id" => $existingRequest->id,
                                                        "part_number" => $restockItem['part_number'],
                                                        "part_description" => $restockItem['part_description'],
                                                        "qty_request" => $restockItem['qty_request']
                                                    ]);
                                                }
                                            }
                                        } else {
                                            // Buat satu request baru untuk semua barang yang kekurangan stok
                                            $lastRequest = VHSRequest::whereRaw('vhs_number LIKE ?', ["%$site%"])
                                                ->orderByRaw('CAST(SUBSTRING_INDEX(vhs_number, "/", -1) AS UNSIGNED) DESC')
                                                ->first();
                                            $nextNumber = $lastRequest ? (int) substr(strrchr($lastRequest->vhs_number, "/"), 1) + 1 : 1;
                                            $newRequest = VHSRequest::create([
                                                "created_by" => $userId,
                                                "updated_by" => $userId,
                                                "request_reference" => $vhsRequest->request_reference,
                                                "customer_id" => $vhsRequest->customer_id,
                                                "request_by" => $vhsRequest->request_by,
                                                "vhs_number" => 'VHS/' . $site . '/' . $nextNumber,
                                                "request_date" => $vhsRequest->request_date,
                                                "available_status" => "No",
                                                "latest_status" => "Submitted",
                                                "work_location_id" => $workLocation
                                            ]);

                                            // Tambahkan semua item yang kekurangan stok ke request baru
                                            foreach ($restockItems as $restockItem) {
                                                VHSRequestDetail::create([
                                                    "created_by" => $userId,
                                                    "updated_by" => $userId,
                                                    "vhs_request_id" => $newRequest->id,
                                                    "part_number" => $restockItem['part_number'],
                                                    "part_description" => $restockItem['part_description'],
                                                    "qty_request" => $restockItem['qty_request']
                                                ]);
                                            }

                                            VHSRequestLog::create([
                                                "created_by" => $userId,
                                                "updated_by" => $userId,
                                                "vhs_request_id" => $newRequest->id,
                                                "status" => "Submitted"
                                            ]);
                                        }
                                    }
                                }

                                if (count($sufficientStockItems) == 0) {
                                    $vhsRequest->delete();
                                    $results[] = [
                                        'result' => 'Failed to release',
                                        'message' => 'All items are out of stock'
                                    ];
                                } else {
                                    if (!array_key_exists(strval($plant), $this->convertValueToArray($salesGroup->value))) {
                                        throw new \Exception("Work location is invalid!");
                                    }

                                    $salesOrder = '';
                                    if ($vhsRequest->sales_order == null) {
                                        // BAPI Create Sales Order
                                        $order_header_in = array();
                                        $order_header_inx = array();
                                        $order_items_in = array();
                                        $order_items_inx = array();
                                        $order_partners = array();
                                        $order_schedule_in = array();
                                        $order_schedule_inx = array();

                                        $error_log = "error:access function SAP (Create SO)";
                                        $f = $c->getFunction('BAPI_SALESORDER_CREATEFROMDAT2');

                                        // ORDER_HEADER_IN
                                        $order_header_in = array(
                                            "DOC_TYPE" => $salesDocumentType->value,
                                            "SALES_ORG" => $salesOrganization->value,
                                            "DISTR_CHAN" => $this->convertValueToArray($distributionChannel->value)[array_keys($this->convertValueToArray($distributionChannel->value))[0]],
                                            "DIVISION" => $this->convertValueToArray($division->value)[array_keys($this->convertValueToArray($division->value))[1]],
                                            "SALES_GRP" => $this->convertValueToArray($salesGroup->value)[strval($plant)],
                                            "SALES_OFF" => $plant,
                                            "REQ_DATE_H" => date('Ymd', strtotime($request["reqDeliveryDate"])),
                                            "PURCH_DATE" => date('Ymd', strtotime($request["custReferenceDate"])),
                                            "INCOTERMS1" => array_keys($this->convertValueToArray($incoterm1->value))[0],
                                            "INCOTERMS2" => $workArea->code,
                                            "PMNTTRMS" => array_keys($this->convertValueToArray($paymentTerm->value))[0],
                                            "PRICE_DATE" => date('Ymd'),
                                            "CUST_GRP1" => array_keys($this->convertValueToArray($customerGroup1->value))[0],
                                            "PURCH_NO_C" => "PO VHS",
                                            "CURRENCY" => array_keys($this->convertValueToArray($documentCurrency->value))[0]
                                        );

                                        // ORDER_HEADER_INX
                                        $order_header_inx = array(
                                            "UPDATEFLAG" => "I",
                                            "DOC_TYPE" => "X",
                                            "SALES_ORG" => "X",
                                            "DISTR_CHAN" => "X",
                                            "DIVISION" => "X",
                                            "SALES_GRP" => "X",
                                            "SALES_OFF" => "X",
                                            "REQ_DATE_H" => "X",
                                            "PURCH_DATE" => "X",
                                            "INCOTERMS1" => "X",
                                            "INCOTERMS2" => "X",
                                            "PMNTTRMS" => "X",
                                            "PRICE_DATE" => "X",
                                            "CUST_GRP1" => "X",
                                            "PURCH_NO_C" => "X",
                                            "CURRENCY" => "X"
                                        );

                                        // ORDER_PARTNERS
                                        $pairs = explode("|", $partnerFunction->value);

                                        // Ambil hanya elemen pertama dari setiap pasangan (misalnya "SP", "SH", dll.)
                                        $keys = array_map(function ($pair) {
                                            return explode(":", $pair)[0];
                                        }, $pairs);

                                        $cust_no_pad = str_pad($customerStorage->customer->code, 10, "0", STR_PAD_LEFT);

                                        foreach ($keys as $key) {
                                            if ($key == "SE" || $key == "VE") {
                                                $order_partners[] = array(
                                                    "PARTN_ROLE" => $key,
                                                    "PARTN_NUMB" => str_pad($request["salesEmployee"], 10, "0", STR_PAD_LEFT)
                                                );
                                            } else if ($key == "S2") {
                                                $order_partners[] = array(
                                                    "PARTN_ROLE" => $key,
                                                    "PARTN_NUMB" => str_pad($request["salesEmployee2"], 10, "0", STR_PAD_LEFT)
                                                );
                                            } else if ($key == "ZM") {
                                                $order_partners[] = array(
                                                    "PARTN_ROLE" => $key,
                                                    "PARTN_NUMB" => str_pad($request["marketingRepresentative"], 10, "0", STR_PAD_LEFT)
                                                );
                                            } else {
                                                $order_partners[] = array(
                                                    "PARTN_ROLE" => $key,
                                                    "PARTN_NUMB" => $cust_no_pad,
                                                );
                                            }
                                        }

                                        $item_no = 10;

                                        // ORDER ITEMS
                                        $list_item = VHSRequestDetail::where('vhs_request_id', $request["id"])->get();
                                        foreach ($list_item as $item) {
                                            $item_no_pad = str_pad($item_no, 6, "0", STR_PAD_LEFT);

                                            $order_items_in[] = array(
                                                "ITM_NUMBER" => $item_no_pad,
                                                "MATERIAL" => $item['part_number'],
                                                "PLANT" => $plant,
                                                "STORE_LOC" => $customerStorage->storage_location,
                                                "TARGET_QTY" => $item['qty_request'],
                                                "TARGET_QU" => $this->convertValueToArray($targetQtyUom->value)[array_keys($this->convertValueToArray($targetQtyUom->value))[0]],
                                                "GROSS_WGHT" => 100,
                                                "NET_WEIGHT" => 100,
                                                "UNTOF_WGHT" => array_keys($this->convertValueToArray($targetQtyUom->value))[1],
                                                "SHIP_TYPE" => strval(array_keys($this->convertValueToArray($shippingType->value))[0]),
                                                "ROUTE" => $this->convertValueToArray($route->value)[$plant]
                                            );

                                            $order_items_inx[] = array(
                                                "ITM_NUMBER" => $item_no_pad,
                                                "MATERIAL" => "X",
                                                "PLANT" => "X",
                                                "STORE_LOC" => "X",
                                                "TARGET_QTY" => "X",
                                                "TARGET_QU" => "X",
                                                "GROSS_WGHT" => "X",
                                                "NET_WEIGHT" => "X",
                                                "UNTOF_WGHT" => "X",
                                                "SHIP_TYPE" => "X",
                                                "ROUTE" => "X"
                                            );

                                            $order_schedule_in[] = array(
                                                "ITM_NUMBER" => $item_no_pad,
                                                "REQ_QTY" => $item['qty_request']
                                            );

                                            $order_schedule_inx[] = array(
                                                "ITM_NUMBER" => $item_no_pad,
                                                "REQ_QTY" => "X"
                                            );

                                            VHSRequestDetail::where('id', $item['id'])->update(["item_no" => $item_no]);

                                            $item_no += 10;
                                        }

                                        $query = array(
                                            'ORDER_HEADER_IN' => $order_header_in,
                                            'ORDER_HEADER_INX' => $order_header_inx,
                                            'ORDER_ITEMS_IN' => $order_items_in,
                                            'ORDER_ITEMS_INX' => $order_items_inx,
                                            'ORDER_PARTNERS' => $order_partners,
                                            'ORDER_SCHEDULES_IN' => $order_schedule_in,
                                            'ORDER_SCHEDULES_INX' => $order_schedule_inx,
                                        );

                                        $result_query = $f->invoke($query);

                                        $salesOrder = $result_query['SALESDOCUMENT'];

                                        $error_log = "error:processing results (Create SO)";
                                        if (strlen(trim($salesOrder)) != 0 && $salesOrder != null) {
                                            $f_commit = $c->getFunction('BAPI_TRANSACTION_COMMIT');
                                            $f_commit->invoke();
                                        } else {
                                            $return = $result_query['RETURN'];
                                            $errorMessages = [];

                                            // Untuk mendapatkan list error message
                                            foreach ($return as $entry) {
                                                if ($entry['TYPE'] == 'E') {
                                                    $errorMessages[] = trim($entry['MESSAGE']);
                                                }
                                            }

                                            if (!empty($errorMessages)) {
                                                $errorDetails = implode(', ', $errorMessages);
                                            } else {
                                                $errorDetails = 'Unknown error';
                                            }

                                            throw new \Exception("$error_log : $errorDetails");
                                        }

                                        $vhsRequest->update([
                                            'sales_order' => $salesOrder,
                                            'updated_by' => $userId
                                        ]);
                                    } else {
                                        $salesOrder = $vhsRequest->sales_order;
                                    }

                                    $deliveryOrder = '';
                                    if ($vhsRequest->delivery_order == null) {
                                        // BAPI Create Delivery Order
                                        $sales_order_items = array();

                                        $error_log = "error:access function SAP (Create DO)";
                                        $f = $c->getFunction('BAPI_OUTB_DELIVERY_CREATE_SLS');

                                        $list_item = VHSRequestDetail::where('vhs_request_id', $request["id"])->get();

                                        foreach ($list_item as $item) {
                                            $sales_order_items[] = array(
                                                "REF_DOC" => $salesOrder,
                                                "REF_ITEM" => $item['item_no'],
                                                "DLV_QTY" => $item['qty_request'],
                                                "SALES_UNIT" => $this->convertValueToArray($targetQtyUom->value)[array_keys($this->convertValueToArray($targetQtyUom->value))[0]]
                                            );
                                        }

                                        $query = array(
                                            'SHIP_POINT' => $plant,
                                            'DUE_DATE' => date('Ymd', strtotime($request["reqDeliveryDate"])),
                                            'SALES_ORDER_ITEMS' => $sales_order_items,
                                        );

                                        $result_query = $f->invoke($query);

                                        $error_log = "error:processing results (Create DO)";
                                        if (strlen(trim($result_query['DELIVERY'])) != 0 && $result_query['DELIVERY'] != null) {
                                            $f_commit = $c->getFunction('BAPI_TRANSACTION_COMMIT');
                                            $f_commit->invoke();
                                        } else {
                                            $return = $result_query['RETURN'];
                                            $errorMessages = [];

                                            // Untuk mendapatkan list error message
                                            foreach ($return as $entry) {
                                                if ($entry['TYPE'] == 'E') {
                                                    $errorMessages[] = trim($entry['MESSAGE']);
                                                }
                                            }

                                            if (!empty($errorMessages)) {
                                                $errorDetails = implode(', ', $errorMessages);
                                            } else {
                                                $errorDetails = 'Unknown error';
                                            }

                                            throw new \Exception("$error_log : $errorDetails");
                                        }

                                        $deliveryOrder = $result_query['DELIVERY'];

                                        $vhsRequest->update([
                                            'delivery_order' => $deliveryOrder,
                                            'updated_by' => $userId
                                        ]);
                                    } else {
                                        $deliveryOrder = $vhsRequest->delivery_order;
                                    }

                                    // Untuk mendapatkan warehouse number (LGNUM)
                                    $error_log = "error:processing results (Get Warehouse Number)";
                                    $f_likp = $c->getFunction('RFC_READ_TABLE');
                                    $result_likp = $f_likp->invoke([
                                        'QUERY_TABLE' => 'LIKP',
                                        'DELIMITER' => '|',
                                        'OPTIONS' => [
                                            [
                                                "TEXT" => "VBELN = '$deliveryOrder'"
                                            ]
                                        ],
                                        'FIELDS' => [
                                            [
                                                "FIELDNAME" => "LGNUM",
                                                "OFFSET" => "000000",
                                                "LENGTH" => "000003", //000000
                                                "TYPE" => "C",
                                                "FIELDTEXT" => "Warehouse Number / Warehouse Complex"
                                            ],
                                        ]
                                    ]);

                                    if (count($result_likp['DATA']) == 0) {
                                        throw new \Exception("$error_log : Warehouse number not found");
                                    }

                                    $warehouseNumber = trim($result_likp['DATA'][0]["WA"]);

                                    $transferOrder = '';
                                    if ($vhsRequest->transfer_order == null) {
                                        // BAPI Create Transfer Order
                                        $error_log = "error:access function SAP (Create TO)";
                                        $f = $c->getFunction('L_TO_CREATE_DN');

                                        $query = array(
                                            'I_LGNUM' => $warehouseNumber,
                                            'I_VBELN' => $deliveryOrder,
                                            'I_COMMIT_WORK' => "X",
                                        );

                                        $result_query = $f->invoke($query);

                                        $error_log = "error:processing results (Create TO)";
                                        if (trim($result_query['E_TANUM']) == '' || $result_query['E_TANUM'] == null) {
                                            $return = $result_query['RETURN'];
                                            $errorMessages = [];

                                            // Untuk mendapatkan list error message
                                            foreach ($return as $entry) {
                                                if ($entry['TYPE'] == 'E') {
                                                    $errorMessages[] = trim($entry['MESSAGE']);
                                                }
                                            }

                                            if (!empty($errorMessages)) {
                                                $errorDetails = implode(', ', $errorMessages);
                                            } else {
                                                $errorDetails = 'Unknown error';
                                            }

                                            throw new \Exception("$error_log : $errorDetails");
                                        }

                                        $transferOrder = $result_query['E_TANUM'];

                                        $vhsRequest->update([
                                            'transfer_order' => $transferOrder,
                                            'updated_by' => $userId
                                        ]);
                                    } else {
                                        $transferOrder = $vhsRequest->transfer_order;
                                    }

                                    // Untuk mengecek apakah sudah Confirm TO
                                    $error_log = "error:processing results (Check Confirm TO)";
                                    $f_ltap = $c->getFunction('RFC_READ_TABLE');
                                    $result_ltap = $f_ltap->invoke([
                                        'QUERY_TABLE' => 'LTAP',
                                        'DELIMITER' => '|',
                                        'OPTIONS' => [
                                            [
                                                "TEXT" => "LGNUM = '$warehouseNumber' AND TANUM = '$transferOrder'"
                                            ]
                                        ],
                                        'FIELDS' => [
                                            [
                                                "FIELDNAME" => "PQUIT",
                                                "OFFSET" => "000000",
                                                "LENGTH" => "000001", //000000
                                                "TYPE" => "C",
                                                "FIELDTEXT" => "Indicator: confirmation complete"
                                            ],
                                        ]
                                    ]);

                                    $checkConfirmTO = trim($result_ltap['DATA'][0]["WA"]);

                                    if ($checkConfirmTO != "X") {
                                        // BAPI Confirm Transfer Order
                                        $t_ltap_conf = array();

                                        $error_log = "error:access function SAP (Confirm TO)";
                                        $f = $c->getFunction('L_TO_CONFIRM');

                                        // Jika Picking Quantity = Deliv Quantity
                                        $query = array(
                                            'I_LGNUM' => $warehouseNumber,
                                            'I_TANUM' => $transferOrder,
                                            'I_SQUIT' => "X",
                                            'I_COMMIT_WORK' => "X",
                                        );

                                        // // Jika Picking Quantity tidak sama dengan Deliv Quantity
                                        // foreach ($list_item as $item) {
                                        //     $t_ltap_conf[] = array(
                                        //         "TANUM" => $transferOrder,
                                        //         "TAPOS" => str_pad($item['item_no'] / 10, 4, "0", STR_PAD_LEFT),
                                        //         "NISTA" => $item['qty_request'],
                                        //         "NDIFA" => $item['qty_request'],
                                        //         "ALTME" => $this->convertValueToArray($targetQtyUom->value)[array_keys($this->convertValueToArray($targetQtyUom->value))[0]]
                                        //     );
                                        // }

                                        // $query = array(
                                        //     'I_LGNUM' => $warehouseNumber,
                                        //     'I_TANUM' => $transferOrder,
                                        //     'I_COMMIT_WORK' => "X",
                                        //     'T_LTAP_CONF' => $t_ltap_conf
                                        // );

                                        $result_query = $f->invoke($query);

                                        // print_r("Confirm TO:\n");
                                        // print_r($result_query);
                                        // exit();
                                    }

                                    // Untuk mengecek apakah sudah Post GI
                                    $error_log = "error:processing results (Check Post GI)";
                                    $f_vbfa = $c->getFunction('RFC_READ_TABLE');
                                    $result_vbfa = $f_vbfa->invoke([
                                        'QUERY_TABLE' => 'VBFA',
                                        'DELIMITER' => '|',
                                        'OPTIONS' => [
                                            [
                                                "TEXT" => "VBELV = '$deliveryOrder' AND POSNV = 10 AND VBTYP_V = 'J' AND VBTYP_N = 'R'"
                                            ]
                                        ]
                                    ]);

                                    $checkPostGI = isset($result_vbfa['DATA'][0]["WA"]);

                                    if (!$checkPostGI) {
                                        // BAPI Post Goods Issue
                                        $vbkok_wa = array();

                                        $error_log = "error:access function SAP (Post GI)";
                                        $f = $c->getFunction('WS_DELIVERY_UPDATE');

                                        $vbkok_wa = array(
                                            "VBELN_VL" => $deliveryOrder,
                                            "WABUC" => "X",
                                            "WADAT_IST" => date('Ymd')
                                        );

                                        $query = array(
                                            'VBKOK_WA' => $vbkok_wa,
                                            'COMMIT' => "X",
                                            'DELIVERY' => $deliveryOrder
                                        );

                                        $result_query = $f->invoke($query);
                                    }

                                    // Get amount
                                    $f_vbak = $c->getFunction('RFC_READ_TABLE');
                                    $result_vbak = $f_vbak->invoke([
                                        'QUERY_TABLE' => 'VBAK',
                                        'DELIMITER' => '|',
                                        'OPTIONS' => [
                                            [
                                                "TEXT" => "VBELN = '$salesOrder'"
                                            ]
                                        ],
                                        'FIELDS' => [
                                            [
                                                "FIELDNAME" => "NETWR",
                                                "OFFSET" => "000000",
                                                "LENGTH" => "000015", //000000
                                                "TYPE" => "C",
                                                "FIELDTEXT" => "Net Value of the Sales Order in Document Currency"
                                            ],
                                        ]
                                    ]);

                                    $amount = trim($result_vbak['DATA'][0]["WA"]) * 100;

                                    // Update status menjadi Released
                                    $vhsRequest->update([
                                        'latest_status' => 'Released',
                                        'amount' => $amount,
                                        'updated_by' => $userId
                                    ]);

                                    VHSRequestLog::create([
                                        "created_by" => $userId,
                                        "updated_by" => $userId,
                                        "vhs_request_id" => $request["id"],
                                        "status" => "Released"
                                    ]);

                                    $results[] = [
                                        'id' => $request["id"],
                                        'status' => 'success',
                                        'message' => "Release successful for ID " . $request["id"],
                                        'releaseBody' => $releaseBody
                                    ];
                                }
                            } else {
                                if (!array_key_exists(strval($plant), $this->convertValueToArray($salesGroup->value))) {
                                    throw new \Exception("Work location is invalid!");
                                }

                                $salesOrder = '';
                                if ($vhsRequest->sales_order == null) {
                                    // BAPI Create Sales Order
                                    $order_header_in = array();
                                    $order_header_inx = array();
                                    $order_items_in = array();
                                    $order_items_inx = array();
                                    $order_partners = array();
                                    $order_schedule_in = array();
                                    $order_schedule_inx = array();

                                    $error_log = "error:access function SAP (Create SO)";
                                    $f = $c->getFunction('BAPI_SALESORDER_CREATEFROMDAT2');

                                    // ORDER_HEADER_IN
                                    $order_header_in = array(
                                        "DOC_TYPE" => $salesDocumentType->value,
                                        "SALES_ORG" => $salesOrganization->value,
                                        "DISTR_CHAN" => $this->convertValueToArray($distributionChannel->value)[array_keys($this->convertValueToArray($distributionChannel->value))[0]],
                                        "DIVISION" => $this->convertValueToArray($division->value)[array_keys($this->convertValueToArray($division->value))[1]],
                                        "SALES_GRP" => $this->convertValueToArray($salesGroup->value)[strval($plant)],
                                        "SALES_OFF" => $plant,
                                        "REQ_DATE_H" => date('Ymd', strtotime($request["reqDeliveryDate"])),
                                        "PURCH_DATE" => date('Ymd', strtotime($request["custReferenceDate"])),
                                        "INCOTERMS1" => array_keys($this->convertValueToArray($incoterm1->value))[0],
                                        "INCOTERMS2" => $workArea->code,
                                        "PMNTTRMS" => array_keys($this->convertValueToArray($paymentTerm->value))[0],
                                        "PRICE_DATE" => date('Ymd'),
                                        "CUST_GRP1" => array_keys($this->convertValueToArray($customerGroup1->value))[0],
                                        "PURCH_NO_C" => "PO VHS",
                                        "CURRENCY" => array_keys($this->convertValueToArray($documentCurrency->value))[0]
                                    );

                                    // ORDER_HEADER_INX
                                    $order_header_inx = array(
                                        "UPDATEFLAG" => "I",
                                        "DOC_TYPE" => "X",
                                        "SALES_ORG" => "X",
                                        "DISTR_CHAN" => "X",
                                        "DIVISION" => "X",
                                        "SALES_GRP" => "X",
                                        "SALES_OFF" => "X",
                                        "REQ_DATE_H" => "X",
                                        "PURCH_DATE" => "X",
                                        "INCOTERMS1" => "X",
                                        "INCOTERMS2" => "X",
                                        "PMNTTRMS" => "X",
                                        "PRICE_DATE" => "X",
                                        "CUST_GRP1" => "X",
                                        "PURCH_NO_C" => "X",
                                        "CURRENCY" => "X"
                                    );

                                    // ORDER_PARTNERS
                                    $pairs = explode("|", $partnerFunction->value);

                                    // Ambil hanya elemen pertama dari setiap pasangan (misalnya "SP", "SH", dll.)
                                    $keys = array_map(function ($pair) {
                                        return explode(":", $pair)[0];
                                    }, $pairs);

                                    $cust_no_pad = str_pad($customerStorage->customer->code, 10, "0", STR_PAD_LEFT);

                                    foreach ($keys as $key) {
                                        if ($key == "SE" || $key == "VE") {
                                            $order_partners[] = array(
                                                "PARTN_ROLE" => $key,
                                                "PARTN_NUMB" => str_pad($request["salesEmployee"], 10, "0", STR_PAD_LEFT)
                                            );
                                        } else if ($key == "S2") {
                                            $order_partners[] = array(
                                                "PARTN_ROLE" => $key,
                                                "PARTN_NUMB" => str_pad($request["salesEmployee2"], 10, "0", STR_PAD_LEFT)
                                            );
                                        } else if ($key == "ZM") {
                                            $order_partners[] = array(
                                                "PARTN_ROLE" => $key,
                                                "PARTN_NUMB" => str_pad($request["marketingRepresentative"], 10, "0", STR_PAD_LEFT)
                                            );
                                        } else {
                                            $order_partners[] = array(
                                                "PARTN_ROLE" => $key,
                                                "PARTN_NUMB" => $cust_no_pad,
                                            );
                                        }
                                    }

                                    $item_no = 10;

                                    // ORDER ITEMS
                                    $list_item = VHSRequestDetail::where('vhs_request_id', $request["id"])->get();
                                    foreach ($list_item as $item) {
                                        $item_no_pad = str_pad($item_no, 6, "0", STR_PAD_LEFT);

                                        $order_items_in[] = array(
                                            "ITM_NUMBER" => $item_no_pad,
                                            "MATERIAL" => $item['part_number'],
                                            "PLANT" => $plant,
                                            "STORE_LOC" => $customerStorage->storage_location,
                                            "TARGET_QTY" => $item['qty_request'],
                                            "TARGET_QU" => $this->convertValueToArray($targetQtyUom->value)[array_keys($this->convertValueToArray($targetQtyUom->value))[0]],
                                            "GROSS_WGHT" => 100,
                                            "NET_WEIGHT" => 100,
                                            "UNTOF_WGHT" => array_keys($this->convertValueToArray($targetQtyUom->value))[1],
                                            "SHIP_TYPE" => strval(array_keys($this->convertValueToArray($shippingType->value))[0]),
                                            "ROUTE" => $this->convertValueToArray($route->value)[$plant]
                                        );

                                        $order_items_inx[] = array(
                                            "ITM_NUMBER" => $item_no_pad,
                                            "MATERIAL" => "X",
                                            "PLANT" => "X",
                                            "STORE_LOC" => "X",
                                            "TARGET_QTY" => "X",
                                            "TARGET_QU" => "X",
                                            "GROSS_WGHT" => "X",
                                            "NET_WEIGHT" => "X",
                                            "UNTOF_WGHT" => "X",
                                            "SHIP_TYPE" => "X",
                                            "ROUTE" => "X"
                                        );

                                        $order_schedule_in[] = array(
                                            "ITM_NUMBER" => $item_no_pad,
                                            "REQ_QTY" => $item['qty_request']
                                        );

                                        $order_schedule_inx[] = array(
                                            "ITM_NUMBER" => $item_no_pad,
                                            "REQ_QTY" => "X"
                                        );

                                        VHSRequestDetail::where('id', $item['id'])->update(["item_no" => $item_no]);

                                        $item_no += 10;
                                    }

                                    $query = array(
                                        'ORDER_HEADER_IN' => $order_header_in,
                                        'ORDER_HEADER_INX' => $order_header_inx,
                                        'ORDER_ITEMS_IN' => $order_items_in,
                                        'ORDER_ITEMS_INX' => $order_items_inx,
                                        'ORDER_PARTNERS' => $order_partners,
                                        'ORDER_SCHEDULES_IN' => $order_schedule_in,
                                        'ORDER_SCHEDULES_INX' => $order_schedule_inx,
                                    );

                                    $result_query = $f->invoke($query);

                                    $salesOrder = $result_query['SALESDOCUMENT'];

                                    $error_log = "error:processing results (Create SO)";
                                    if (strlen(trim($salesOrder)) != 0 && $salesOrder != null) {
                                        $f_commit = $c->getFunction('BAPI_TRANSACTION_COMMIT');
                                        $f_commit->invoke();
                                    } else {
                                        $return = $result_query['RETURN'];
                                        $errorMessages = [];

                                        // Untuk mendapatkan list error message
                                        foreach ($return as $entry) {
                                            if ($entry['TYPE'] == 'E') {
                                                $errorMessages[] = trim($entry['MESSAGE']);
                                            }
                                        }

                                        if (!empty($errorMessages)) {
                                            $errorDetails = implode(', ', $errorMessages);
                                        } else {
                                            $errorDetails = 'Unknown error';
                                        }

                                        throw new \Exception("$error_log : $errorDetails");
                                    }

                                    $vhsRequest->update([
                                        'sales_order' => $salesOrder,
                                        'updated_by' => $userId
                                    ]);
                                } else {
                                    $salesOrder = $vhsRequest->sales_order;
                                }

                                $deliveryOrder = '';
                                if ($vhsRequest->delivery_order == null) {
                                    // BAPI Create Delivery Order
                                    $sales_order_items = array();

                                    $error_log = "error:access function SAP (Create DO)";
                                    $f = $c->getFunction('BAPI_OUTB_DELIVERY_CREATE_SLS');

                                    $list_item = VHSRequestDetail::where('vhs_request_id', $request["id"])->get();

                                    foreach ($list_item as $item) {
                                        $sales_order_items[] = array(
                                            "REF_DOC" => $salesOrder,
                                            "REF_ITEM" => $item['item_no'],
                                            "DLV_QTY" => $item['qty_request'],
                                            "SALES_UNIT" => $this->convertValueToArray($targetQtyUom->value)[array_keys($this->convertValueToArray($targetQtyUom->value))[0]]
                                        );
                                    }

                                    $query = array(
                                        'SHIP_POINT' => $plant,
                                        'DUE_DATE' => date('Ymd', strtotime($request["reqDeliveryDate"])),
                                        'SALES_ORDER_ITEMS' => $sales_order_items,
                                    );

                                    $result_query = $f->invoke($query);

                                    $error_log = "error:processing results (Create DO)";
                                    if (strlen(trim($result_query['DELIVERY'])) != 0 && $result_query['DELIVERY'] != null) {
                                        $f_commit = $c->getFunction('BAPI_TRANSACTION_COMMIT');
                                        $f_commit->invoke();
                                    } else {
                                        $return = $result_query['RETURN'];
                                        $errorMessages = [];

                                        // Untuk mendapatkan list error message
                                        foreach ($return as $entry) {
                                            if ($entry['TYPE'] == 'E') {
                                                $errorMessages[] = trim($entry['MESSAGE']);
                                            }
                                        }

                                        if (!empty($errorMessages)) {
                                            $errorDetails = implode(', ', $errorMessages);
                                        } else {
                                            $errorDetails = 'Unknown error';
                                        }

                                        throw new \Exception("$error_log : $errorDetails");
                                    }

                                    $deliveryOrder = $result_query['DELIVERY'];

                                    $vhsRequest->update([
                                        'delivery_order' => $deliveryOrder,
                                        'updated_by' => $userId
                                    ]);
                                } else {
                                    $deliveryOrder = $vhsRequest->delivery_order;
                                }

                                // Untuk mendapatkan warehouse number (LGNUM)
                                $error_log = "error:processing results (Get Warehouse Number)";
                                $f_likp = $c->getFunction('RFC_READ_TABLE');
                                $result_likp = $f_likp->invoke([
                                    'QUERY_TABLE' => 'LIKP',
                                    'DELIMITER' => '|',
                                    'OPTIONS' => [
                                        [
                                            "TEXT" => "VBELN = '$deliveryOrder'"
                                        ]
                                    ],
                                    'FIELDS' => [
                                        [
                                            "FIELDNAME" => "LGNUM",
                                            "OFFSET" => "000000",
                                            "LENGTH" => "000003", //000000
                                            "TYPE" => "C",
                                            "FIELDTEXT" => "Warehouse Number / Warehouse Complex"
                                        ],
                                    ]
                                ]);

                                if (count($result_likp['DATA']) == 0) {
                                    throw new \Exception("$error_log : Warehouse number not found");
                                }

                                $warehouseNumber = trim($result_likp['DATA'][0]["WA"]);

                                $transferOrder = '';
                                if ($vhsRequest->transfer_order == null) {
                                    // BAPI Create Transfer Order
                                    $error_log = "error:access function SAP (Create TO)";
                                    $f = $c->getFunction('L_TO_CREATE_DN');

                                    $query = array(
                                        'I_LGNUM' => $warehouseNumber,
                                        'I_VBELN' => $deliveryOrder,
                                        'I_COMMIT_WORK' => "X",
                                    );

                                    $result_query = $f->invoke($query);

                                    $error_log = "error:processing results (Create TO)";
                                    if (trim($result_query['E_TANUM']) == '' || $result_query['E_TANUM'] == null) {
                                        $return = $result_query['RETURN'];
                                        $errorMessages = [];

                                        // Untuk mendapatkan list error message
                                        foreach ($return as $entry) {
                                            if ($entry['TYPE'] == 'E') {
                                                $errorMessages[] = trim($entry['MESSAGE']);
                                            }
                                        }

                                        if (!empty($errorMessages)) {
                                            $errorDetails = implode(', ', $errorMessages);
                                        } else {
                                            $errorDetails = 'Unknown error';
                                        }

                                        throw new \Exception("$error_log : $errorDetails");
                                    }

                                    $transferOrder = $result_query['E_TANUM'];

                                    $vhsRequest->update([
                                        'transfer_order' => $transferOrder,
                                        'updated_by' => $userId
                                    ]);
                                } else {
                                    $transferOrder = $vhsRequest->transfer_order;
                                }

                                // Untuk mengecek apakah sudah Confirm TO
                                $error_log = "error:processing results (Check Confirm TO)";
                                $f_ltap = $c->getFunction('RFC_READ_TABLE');
                                $result_ltap = $f_ltap->invoke([
                                    'QUERY_TABLE' => 'LTAP',
                                    'DELIMITER' => '|',
                                    'OPTIONS' => [
                                        [
                                            "TEXT" => "LGNUM = '$warehouseNumber' AND TANUM = '$transferOrder'"
                                        ]
                                    ],
                                    'FIELDS' => [
                                        [
                                            "FIELDNAME" => "PQUIT",
                                            "OFFSET" => "000000",
                                            "LENGTH" => "000001", //000000
                                            "TYPE" => "C",
                                            "FIELDTEXT" => "Indicator: confirmation complete"
                                        ],
                                    ]
                                ]);

                                $checkConfirmTO = trim($result_ltap['DATA'][0]["WA"]);

                                if ($checkConfirmTO != "X") {
                                    // BAPI Confirm Transfer Order
                                    $t_ltap_conf = array();

                                    $error_log = "error:access function SAP (Confirm TO)";
                                    $f = $c->getFunction('L_TO_CONFIRM');

                                    // Jika Picking Quantity = Deliv Quantity
                                    $query = array(
                                        'I_LGNUM' => $warehouseNumber,
                                        'I_TANUM' => $transferOrder,
                                        'I_SQUIT' => "X",
                                        'I_COMMIT_WORK' => "X",
                                    );

                                    // // Jika Picking Quantity tidak sama dengan Deliv Quantity
                                    // foreach ($list_item as $item) {
                                    //     $t_ltap_conf[] = array(
                                    //         "TANUM" => $transferOrder,
                                    //         "TAPOS" => str_pad($item['item_no'] / 10, 4, "0", STR_PAD_LEFT),
                                    //         "NISTA" => $item['qty_request'],
                                    //         "NDIFA" => $item['qty_request'],
                                    //         "ALTME" => $this->convertValueToArray($targetQtyUom->value)[array_keys($this->convertValueToArray($targetQtyUom->value))[0]]
                                    //     );
                                    // }

                                    // $query = array(
                                    //     'I_LGNUM' => $warehouseNumber,
                                    //     'I_TANUM' => $transferOrder,
                                    //     'I_COMMIT_WORK' => "X",
                                    //     'T_LTAP_CONF' => $t_ltap_conf
                                    // );

                                    $result_query = $f->invoke($query);

                                    // print_r("Confirm TO:\n");
                                    // print_r($result_query);
                                    // exit();
                                }

                                // Untuk mengecek apakah sudah Post GI
                                $error_log = "error:processing results (Check Post GI)";
                                $f_vbfa = $c->getFunction('RFC_READ_TABLE');
                                $result_vbfa = $f_vbfa->invoke([
                                    'QUERY_TABLE' => 'VBFA',
                                    'DELIMITER' => '|',
                                    'OPTIONS' => [
                                        [
                                            "TEXT" => "VBELV = '$deliveryOrder' AND POSNV = 10 AND VBTYP_V = 'J' AND VBTYP_N = 'R'"
                                        ]
                                    ]
                                ]);

                                $checkPostGI = isset($result_vbfa['DATA'][0]["WA"]);

                                if (!$checkPostGI) {
                                    // BAPI Post Goods Issue
                                    $vbkok_wa = array();

                                    $error_log = "error:access function SAP (Post GI)";
                                    $f = $c->getFunction('WS_DELIVERY_UPDATE');

                                    $vbkok_wa = array(
                                        "VBELN_VL" => $deliveryOrder,
                                        "WABUC" => "X",
                                        "WADAT_IST" => date('Ymd')
                                    );

                                    $query = array(
                                        'VBKOK_WA' => $vbkok_wa,
                                        'COMMIT' => "X",
                                        'DELIVERY' => $deliveryOrder
                                    );

                                    $result_query = $f->invoke($query);
                                }

                                // Get amount
                                $f_vbak = $c->getFunction('RFC_READ_TABLE');
                                $result_vbak = $f_vbak->invoke([
                                    'QUERY_TABLE' => 'VBAK',
                                    'DELIMITER' => '|',
                                    'OPTIONS' => [
                                        [
                                            "TEXT" => "VBELN = '$salesOrder'"
                                        ]
                                    ],
                                    'FIELDS' => [
                                        [
                                            "FIELDNAME" => "NETWR",
                                            "OFFSET" => "000000",
                                            "LENGTH" => "000015", //000000
                                            "TYPE" => "C",
                                            "FIELDTEXT" => "Net Value of the Sales Order in Document Currency"
                                        ],
                                    ]
                                ]);

                                $amount = trim($result_vbak['DATA'][0]["WA"]) * 100;

                                // Update status menjadi Released
                                $vhsRequest->update([
                                    'latest_status' => 'Released',
                                    'amount' => $amount,
                                    'updated_by' => $userId
                                ]);

                                VHSRequestLog::create([
                                    "created_by" => $userId,
                                    "updated_by" => $userId,
                                    "vhs_request_id" => $request["id"],
                                    "status" => "Released"
                                ]);

                                $results[] = [
                                    'id' => $request["id"],
                                    'status' => 'success',
                                    'message' => "Release successful for ID " . $request["id"],
                                    'releaseBody' => $releaseBody
                                ];
                            }
                        } catch (SapException $ex) {
                            $results[] = [
                                'id' => $request["id"],
                                'status' => 'error',
                                'error' => $error_log,
                                'message' => $ex->getErrorInfo()["key"] . ": " . $ex->getErrorInfo()["message"],
                                'releaseBody' => $releaseBody
                            ];
                        }
                    } catch (\Exception $e) {
                        $results[] = [
                            'id' => $request["id"],
                            'status' => 'error',
                            'message' => $e->getMessage(),
                            'releaseBody' => $releaseBody
                        ];
                    }
                }
                return response()->json(['results' => $results], 200);
            } else {
                return response()->json(['error' => 'Unauthorized'], 401);
            }
        } else {
            return response()->json(['error' => 'No token provided'], 401);
        }
    }

    public function getCurrentReleaseStep(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();
        $parameter = $request->all();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                // Check organization assignments
                $workLocation = $data_user['findOra']->work_location_id;
                $seeAllDataLocation = SystemConfig::where('id', 26)->first();

                $vhsRequest = VHSRequest::with('details')->where('id', $id)
                    ->where('available_status', 'Yes')
                    // ->where('latest_status', 'Submitted')
                    ->first();

                if (!$vhsRequest) {
                    $data['result'] = NULL;
                    $data['message'] = 'Request not found or not in the correct status.';
                    return response()->json(['data' => $data], 404);
                }

                if ($workLocation != $seeAllDataLocation->value && $workLocation != $vhsRequest->work_location_id) {
                    $data['result'] = NULL;
                    $data['message'] = 'You are not allowed to access this data';
                    return response()->json(['data' => $data], 403);
                }

                $salesOrder = $vhsRequest->sales_order ?? '';
                if (empty($salesOrder)) {
                    return response()->json(['data' => ['result' => 1, 'message' => 'Successfully get current step']], 200);
                }

                $deliveryOrder = $vhsRequest->delivery_order ?? '';
                if (empty($deliveryOrder)) {
                    return response()->json(['data' => ['result' => 2, 'message' => 'Successfully get current step']], 200);
                }

                $transferOrder = $vhsRequest->transfer_order ?? '';
                if (empty($transferOrder)) {
                    return response()->json(['data' => ['result' => 3, 'message' => 'Successfully get current step']], 200);
                }

                // Buat koneksi ke SAP
                $error_log = "error:import resource SAP config";
                $config = [
                    'ashost' => env('SAP_AHOST'),
                    'sysnr' => env('SAP_SYSNR'),
                    'client' => env('SAP_CLIENT'),
                    'user' => env('SAP_USER'),
                    'passwd' => env('SAP_PASSWORD'),
                    'trace' => SapConnection::TRACE_LEVEL_OFF,
                ];

                $error_log = "error:create connection SAP";
                try {
                    $options = ['use_function_desc_cache' => false];
                    $c = new SapConnection($config, $options);

                    // Untuk mendapatkan warehouse number (LGNUM)
                    $error_log = "error:processing results (Get Warehouse Number)";
                    $f_likp = $c->getFunction('RFC_READ_TABLE');
                    $result_likp = $f_likp->invoke([
                        'QUERY_TABLE' => 'LIKP',
                        'DELIMITER' => '|',
                        'OPTIONS' => [
                            [
                                "TEXT" => "VBELN = '$deliveryOrder'"
                            ]
                        ],
                        'FIELDS' => [
                            [
                                "FIELDNAME" => "LGNUM",
                                "OFFSET" => "000000",
                                "LENGTH" => "000003", //000000
                                "TYPE" => "C",
                                "FIELDTEXT" => "Warehouse Number / Warehouse Complex"
                            ],
                        ]
                    ]);

                    if (count($result_likp['DATA']) == 0) {
                        $data['result'] = "Warehouse number not found";
                        $data['message'] = $error_log;
                        return response()->json(['data' => $data], 500);
                    }

                    $warehouseNumber = trim($result_likp['DATA'][0]["WA"]);

                    // Untuk mengecek apakah sudah Confirm TO
                    $error_log = "error:processing results (Check Confirm TO)";
                    $f_ltap = $c->getFunction('RFC_READ_TABLE');
                    $result_ltap = $f_ltap->invoke([
                        'QUERY_TABLE' => 'LTAP',
                        'DELIMITER' => '|',
                        'OPTIONS' => [
                            [
                                "TEXT" => "LGNUM = '$warehouseNumber' AND TANUM = '$transferOrder'"
                            ]
                        ],
                        'FIELDS' => [
                            [
                                "FIELDNAME" => "PQUIT",
                                "OFFSET" => "000000",
                                "LENGTH" => "000001", //000000
                                "TYPE" => "C",
                                "FIELDTEXT" => "Indicator: confirmation complete"
                            ],
                        ]
                    ]);

                    $checkConfirmTO = trim($result_ltap['DATA'][0]["WA"]);

                    if ($checkConfirmTO != "X") {
                        $data['result'] = 4;
                        $data['message'] = 'Succesfully get current step';
                        return response()->json(['data' => $data], 200);
                    }

                    // Untuk mengecek apakah sudah Post GI
                    $error_log = "error:processing results (Check Post GI)";
                    $f_vbfa = $c->getFunction('RFC_READ_TABLE');
                    $result_vbfa = $f_vbfa->invoke([
                        'QUERY_TABLE' => 'VBFA',
                        'DELIMITER' => '|',
                        'OPTIONS' => [
                            [
                                "TEXT" => "VBELV = '$deliveryOrder' AND POSNV = 10 AND VBTYP_V = 'J' AND VBTYP_N = 'R'"
                            ]
                        ]
                    ]);

                    $checkPostGI = isset($result_vbfa['DATA'][0]["WA"]);

                    if (!$checkPostGI) {
                        $data['result'] = 5;
                        $data['message'] = 'Succesfully get current step';
                        return response()->json(['data' => $data], 200);
                    }

                    $data['result'] = "Done";
                    $data['message'] = 'Succesfully get current step';
                } catch (SapException $ex) {
                    $data['result'] = $ex->getErrorInfo()["key"] . ": " . $ex->getErrorInfo()["message"];
                    $data['message'] = $error_log;
                    return response()->json(['data' => $data], 500);
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }
        return response()->json(['data' => $data], 200);
    }

    public function uploadAttachment(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $parameter = $request->all();

                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                // Check organization assignments
                $workLocation = $data_user['findOra']->work_location_id;

                // Validasi file
                $validator = app('validator')->make($request->all(), [
                    'attachment' => 'mimes:pdf|max:1024', // Validasi hanya menerima file PDF
                ]);

                if ($validator->fails()) {
                    $data['result'] = NULL;
                    $data['message'] = $validator->errors();
                    return response()->json(['data' => $data], 200);
                }

                $file = $request->file('attachment');
                if ($file) {
                    $fileName = $auth->userId . '-' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();

                    // Dapatkan request berdasarkan ID
                    $vhsRequest = VHSRequest::where('id', $id)
                        ->where('available_status', 'Yes')
                        ->where('latest_status', 'Submitted')
                        ->first();

                    if (!$vhsRequest) {
                        $data['result'] = NULL;
                        $data['message'] = 'Request not found or not in the correct status.';
                        return response()->json(['data' => $data], 404);
                    }

                    if ($workLocation != $vhsRequest->work_location_id) {
                        $data['result'] = NULL;
                        $data['message'] = 'You are not allowed to access this data';
                        return response()->json(['data' => $data], 403);
                    }

                    if ($vhsRequest->attachment != null) {
                        $oldFilePath = app()->basePath('public/uploads/vhs/') . $vhsRequest->attachment;
                        if (file_exists($oldFilePath)) {
                            unlink($oldFilePath);
                        }
                    }

                    $file->move(app()->basePath('public/uploads/vhs'), $fileName);

                    $vhsRequest->update([
                        'attachment' => $fileName
                    ]);

                    $data['result'] = NULL;
                    $data['message'] = 'File uploaded successfully.';
                } else {
                    $data['result'] = NULL;
                    $data['message'] = 'No file uploaded!';
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }
        return response()->json(['data' => $data], 200);
    }

    public function deleteAttachment(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $parameter = $request->all();

                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                // Check organization assignments
                $workLocation = $data_user['findOra']->work_location_id;

                $vhsRequest = VHSRequest::where('id', $id)->first();

                if ($workLocation != $vhsRequest->work_location_id) {
                    $data['result'] = NULL;
                    $data['message'] = 'You are not allowed to access this data';
                    return response()->json(['data' => $data], 403);
                }

                if ($vhsRequest) {
                    $attachment = $vhsRequest->attachment;

                    if (!$attachment) {
                        $data['result'] = NULL;
                        $data['message'] = 'No attachment uploaded!';
                        return response()->json(['data' => $data], 400);
                    }

                    $filePath = app()->basePath("public/uploads/vhs/$attachment");

                    if (file_exists($filePath)) {
                        if (unlink($filePath)) {
                            $vhsRequest->attachment = null;
                            $vhsRequest->save();

                            $data['result'] = NULL;
                            $data['message'] = 'Attachment file successfully deleted!';
                        } else {
                            $data['result'] = NULL;
                            $data['message'] = 'Failed to delete the attachment file!';
                        }
                    } else {
                        $data['result'] = NULL;
                        $data['message'] = 'No attachment in storage found!';
                    }
                } else {
                    $data['result'] = NULL;
                    $data['message'] = 'No request found!';
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }
        return response()->json(['data' => $data], 200);
    }

    public function refreshAvailableStatus(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $userId = $auth->userId;

                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                // Check organization assignments
                $workLocation = $data_user['findOra']->work_location_id;

                $requestNo = VHSRequest::where('id', $id)
                    ->where('available_status', 'No')
                    ->where('latest_status', 'Submitted')
                    ->first();

                if ($requestNo) {
                    if ($workLocation != $requestNo->work_location_id) {
                        $data['result'] = NULL;
                        $data['message'] = 'You are not allowed to access this data';
                        return response()->json(['data' => $data], 403);
                    }

                    $requestReference = $requestNo->request_reference;
                    $customerStorage = CustomerStorage::where('customer_id', $requestNo->customer_id)
                        ->where('work_locations_id', $workLocation)
                        ->with('workLocation')
                        ->first();
                    $site = $customerStorage->workLocation->code;
                    $sname = strtolower($customerStorage->workLocation->sname);
                    $plant = preg_match('/^\d+/', $sname, $matches) ? $matches[0] : 0;

                    $weightUnit = SystemConfig::where('id', 62)->first();
                    $checkRule = SystemConfig::where('id', 66)->first();

                    // Ambil request terkait dengan request_reference yang sama dan available_status 'Yes'
                    $yesRequests = VHSRequest::where('request_reference', $requestReference)
                        ->where('available_status', 'Yes')
                        ->where('latest_status', 'Submitted')
                        ->get();

                    $yesDetails = VHSRequestDetail::whereIn('vhs_request_id', $yesRequests->pluck('id'))->get();
                    $noDetails = VHSRequestDetail::where('vhs_request_id', $requestNo->id)->get();
                    $materialQty = [];

                    // Menggabungkan kuantitas dari request 'No' dan 'Yes'
                    foreach ($yesDetails as $detail) {
                        if (!isset($materialQty[$detail->part_number])) {
                            $materialQty[$detail->part_number] = 0;
                        }
                        $materialQty[$detail->part_number] += $detail->qty_request;
                    }

                    foreach ($noDetails as $detail) {
                        if (!isset($materialQty[$detail->part_number])) {
                            $materialQty[$detail->part_number] = 0;
                        }
                        $materialQty[$detail->part_number] += $detail->qty_request;
                    }

                    // Cek stok di SAP
                    $error_log = "error:import resource SAP config";
                    $config = [
                        'ashost' => env('SAP_AHOST'),
                        'sysnr' => env('SAP_SYSNR'),
                        'client' => env('SAP_CLIENT'),
                        'user' => env('SAP_USER'),
                        'passwd' => env('SAP_PASSWORD'),
                        'trace' => SapConnection::TRACE_LEVEL_OFF,
                    ];

                    $error_log = "error:create connection SAP";
                    try {
                        $options = ['use_function_desc_cache' => false];
                        $c = new SapConnection($config, $options);

                        $error_log = "error:access function SAP";
                        $f = $c->getFunction('BAPI_MATERIAL_AVAILABILITY');
                        $result_status = [];

                        foreach ($materialQty as $materialNumber => $totalQty) {
                            $result = $f->invoke([
                                'PLANT' => strval($plant),
                                'MATERIAL' => strval($materialNumber),
                                'UNIT' => array_keys($this->convertValueToArray($weightUnit->value))[0],
                                'CHECK_RULE' => array_keys($this->convertValueToArray($checkRule->value))[0],
                                'STGE_LOC' => strval($customerStorage->storage_location)
                            ]);
                            $availableQty = (int) $result['WMDVEX'][0]['COM_QTY'];
                            $result_status[$materialNumber] = $availableQty;
                        }
                        $c->close();

                        // Proses hasil pengecekan stok dan update request
                        foreach ($noDetails as $detail) {
                            $materialNumber = $detail->part_number;
                            $requestedQty = $detail->qty_request;
                            $availableQty = $result_status[$materialNumber] ?? 0;

                            if ($yesRequests->count() > 0) {
                                $yesDetail = VHSRequestDetail::where('vhs_request_id', $yesRequests->first()->id)
                                    ->where('part_number', $materialNumber)
                                    ->first();

                                if ($yesDetail) {
                                    $combinedQty = $yesDetail->qty_request + $requestedQty;
                                    $updatedYesQty = min($combinedQty, $availableQty);
                                    $updatedNoQty = $combinedQty - $updatedYesQty;

                                    // Update qty di request 'Yes'
                                    $yesDetail->qty_request = $updatedYesQty;
                                    $yesDetail->updated_by = $userId;
                                    $yesDetail->save();

                                    // Update qty di request 'No'
                                    if ($updatedNoQty > 0) {
                                        $detail->qty_request = $updatedNoQty;
                                        $detail->updated_by = $userId;
                                        $detail->save();
                                    } else {
                                        // Hapus detail jika qty bernilai 0
                                        $detail->delete();
                                    }
                                } else {
                                    // Jika tidak ada detail yang cocok di request 'Yes'
                                    if ($availableQty >= $requestedQty) {
                                        VHSRequestDetail::create([
                                            "created_by" => $userId,
                                            "updated_by" => $userId,
                                            "vhs_request_id" => $yesRequests->first()->id,
                                            "part_number" => $materialNumber,
                                            "part_description" => $detail->part_description,
                                            "qty_request" => $requestedQty
                                        ]);

                                        // Hapus detail jika qty bernilai 0
                                        $detail->delete();
                                    } else {
                                        VHSRequestDetail::create([
                                            "created_by" => $userId,
                                            "updated_by" => $userId,
                                            "vhs_request_id" => $yesRequests->first()->id,
                                            "part_number" => $materialNumber,
                                            "part_description" => $detail->part_description,
                                            "qty_request" => $availableQty
                                        ]);

                                        $detail->qty_request -= $availableQty;
                                        $detail->updated_by = $userId;
                                        $detail->save();
                                    }
                                }
                            } else {
                                if ($availableQty > 0) {
                                    // Jika tidak ada request 'Yes' yang sesuai
                                    if ($availableQty >= $requestedQty) {
                                        $lastRequest = VHSRequest::whereRaw('vhs_number LIKE ?', ["%$site%"])
                                            ->orderByRaw('CAST(SUBSTRING_INDEX(vhs_number, "/", -1) AS UNSIGNED) DESC')
                                            ->first();
                                        $nextNumber = $lastRequest ? (int) substr(strrchr($lastRequest->vhs_number, "/"), 1) + 1 : 1;

                                        $newRequest = VHSRequest::create([
                                            "created_by" => $userId,
                                            "updated_by" => $userId,
                                            "request_reference" => $requestNo->request_reference,
                                            "customer_id" => $requestNo->customer_id,
                                            "request_by" => $requestNo->request_by,
                                            "vhs_number" => 'VHS/' . $site . '/' . $nextNumber,
                                            "request_date" => $requestNo->request_date,
                                            "available_status" => "Yes",
                                            "latest_status" => "Submitted",
                                            "work_location_id" => $workLocation
                                        ]);

                                        VHSRequestDetail::create([
                                            "created_by" => $userId,
                                            "updated_by" => $userId,
                                            "vhs_request_id" => $newRequest->id,
                                            "part_number" => $materialNumber,
                                            "part_description" => $detail->part_description,
                                            "qty_request" => $requestedQty
                                        ]);

                                        // Hapus detail jika qty bernilai 0
                                        $detail->delete();
                                    } else {
                                        $lastRequest = VHSRequest::whereRaw('vhs_number LIKE ?', ["%$site%"])
                                            ->orderByRaw('CAST(SUBSTRING_INDEX(vhs_number, "/", -1) AS UNSIGNED) DESC')
                                            ->first();
                                        $nextNumber = $lastRequest ? (int) substr(strrchr($lastRequest->vhs_number, "/"), 1) + 1 : 1;

                                        $newRequest = VHSRequest::create([
                                            "created_by" => $userId,
                                            "updated_by" => $userId,
                                            "request_reference" => $requestNo->request_reference,
                                            "customer_id" => $requestNo->customer_id,
                                            "request_by" => $requestNo->request_by,
                                            "vhs_number" => 'VHS/' . $site . '/' . $nextNumber,
                                            "request_date" => $requestNo->request_date,
                                            "available_status" => "Yes",
                                            "latest_status" => "Submitted",
                                            "work_location_id" => $workLocation
                                        ]);

                                        VHSRequestDetail::create([
                                            "created_by" => $userId,
                                            "updated_by" => $userId,
                                            "vhs_request_id" => $newRequest->id,
                                            "part_number" => $materialNumber,
                                            "part_description" => $detail->part_description,
                                            "qty_request" => $availableQty
                                        ]);

                                        $detail->qty_request -= $availableQty;
                                        $detail->updated_by = $userId;
                                        $detail->save();
                                    }
                                }
                            }
                        }

                        // Hapus request 'No' jika tidak memiliki detail lagi
                        if (VHSRequestDetail::where('vhs_request_id', $requestNo->id)->count() == 0) {
                            $requestNo->delete();
                        }

                        $data['result'] = NULL;
                        $data['message'] = 'Status refreshed successfully!';
                        return response()->json(['data' => $data], 200);
                    } catch (SapException $ex) {
                        $data['result'] = $error_log;
                        $data['message'] = $ex->getMessage();
                    }
                } else {
                    $data['result'] = NULL;
                    $data['message'] = 'Request not found or not in the correct status';
                    return response()->json(['data' => $data], 200);
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }
        return response()->json(['data' => $data], 200);
    }

    // Unbilled
    public function reconsile(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $userId = $auth->userId;
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                // Check organization assignments
                $workLocation = $data_user['findOra']->work_location_id;

                $parameter = $request->all();
                $requestIds = $parameter['ids'];
                $results = []; // Array untuk menyimpan hasil proses setiap request

                foreach ($requestIds as $id) {
                    try {
                        // Dapatkan request berdasarkan ID
                        $vhsRequest = VHSRequest::with('details')->where('id', $id)
                            ->where('latest_status', 'Released')
                            ->first();

                        if (!$vhsRequest) {
                            throw new \Exception("Request with ID " . $id . " not found or not in the correct status.");
                        }

                        if ($workLocation != $vhsRequest->work_location_id) {
                            throw new \Exception("You are not allowed to access this data");
                        }

                        // Buat koneksi ke SAP
                        $error_log = "error:import resource SAP config";
                        $config = [
                            'ashost' => env('SAP_AHOST'),
                            'sysnr' => env('SAP_SYSNR'),
                            'client' => env('SAP_CLIENT'),
                            'user' => env('SAP_USER'),
                            'passwd' => env('SAP_PASSWORD'),
                            'trace' => SapConnection::TRACE_LEVEL_OFF,
                        ];

                        $error_log = "error:create connection SAP";
                        try {
                            $options = ['use_function_desc_cache' => false];
                            $c = new SapConnection($config, $options);

                            $error_log = "error:access function SAP";
                            // Get amount
                            $f_vbak = $c->getFunction('RFC_READ_TABLE');
                            $result_vbak = $f_vbak->invoke([
                                'QUERY_TABLE' => 'VBAK',
                                'DELIMITER' => '|',
                                'OPTIONS' => [
                                    [
                                        "TEXT" => "VBELN = '$vhsRequest->sales_order'"
                                    ]
                                ],
                                'FIELDS' => [
                                    [
                                        "FIELDNAME" => "NETWR",
                                        "OFFSET" => "000000",
                                        "LENGTH" => "000015", //000000
                                        "TYPE" => "C",
                                        "FIELDTEXT" => "Net Value of the Sales Order in Document Currency"
                                    ],
                                ]
                            ]);

                            $amount = trim($result_vbak['DATA'][0]["WA"]) * 100;

                            $vhsRequest->update([
                                'latest_status' => 'Reconsilled',
                                'amount' => $amount,
                                'updated_by' => $userId
                            ]);

                            VHSRequestLog::create([
                                "created_by" => $userId,
                                "updated_by" => $userId,
                                "vhs_request_id" => $id,
                                "status" => "Reconsilled"
                            ]);

                            $results[] = [
                                'id' => $id,
                                'status' => 'success',
                                'message' => "Reconsile successful for ID $id"
                            ];
                        } catch (SapException $ex) {
                            $results[] = [
                                'id' => $id,
                                'status' => 'error',
                                'error' => $error_log,
                                'message' => $ex->getErrorInfo()["key"] . ": " . $ex->getErrorInfo()["message"]
                            ];
                        }
                    } catch (\Exception $e) {
                        $results[] = [
                            'id' => $id,
                            'status' => 'error',
                            'message' => $e->getMessage()
                        ];
                    }
                }
                return response()->json(['results' => $results], 200);
            } else {
                return response()->json(['error' => 'Unauthorized'], 401);
            }
        } else {
            return response()->json(['error' => 'No token provided'], 401);
        }
    }

    public function getAttachment(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                // Check organization assignments
                $workLocation = $data_user['findOra']->work_location_id;
                $seeAllDataLocation = SystemConfig::where('id', 26)->first();

                $vhsRequest = VHSRequest::where('id', $id)->first();

                if ($vhsRequest) {
                    if ($workLocation != $seeAllDataLocation->value && $workLocation != $vhsRequest->work_location_id) {
                        $data['result'] = NULL;
                        $data['message'] = 'You are not allowed to access this data';
                        return response()->json(['data' => $data], 403);
                    }

                    $attachment = $vhsRequest->attachment;

                    if (!$attachment) {
                        $data['result'] = NULL;
                        $data['message'] = 'No attachment uploaded!';
                        return response()->json(['data' => $data], 400);
                    }

                    $filePath = app()->basePath("public/uploads/vhs/$attachment");

                    if (file_exists($filePath)) {
                        return response(file_get_contents($filePath), 200)->header('Content-Type', mime_content_type($filePath));
                    } else {
                        $data['result'] = NULL;
                        $data['message'] = 'No attachment in storage found!';
                    }
                } else {
                    $data['result'] = NULL;
                    $data['message'] = 'No request found!';
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }
        return response()->json(['data' => $data], 200);
    }
    public function getAttachmentByName(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                // Check organization assignments
                $workLocation = $data_user['findOra']->work_location_id;
                $seeAllDataLocation = SystemConfig::where('id', 26)->first();

                $name = $parameter['name'];

                $vhsRequest = VHSRequest::with(['details', 'customer'])
                    ->where('attachment', $name)
                    ->first();

                if ($workLocation != $seeAllDataLocation->value && $workLocation != $vhsRequest->work_location_id) {
                    $data['result'] = NULL;
                    $data['message'] = 'You are not allowed to access this data';
                    return response()->json(['data' => $data], 403);
                }

                $filePath = app()->basePath("public/uploads/vhs/$name");

                if (file_exists($filePath)) {
                    return response(file_get_contents($filePath), 200)->header('Content-Type', mime_content_type($filePath));
                } else {
                    $data['result'] = NULL;
                    $data['message'] = 'No attachment in storage found!';
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }
        return response()->json(['data' => $data], 200);
    }

    // BA Receipt
    public function BAReceipt(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $userId = $auth->userId;
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                // Check organization assignments
                $workLocation = $data_user['findOra']->work_location_id;

                $parameter = $request->all();
                $requestIds = $parameter['ids'];
                $BANumber = $parameter['BANumber'];
                $data = []; // Array untuk menyimpan hasil proses setiap ID

                if ($BANumber) {
                    foreach ($requestIds as $id) {
                        DB::beginTransaction();
                        try {
                            // Dapatkan request berdasarkan ID
                            $vhsRequest = VHSRequest::with('details')->where('id', $id)
                                ->where('latest_status', 'Reconsilled')
                                ->first();

                            if (!$vhsRequest) {
                                throw new \Exception("Request with ID $id not found or not in the correct status.");
                            }

                            if ($workLocation != $vhsRequest->work_location_id) {
                                throw new \Exception("You are not allowed to access this data");
                            }

                            // Buat koneksi ke SAP
                            $error_log = "error:import resource SAP config";
                            $config = [
                                'ashost' => env('SAP_AHOST'),
                                'sysnr' => env('SAP_SYSNR'),
                                'client' => env('SAP_CLIENT'),
                                'user' => env('SAP_USER'),
                                'passwd' => env('SAP_PASSWORD'),
                                'trace' => SapConnection::TRACE_LEVEL_OFF,
                            ];
                            try {
                                $options = ['use_function_desc_cache' => false];
                                $c = new SapConnection($config, $options);

                                // BAPI Confirm Transfer Order
                                $order_header_in = array(
                                    "PURCH_NO_C" => $BANumber
                                );
                                $order_header_inx = array(
                                    "UPDATEFLAG" => "U",
                                    "PURCH_NO_C" => "X"
                                );

                                $error_log = "error:access function SAP";
                                $f = $c->getFunction('BAPI_SALESDOCUMENT_CHANGE');

                                $query = array(
                                    'SALESDOCUMENT' => $vhsRequest->sales_order,
                                    'ORDER_HEADER_IN' => $order_header_in,
                                    'ORDER_HEADER_INX' => $order_header_inx
                                );

                                $result_query = $f->invoke($query);

                                $SAPReturn = $result_query['RETURN'][0];

                                $error_log = "error:processing results";
                                if (trim($SAPReturn['TYPE']) == "S" && trim($SAPReturn['MESSAGE']) == "VBAKKOM has been processed successfully") {
                                    $f_commit = $c->getFunction('BAPI_TRANSACTION_COMMIT');
                                    $f_commit->invoke();
                                } else {
                                    $return = $result_query['RETURN'];
                                    $errorMessages = [];

                                    // Untuk mendapatkan list error message
                                    foreach ($return as $entry) {
                                        if ($entry['TYPE'] == 'E') {
                                            $errorMessages[] = trim($entry['MESSAGE']);
                                        }
                                    }

                                    if (!empty($errorMessages)) {
                                        $errorDetails = implode(', ', $errorMessages);
                                    } else {
                                        $errorDetails = 'Unknown error';
                                    }

                                    throw new \Exception("$error_log : $errorDetails");
                                }

                                $f_vbak = $c->getFunction('RFC_READ_TABLE');
                                $result_vbak = $f_vbak->invoke([
                                    'QUERY_TABLE' => 'VBAK',
                                    'DELIMITER' => '|',
                                    'OPTIONS' => [
                                        [
                                            "TEXT" => "VBELN = '$vhsRequest->sales_order'"
                                        ]
                                    ],
                                    'FIELDS' => [
                                        [
                                            "FIELDNAME" => "NETWR",
                                            "OFFSET" => "000000",
                                            "LENGTH" => "000015", //000000
                                            "TYPE" => "C",
                                            "FIELDTEXT" => "Net Value of the Sales Order in Document Currency"
                                        ],
                                    ]
                                ]);

                                $amount = trim($result_vbak['DATA'][0]["WA"]) * 100;

                                $vhsRequest->update([
                                    'ba_number' => $BANumber,
                                    'latest_status' => 'BA Receipt',
                                    'amount' => $amount,
                                    'updated_by' => $userId
                                ]);

                                VHSRequestLog::create([
                                    "created_by" => $userId,
                                    "updated_by" => $userId,
                                    "vhs_request_id" => $id,
                                    "status" => "BA Receipt"
                                ]);

                                DB::commit();
                                $data[] = [
                                    'id' => $id,
                                    'status' => 'success',
                                    'message' => "BA Receipt successful for ID $id"
                                ];
                            } catch (SapException $ex) {
                                DB::rollBack();
                                $data[] = [
                                    'id' => $id,
                                    'status' => 'error',
                                    'error' => $error_log,
                                    'message' => $ex->getErrorInfo()
                                ];
                            }
                        } catch (\Exception $e) {
                            DB::rollBack();
                            $data[] = [
                                'id' => $id,
                                'status' => 'error',
                                'message' => $e->getMessage()
                            ];
                        }
                    }
                } else {
                    $data['result'] = NULL;
                    $data['message'] = 'Please input BA Number!';
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }

        return response()->json(['data' => $data], 200);
    }

    // Billing monitoring index
    public function billingMonitoringIndex(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();
        $parameter = $request->all();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                // Check organization assignments
                $workLocation = $data_user['findOra']->work_location_id;
                $seeAllDataLocation = SystemConfig::where('id', 26)->first();

                $perPage = $parameter['perPage'] ?? 5;
                $page = $parameter['page'] ?? 1;
                $status = $parameter['status'];
                $requestReference = $parameter['requestReference'] ?? null;
                $requestBy = $parameter['requestBy'] ?? null;
                $vhsNumber = $parameter['vhsNumber'] ?? null;
                $requestDate = $parameter['requestDate'] ?? null;
                $BAReceipt = $parameter['BAReceipt'] ?? null;
                $salesOrder = $parameter['salesOrder'] ?? null;
                $deliveryOrder = $parameter['deliveryOrder'] ?? null;
                $transferOrder = $parameter['transferOrder'] ?? null;
                $billingDoc = $parameter['billingDoc'] ?? null;
                $billingDate = $parameter['billingDate'] ?? null;
                $month = $parameter['month'] ?? date('m');
                $year = $parameter['year'] ?? date('Y');

                if ($status != "BA Receipt" && $status != "Ready to Billed" && $status != "Billed") {
                    $data['result'] = NULL;
                    $data['message'] = 'Invalid status!';
                    return response()->json(['data' => $data], 200);
                }

                if ($month && $requestDate) {
                    $requestDateCarbon = \Carbon\Carbon::parse($requestDate);
                    if ($requestDateCarbon->month != $month) {
                        $data['result'] = NULL;
                        $data['message'] = 'The month does not match the request date!';
                        return response()->json(['data' => $data], 200);
                    }
                }

                $query = VHSRequest::with([
                    'details',
                    'customer',
                    'logs'
                ])
                    ->whereHas('logs', function ($query) use ($month, $year) {
                        $query->where('status', 'Released')
                            ->whereMonth('created_at', $month)
                            ->whereYear('created_at', $year);
                    })
                    ->where('latest_status', $status);

                if ($workLocation != $seeAllDataLocation->value) {
                    $query->where('work_location_id', $workLocation);
                }

                if ($requestReference) {
                    $query->where('request_reference', 'like', "%$requestReference%");
                }
                if ($BAReceipt) {
                    $query->where('ba_number', 'like', "%$BAReceipt%");
                }
                if ($requestBy) {
                    $query->where('request_by', 'like', "%$requestBy%");
                }
                if ($vhsNumber) {
                    $query->where('vhs_number', 'like', "%$vhsNumber%");
                }
                if ($requestDate) {
                    $query->whereDate('request_date', $requestDate);
                }
                if ($salesOrder) {
                    $query->where('sales_order', 'like', "%$salesOrder%");
                }
                if ($deliveryOrder) {
                    $query->where('delivery_order', 'like', "%$deliveryOrder%");
                }
                if ($transferOrder) {
                    $query->where('transfer_order', 'like', "%$transferOrder%");
                }
                if ($billingDoc) {
                    $query->where('biling_doc', 'like', "%$billingDoc%");
                }
                if ($billingDate) {
                    $query->whereDate('billing_date', $billingDate);
                }

                $query->orderBy("request_date", "desc")
                    ->orderBy("request_reference")
                    ->orderBy("available_status", "desc");

                $data = $query->paginate($perPage, ['*'], 'page', $page);

                if ($data->isEmpty()) {
                    $data['result'] = NULL;
                    $data['message'] = 'No requests found!';
                    return response()->json(['data' => $data], 200);
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }
        return response()->json(['data' => $data], 200);
    }

    public function billingMonitoringSummary(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();
        $parameter = $request->all();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                // Check organization assignments
                $workLocation = $data_user['findOra']->work_location_id;
                $seeAllDataLocation = SystemConfig::where('id', 26)->first();
                $month = $parameter['month'] ?? null;
                $year = $parameter['year'] ?? null;

                if ($workLocation != $seeAllDataLocation->value) {
                    $data['BAReceived']['total'] = VHSRequestLog::where('status', 'BA Receipt')
                        ->whereHas('vhsRequest', function ($query) use ($month, $year, $workLocation) {
                            $query->whereHas('logs', function ($subQuery) use ($month, $year) {
                                $subQuery->where('status', 'Released')
                                    ->whereMonth('created_at', $month)
                                    ->whereYear('created_at', $year);
                            });
                            $query->where('work_location_id', $workLocation);
                        })
                        ->distinct('vhs_request_id')
                        ->count('vhs_request_id');
                    $data['readytoBilled']['total'] = VHSRequestLog::where('status', 'Ready to Billed')
                        ->whereHas('vhsRequest', function ($query) use ($month, $year, $workLocation) {
                            $query->whereHas('logs', function ($subQuery) use ($month, $year) {
                                $subQuery->where('status', 'Released')
                                    ->whereMonth('created_at', $month)
                                    ->whereYear('created_at', $year);
                            });
                            $query->where('work_location_id', $workLocation);
                        })
                        ->distinct('vhs_request_id')
                        ->count('vhs_request_id');
                    $data['billed']['total'] = VHSRequestLog::where('status', 'Billed')
                        ->whereHas('vhsRequest', function ($query) use ($month, $year, $workLocation) {
                            $query->whereHas('logs', function ($subQuery) use ($month, $year) {
                                $subQuery->where('status', 'Released')
                                    ->whereMonth('created_at', $month)
                                    ->whereYear('created_at', $year);
                            });
                            $query->where('work_location_id', $workLocation);
                        })
                        ->distinct('vhs_request_id')
                        ->count('vhs_request_id');
                    $data['all']['total'] = VHSRequestLog::whereIn('status', ['BA Receipt', 'Ready to Billed', 'Billed'])
                        ->whereHas('vhsRequest', function ($query) use ($month, $year, $workLocation) {
                            $query->whereHas('logs', function ($subQuery) use ($month, $year) {
                                $subQuery->where('status', 'Released')
                                    ->whereMonth('created_at', $month)
                                    ->whereYear('created_at', $year);
                            });
                            $query->where('work_location_id', $workLocation);
                        })
                        ->distinct('vhs_request_id')
                        ->count('vhs_request_id');

                    $totalPreviousBAReceived = VHSRequestLog::where('status', 'BA Receipt')
                        ->whereHas('vhsRequest', function ($query) use ($month, $year, $workLocation) {
                            $query->whereHas('logs', function ($subQuery) use ($month, $year) {
                                $subQuery->where('status', 'Released')
                                    ->whereMonth('created_at', $month - 1)
                                    ->whereYear('created_at', $year);
                            });
                            $query->where('work_location_id', $workLocation);
                        })
                        ->distinct('vhs_request_id')
                        ->count('vhs_request_id');
                    $totalPreviousReadytoBilled = VHSRequestLog::where('status', 'Ready to Billed')
                        ->whereHas('vhsRequest', function ($query) use ($month, $year, $workLocation) {
                            $query->whereHas('logs', function ($subQuery) use ($month, $year) {
                                $subQuery->where('status', 'Released')
                                    ->whereMonth('created_at', $month - 1)
                                    ->whereYear('created_at', $year);
                            });
                            $query->where('work_location_id', $workLocation);
                        })
                        ->distinct('vhs_request_id')
                        ->count('vhs_request_id');
                    $totalPreviousBilled = VHSRequestLog::where('status', 'Billed')
                        ->whereHas('vhsRequest', function ($query) use ($month, $year, $workLocation) {
                            $query->whereHas('logs', function ($subQuery) use ($month, $year) {
                                $subQuery->where('status', 'Released')
                                    ->whereMonth('created_at', $month - 1)
                                    ->whereYear('created_at', $year);
                            });
                            $query->where('work_location_id', $workLocation);
                        })
                        ->distinct('vhs_request_id')
                        ->count('vhs_request_id');
                    $totalPreviousAll = VHSRequestLog::whereIn('status', ['BA Receipt', 'Ready to Billed', 'Billed'])
                        ->whereHas('vhsRequest', function ($query) use ($month, $year, $workLocation) {
                            $query->whereHas('logs', function ($subQuery) use ($month, $year) {
                                $subQuery->where('status', 'Released')
                                    ->whereMonth('created_at', $month - 1)
                                    ->whereYear('created_at', $year);
                            });
                            $query->where('work_location_id', $workLocation);
                        })
                        ->distinct('vhs_request_id')
                        ->count('vhs_request_id');
                } else {
                    $data['BAReceived']['total'] = VHSRequestLog::where('status', 'BA Receipt')
                        ->whereHas('vhsRequest', function ($query) use ($month, $year) {
                            $query->whereHas('logs', function ($subQuery) use ($month, $year) {
                                $subQuery->where('status', 'Released')
                                    ->whereMonth('created_at', $month)
                                    ->whereYear('created_at', $year);
                            });
                        })
                        ->distinct('vhs_request_id')
                        ->count('vhs_request_id');
                    $data['readytoBilled']['total'] = VHSRequestLog::where('status', 'Ready to Billed')
                        ->whereHas('vhsRequest', function ($query) use ($month, $year) {
                            $query->whereHas('logs', function ($subQuery) use ($month, $year) {
                                $subQuery->where('status', 'Released')
                                    ->whereMonth('created_at', $month)
                                    ->whereYear('created_at', $year);
                            });
                        })
                        ->distinct('vhs_request_id')
                        ->count('vhs_request_id');
                    $data['billed']['total'] = VHSRequestLog::where('status', 'Billed')
                        ->whereHas('vhsRequest', function ($query) use ($month, $year) {
                            $query->whereHas('logs', function ($subQuery) use ($month, $year) {
                                $subQuery->where('status', 'Released')
                                    ->whereMonth('created_at', $month)
                                    ->whereYear('created_at', $year);
                            });
                        })
                        ->distinct('vhs_request_id')
                        ->count('vhs_request_id');
                    $data['all']['total'] = VHSRequestLog::whereIn('status', ['BA Receipt', 'Ready to Billed', 'Billed'])
                        ->whereHas('vhsRequest', function ($query) use ($month, $year) {
                            $query->whereHas('logs', function ($subQuery) use ($month, $year) {
                                $subQuery->where('status', 'Released')
                                    ->whereMonth('created_at', $month)
                                    ->whereYear('created_at', $year);
                            });
                        })
                        ->distinct('vhs_request_id')
                        ->count('vhs_request_id');

                    $totalPreviousBAReceived = VHSRequestLog::where('status', 'BA Receipt')
                        ->whereHas('vhsRequest', function ($query) use ($month, $year) {
                            $query->whereHas('logs', function ($subQuery) use ($month, $year) {
                                $subQuery->where('status', 'Released')
                                    ->whereMonth('created_at', $month - 1)
                                    ->whereYear('created_at', $year);
                            });
                        })
                        ->distinct('vhs_request_id')
                        ->count('vhs_request_id');
                    $totalPreviousReadytoBilled = VHSRequestLog::where('status', 'Ready to Billed')
                        ->whereHas('vhsRequest', function ($query) use ($month, $year) {
                            $query->whereHas('logs', function ($subQuery) use ($month, $year) {
                                $subQuery->where('status', 'Released')
                                    ->whereMonth('created_at', $month - 1)
                                    ->whereYear('created_at', $year);
                            });
                        })
                        ->distinct('vhs_request_id')
                        ->count('vhs_request_id');
                    $totalPreviousBilled = VHSRequestLog::where('status', 'Billed')
                        ->whereHas('vhsRequest', function ($query) use ($month, $year) {
                            $query->whereHas('logs', function ($subQuery) use ($month, $year) {
                                $subQuery->where('status', 'Released')
                                    ->whereMonth('created_at', $month - 1)
                                    ->whereYear('created_at', $year);
                            });
                        })
                        ->distinct('vhs_request_id')
                        ->count('vhs_request_id');
                    $totalPreviousAll = VHSRequestLog::whereIn('status', ['BA Receipt', 'Ready to Billed', 'Billed'])
                        ->whereHas('vhsRequest', function ($query) use ($month, $year) {
                            $query->whereHas('logs', function ($subQuery) use ($month, $year) {
                                $subQuery->where('status', 'Released')
                                    ->whereMonth('created_at', $month - 1)
                                    ->whereYear('created_at', $year);
                            });
                        })
                        ->distinct('vhs_request_id')
                        ->count('vhs_request_id');
                }

                $data['BAReceived']['percentage'] = $totalPreviousBAReceived != 0 ?
                    round((($data['BAReceived']['total'] - $totalPreviousBAReceived) / $totalPreviousBAReceived) * 100) :
                    $data['BAReceived']['total'] * 100;
                $data['readytoBilled']['percentage'] = $totalPreviousReadytoBilled != 0 ?
                    round((($data['readytoBilled']['total'] - $totalPreviousReadytoBilled) / $totalPreviousReadytoBilled) * 100) :
                    $data['readytoBilled']['total'] * 100;
                $data['billed']['percentage'] = $totalPreviousBilled != 0 ?
                    round((($data['billed']['total'] - $totalPreviousBilled) / $totalPreviousBilled) * 100) :
                    $data['billed']['total'] * 100;
                $data['all']['percentage'] = $totalPreviousAll != 0 ?
                    round((($data['all']['total'] - $totalPreviousAll) / $totalPreviousAll) * 100) :
                    $data['all']['total'] * 100;
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }
        return response()->json(['data' => $data], 200);
    }

    public function refreshStatus(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();
        $parameter = $request->all();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = (object) $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $userId = $auth->userId;

                $data_user = $this->globalController->get_info_user($auth->userId);

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                // Check organization assignments
                $workLocation = $data_user['findOra']->work_location_id;

                $ids = $parameter["ids"];
                $data = [];

                foreach ($ids as $id) {
                    DB::beginTransaction();
                    try {
                        $vhsRequest = VHSRequest::where('id', $id)
                            ->whereIn('latest_status', ['BA Receipt', 'Ready to Billed', 'Billed'])
                            ->first();

                        if (!$vhsRequest) {
                            throw new \Exception("Request with ID $id not found or not in the correct status.");
                        }

                        if ($workLocation != $vhsRequest->work_location_id) {
                            throw new \Exception("You are not allowed to access this data");
                        }

                        $error_log = "error:import resource SAP config";
                        $config = [
                            'ashost' => env('SAP_AHOST'),
                            'sysnr' => env('SAP_SYSNR'),
                            'client' => env('SAP_CLIENT'),
                            'user' => env('SAP_USER'),
                            'passwd' => env('SAP_PASSWORD'),
                            'trace' => SapConnection::TRACE_LEVEL_OFF,
                        ];

                        $error_log = "error:create connection SAP";
                        try {
                            $options = ['use_function_desc_cache' => false];
                            $c = new SapConnection($config, $options);

                            if ($vhsRequest->latest_status == "Ready to Billed" || $vhsRequest->latest_status == "BA Receipt") {
                                $error_log = "error:access function SAP";
                                $f = $c->getFunction('ZTSPFM_SD003');

                                $result_status = $f->invoke([
                                    'DO_NUMBER' => [
                                        ['DO_NUMBER' => $vhsRequest->delivery_order]
                                    ]
                                ]);
                                // print_r($result_status['BILLINGDOCLIST']);

                                if (count($result_status['BILLINGDOCLIST']) > 0 && $result_status['BILLINGDOCLIST'][0]['DO_NUMBER'] == $vhsRequest->delivery_order) {
                                    $vhsRequest->update([
                                        'updated_by' => $userId,
                                        'latest_status' => "Ready to Billed",
                                        'amount' => $result_status['BILLINGDOCLIST'][0]['NET_VALUE']
                                    ]);

                                    $vhsRequestLog = VHSRequestLog::where("vhs_request_id", $id)
                                        ->where("status", "Ready to Billed")
                                        ->first();

                                    if (!$vhsRequestLog) {
                                        VHSRequestLog::create([
                                            "created_by" => $userId,
                                            "updated_by" => $userId,
                                            "vhs_request_id" => $id,
                                            "status" => "Ready to Billed"
                                        ]);
                                    }
                                }
                            }

                            if ($vhsRequest->latest_status == "Billed" || $vhsRequest->latest_status == "Ready to Billed" || $vhsRequest->latest_status == "BA Receipt") {
                                $error_log = "error:access function SAP";
                                $f = $c->getFunction('ZTSPFM_SD004');

                                $result_status = $f->invoke([
                                    'DO_NUMBER' => [
                                        ['DO_NUMBER' => $vhsRequest->delivery_order]
                                    ]
                                ]);
                                // print_r($result_status['BILLINGDOCLIST']); exit();

                                if (count($result_status['BILLINGDOCLIST']) > 0 && $result_status['BILLINGDOCLIST'][0]['DO_NUMBER'] == $vhsRequest->delivery_order) {
                                    $vhsRequest->update([
                                        'updated_by' => $userId,
                                        'latest_status' => "Billed",
                                        'biling_doc' => $result_status['BILLINGDOCLIST'][0]['BILLING_TYPE'],
                                        'billing_date' => $result_status['BILLINGDOCLIST'][0]['BILLING_DATE'],
                                        'amount' => $result_status['BILLINGDOCLIST'][0]['NET_VALUE']
                                    ]);

                                    $vhsRequestLog = VHSRequestLog::where("vhs_request_id", $id)
                                        ->where("status", "Billed")
                                        ->first();

                                    if (!$vhsRequestLog) {
                                        VHSRequestLog::create([
                                            "created_by" => $userId,
                                            "updated_by" => $userId,
                                            "vhs_request_id" => $id,
                                            "status" => "Billed"
                                        ]);
                                    }
                                }
                            }

                            DB::commit();
                            $data[] = [
                                'id' => $id,
                                'status' => 'success',
                                'message' => "Refresh successful for ID $id"
                            ];
                        } catch (SapException $ex) {
                            DB::rollBack();
                            $data[] = [
                                'id' => $id,
                                'status' => 'error',
                                'error' => $error_log,
                                'message' => $ex->getMessage()
                            ];
                        }
                    } catch (\Exception $e) {
                        DB::rollBack();
                        $data[] = [
                            'id' => $id,
                            'status' => 'error',
                            'message' => $e->getMessage()
                        ];
                    }
                }
            } else {
                $data['result'] = NULL;
                $data['message'] = 'Token verification failed!';
            }
        } else {
            $data['result'] = NULL;
            $data['message'] = 'Authorization Required!';
        }
        return response()->json(['data' => $data], 200);
    }

    function convertValueToArray(string $value)
    {
        $newValues = explode('|', $value);

        $result = [];

        foreach ($newValues as $newValue) {
            list($key, $val) = explode(':', $newValue);
            $result[trim($key)] = trim($val);
        }

        return $result;
    }
}
