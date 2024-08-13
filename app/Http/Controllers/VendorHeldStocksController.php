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
            $auth = $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {

                $month = $parameter['month'];
                $year = $parameter['year'];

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
            $auth = $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $month = $parameter['month'];
                $year = $parameter['year'];

                $query = VHSRequest::whereMonth('trx_vhs_requests.created_at', $month)
                    ->whereYear('trx_vhs_requests.created_at', $year)
                    ->select(
                        DB::raw('trx_vhs_requests.request_reference as requestReference'),
                        DB::raw('MAX(trx_vhs_requests.request_by) as requestBy'),
                        DB::raw('MAX(trx_vhs_requests.latest_status) as latestStatus'),
                        DB::raw('SUM(trx_vhs_request_details.qty_request) as totalItems')
                    )
                    ->join('trx_vhs_request_details', 'trx_vhs_requests.id', '=', 'trx_vhs_request_details.vhs_request_id')
                    ->groupBy('trx_vhs_requests.request_reference', 'trx_vhs_requests.request_by')
                    ->orderBy(DB::raw('MAX(trx_vhs_requests.created_at)'), 'desc');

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
            $auth = $this->globalController->auth($bearerToken);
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
            $auth = $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $userId = $auth->userId;
                $requestReference = $parameter['requestReference'];
                $customerId = $parameter['customerId'];
                $requestDate = $parameter['requestDate'];
                $items = $parameter['items'];

                $customer = Customer::where('id', $customerId)->first();

                if (isset($customer)) {
                    $customerStorage = CustomerStorage::where('customer_id', $customerId)
                        ->with('workLocation')
                        ->first();
                    $site = $customerStorage->workLocation->code;
                    $sname = strtolower($customerStorage->workLocation->sname);
                    $plant = preg_match('/^\d+/', $sname, $matches) ? $matches[0] : 0;

                    $lastRequest = VHSRequest::whereRaw('vhs_number LIKE ?', ["%$site%"])->count();
                    $nextNumber = $lastRequest > 0 ? $lastRequest + 1 : 1;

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
                        $f = $c->getFunction('ZFMMM018');

                        $result_status = array();

                        foreach ($items as $item) {
                            $result_status[] = $f->invoke([
                                "MATNR" => strval($item["partNumber"]),
                                "WERKS" => strval($plant),
                                "LGORT" => strval($customerStorage->storage_location)
                            ]);
                        }

                        $c->close();

                        if (count($result_status) != 0) {
                            $availableItems = [];
                            $unavailableItems = [];

                            for ($i = 0; $i < count($result_status); $i++) {
                                $value = $result_status[$i]['WMARD'];
                                $item = $items[$i];

                                // Jika stok kurang dari permintaan
                                if ($value['LABST'] < $item['qty']) {
                                    // Barang yang tersedia
                                    if ($value['LABST'] > 0) {
                                        $availableItems[] = [
                                            'partNumber' => $item['partNumber'],
                                            'description' => $item["description"],
                                            'qty' => $value['LABST']
                                        ];
                                    }

                                    // Barang yang tidak tersedia
                                    $unavailableItems[] = [
                                        'partNumber' => $item['partNumber'],
                                        'description' => $item["description"],
                                        'qty' => $item['qty'] - $value['LABST']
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
                                        "request_by" => $customer->company_name,
                                        "vhs_number" => "VHS/$site/$nextNumber",
                                        "request_date" => $requestDate,
                                        "available_status" => "Yes",
                                        "latest_status" => "Submitted"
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
                                        "request_by" => $customer->company_name,
                                        "vhs_number" => "VHS/$site/$nextNumber",
                                        "request_date" => $requestDate,
                                        "available_status" => "No",
                                        "latest_status" => "Submitted"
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

    public function getWRDetailByRequestReference(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $requestReference = $parameter['requestReference'];
                $requestBy = $parameter['requestBy'];

                $vhsRequests = VHSRequest::with('details')
                    ->where('request_reference', $requestReference)
                    ->where('request_by', $requestBy)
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
            $auth = $this->globalController->auth($bearerToken);
            $perPage = $parameter['perPage'] ?? 5;
            $page = $parameter['page'] ?? 1;
            $status = $parameter['status'];
            $requestReference = $parameter['requestReference'] ?? null;
            $isAvailable = $parameter['isAvailable'] ?? null;
            $requestBy = $parameter['requestBy'] ?? null;
            $vhsNumber = $parameter['vhsNumber'] ?? null;
            $requestDate = $parameter['requestDate'] ?? null;

            if (!isset($auth->original['error'])) {
                if ($status != "Submitted" && $status != "Released" && $status != "Reconsilled") {
                    $data['result'] = NULL;
                    $data['message'] = 'Invalid status!';
                    return response()->json(['data' => $data], 200);
                }

                $query = VHSRequest::with([
                    'details' => function ($query) {
                        $query->select('id', 'vhs_request_id', 'part_number', 'part_description', 'qty_request');
                    }
                ])
                    ->where('latest_status', $status)
                    ->select('id', 'request_reference', 'available_status', 'latest_status', 'request_by', 'vhs_number', 'request_date', 'amount', 'attachment')
                    ->orderBy("request_date")
                    ->orderBy("request_reference")
                    ->orderBy("available_status", "desc");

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

                $data = $query->paginate($perPage, ['*'], 'page', $page);

                if (count($data) == 0) {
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
            $auth = $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $userId = $auth->userId;
                $newQty = $parameter['newQty'];
                $detail = VHSRequestDetail::find($id);
                if (!$detail) {
                    $data['result'] = NULL;
                    $data['message'] = 'Detail not found!';
                    return response()->json(['data' => $data], 200);
                }

                $request = VHSRequest::find($detail->vhs_request_id);
                if (!$request) {
                    $data['result'] = NULL;
                    $data['message'] = 'Request not found!';
                    return response()->json(['data' => $data], 200);
                }

                $materialNumber = $detail->part_number;
                $customerStorage = CustomerStorage::where('customer_id', $request->customer_id)
                    ->with('workLocation')
                    ->first();
                $site = $customerStorage->workLocation->code;
                $sname = strtolower($customerStorage->workLocation->sname);
                $plant = preg_match('/^\d+/', $sname, $matches) ? $matches[0] : 0;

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
                    $f = $c->getFunction('ZFMMM018');
                    $result_status = $f->invoke([
                        "MATNR" => strval($materialNumber),
                        "WERKS" => strval($plant),
                        "LGORT" => strval($customerStorage->storage_location)
                    ]);
                    $c->close();

                    $stock = $result_status['WMARD']['LABST'];

                    if ($newQty <= $stock) {
                        // Update request detail yang sudah ada
                        $detail->qty_request = $newQty;
                        $detail->updated_by = $userId;
                        $detail->save();

                        $data['result'] = NULL;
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
                            ->where('available_status', 'No')
                            ->first();

                        if ($noStatusRequest) {
                            $noStatusDetail = VHSRequestDetail::where('vhs_request_id', $noStatusRequest->id)
                                ->where('part_number', $materialNumber)
                                ->first();

                            if ($noStatusDetail) {
                                $noStatusDetail->qty_request = $extraQty;
                                $detail->updated_by = $userId;
                                $noStatusDetail->save();
                            } else {
                                VHSRequestDetail::create([
                                    "created_by" => $userId,
                                    "updated_by" => $userId,
                                    "vhs_request_id" => $noStatusRequest->id,
                                    "part_number" => $detail->part_number,
                                    "part_description" => $detail->part_description,
                                    "qty_request" => $extraQty
                                ]);
                            }
                        } else {
                            $newRequest = VHSRequest::create([
                                "created_by" => $userId,
                                "updated_by" => $userId,
                                "request_reference" => $request->request_reference,
                                "customer_id" => $request->customer_id,
                                "request_by" => $request->request_by,
                                "vhs_number" => 'VHS/' . $site . '/' . (VHSRequest::whereRaw('vhs_number LIKE ?', ["%$site%"])->count() + 1),
                                "request_date" => $request->request_date,
                                "available_status" => "No",
                                "latest_status" => "Submitted"
                            ]);

                            VHSRequestDetail::create([
                                "created_by" => $userId,
                                "updated_by" => $userId,
                                "vhs_request_id" => $newRequest->id,
                                "part_number" => $detail->part_number,
                                "part_description" => $detail->part_description,
                                "qty_request" => $extraQty
                            ]);
                        }

                        $data['result'] = NULL;
                        $data['message'] = 'Detail updated successfully with new request created!';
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
            $auth = $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $vhsDetail = VHSRequestDetail::find($id);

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
            $auth = $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $data_user = $this->globalController->get_info_user($auth->userId);

                $employeeName = $parameter['employeeName'];

                if ($data_user['status'] == 500) {
                    return response()->json(['status' => 500, 'values' => $data_user['values']]);
                }

                $employees = Employee::where('employee_status', 1)
                    ->whereRaw('full_name LIKE ?', ["%$employeeName%"])
                    ->get();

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

    public function release(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $userId = $auth->userId;
                $parameter = $request->all();

                $reqDeliveryDate = $parameter["reqDeliveryDate"];
                $custReferenceDate = $parameter["custReferenceDate"];

                DB::beginTransaction();

                // Dapatkan request berdasarkan ID
                $vhsRequest = VHSRequest::with('details')->where('id', $id)
                    ->where('available_status', 'Yes')
                    ->where('latest_status', 'Submitted')
                    ->first();

                if (!$vhsRequest) {
                    $data['result'] = NULL;
                    $data['message'] = 'Request not found or not in the correct status.';
                    return response()->json(['data' => $data], 200);
                }

                $customerStorage = CustomerStorage::where('customer_id', $request->customer_id)
                    ->with('workLocation')
                    ->first();
                $site = $customerStorage->workLocation->code;

                $sname = strtolower($customerStorage->workLocation->sname);
                $plant = preg_match('/^\d+/', $sname, $matches) ? $matches[0] : 0;

                $workArea = WorkArea::where('work_location_id', $customerStorage->work_location_id);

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
                    $f = $c->getFunction('ZFMMM018');

                    // Cek stok barang di SAP
                    $isStockAvailable = true;
                    foreach ($vhsRequest->details as $item) {
                        $result = $f->invoke([
                            'MATNR' => strval($item->part_number),
                            'WERKS' => strval($plant),
                            'LGORT' => strval($customerStorage->storage_location)
                        ]);

                        if ($result['WMARD']['LABST'] < $item->qty_request) {
                            $isStockAvailable = false;
                            break;
                        }
                    }

                    if ($isStockAvailable == false) {
                        $vhsRequest->update(['available_status' => 'No', 'updated_by' => $userId]);
                        $data['result'] = NULL;
                        $data['message'] = 'Stock is not sufficient in SAP.';
                        return response()->json(['data' => $data], 200);
                    }

                    // BAPI Create Sales Order
                    $order_header_in = array();
                    $order_header_inx = array();
                    $order_items_in = array();
                    $order_items_inx = array();
                    $order_partners = array();
                    $order_schedule_in = array();
                    $order_schedule_inx = array();

                    $error_log = "error_05";
                    $f = $c->getFunction('BAPI_SALESORDER_CREATEFROMDAT2');

                    // ORDER_HEADER_IN
                    $order_header_in = array(
                        "DOC_TYPE" => $salesDocumentType->value,
                        "SALES_ORG" => $salesOrganization->value,
                        "DISTR_CHAN" => $this->convertValueToArray($distributionChannel->value)["Trade"],
                        "DIVISION" => $this->convertValueToArray($division->value)["Part"],
                        "SALES_GRP" => $this->convertValueToArray($salesGroup->value)[strval($plant)],
                        "SALES_OFF" => $plant,
                        "REQ_DATE_H" => date('Ymd', $reqDeliveryDate),
                        "PURCH_DATE" => date('Ymd', $custReferenceDate),
                        "INCOTERMS1" => "LOC",
                        "INCOTERMS2" => $workArea->code,
                        "PMNTTRMS" => "C030",
                        "PRICE_DATE" => date('Ymd'),
                        "CUST_GRP1" => "CPR",
                        "PURCH_NO_C" => "-",
                        "CURRENCY" => "IDR"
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
                    // Sold to Party
                    $order_partners[] = array(
                        "PARTN_ROLE" => "SP",
                        "PARTN_NUMB" => $parameter['soldToParty']
                    );

                    // Ship to Party
                    $order_partners[] = array(
                        "PARTN_ROLE" => "SH",
                        "PARTN_NUMB" => $parameter['shipToParty']
                    );

                    // Bill to Party
                    $order_partners[] = array(
                        "PARTN_ROLE" => "BP",
                        "PARTN_NUMB" => $parameter['billToParty']
                    );

                    // Payer
                    $order_partners[] = array(
                        "PARTN_ROLE" => "PY",
                        "PARTN_NUMB" => $parameter['payer']
                    );

                    // End Customer
                    $order_partners[] = array(
                        "PARTN_ROLE" => "ZC",
                        "PARTN_NUMB" => $parameter['endCustomer']
                    );

                    // Customer Group
                    $order_partners[] = array(
                        "PARTN_ROLE" => "ZG",
                        "PARTN_NUMB" => $parameter['customerGroup']
                    );

                    // Sales Employee
                    $order_partners[] = array(
                        "PARTN_ROLE" => "SE",
                        "PARTN_NUMB" => $parameter['salesEmployee']
                    );

                    // Sales Employee 2
                    $order_partners[] = array(
                        "PARTN_ROLE" => "S2",
                        "PARTN_NUMB" => $parameter['salesEmployee2']
                    );

                    // Marketing Representative
                    $order_partners[] = array(
                        "PARTN_ROLE" => "ZM",
                        "PARTN_NUMB" => $parameter['marketingRepresentative']
                    );

                    $item_no = 10;

                    // ORDER ITEMS
                    $list_item = $parameter['items'];
                    for ($i = 0; $i < count($list_item); $i++) {
                        $order_items_in[] = array(
                            "ITM_NUMBER" => $item_no,
                            "MATERIAL" => $list_item[$i]['material'],
                            "PLANT" => $list_item[$i]['plant'],
                            "STORE_LOC" => $list_item[$i]['storageLocation'],
                            "TARGET_QTY" => $list_item[$i]['qty'],
                            "TARGET_QU" => "ST",
                            "GROSS_WGHT" => 100,
                            "NET_WEIGHT" => 100,
                            "UNTOF_WGHT" => "G",
                            "SHIP_TYPE" => 21
                        );

                        $order_items_inx[] = array(
                            "ITM_NUMBER" => $item_no,
                            "MATERIAL" => "X",
                            "PLANT" => "X",
                            "STORE_LOC" => "X",
                            "TARGET_QTY" => "X",
                            "TARGET_QU" => "X",
                            "GROSS_WGHT" => "X",
                            "NET_WEIGHT" => "X",
                            "UNTOF_WGHT" => "X",
                            "SHIP_TYPE" => "X"
                        );

                        $order_schedule_in[] = array(
                            "ITM_NUMBER" => $item_no,
                            "REQ_QTY" => $list_item[$i]['qty']
                        );

                        $order_schedule_inx[] = array(
                            "ITM_NUMBER" => $item_no,
                            "REQ_QTY" => "X"
                        );

                        $item_no += 10;
                    }

                    $query = array(
                        'ORDER_HEADER_IN' => $order_header_in,
                        'ORDER_HEADER_INX' => $order_header_inx,
                        'ORDER_ITEMS_IN' => $order_items_in,
                        'ORDER_ITEMS_INX' => $order_items_inx,
                        'ORDER_PARTNERS' => $order_partners,
                        'ORDER_SCHEDULE_IN' => $order_schedule_in,
                        'ORDER_SCHEDULE_INX' => $order_schedule_inx,
                    );

                    $result_query = $f->invoke($query);

                    $error_log = "error:processing results";
                    if (trim($result_query['SALESDOCUMENT']) != '' && $result_query['SALESDOCUMENT'] != null) {
                        $f_commit = $c->getFunction('BAPI_TRANSACTION_COMMIT');
                        $f_commit->invoke();
                    } else {
                        $return = $result_query['RETURN'];
                        $result_test = '';
                        //untuk dapetin list error message
                        for ($i = 0; $i < count($return); $i++) {
                            if ($return[$i]['TYPE'] == 'E') {
                                $result_test .= $return[$i]['MESSAGE'] . '-';
                            }
                        }
                        $data['result'] = $result_test;
                        $data['message'] = $error_log;
                    }

                    // BAPI Create Delivery Order
                    $sales_order_items = array();

                    $error_log = "error_05";
                    $f = $c->getFunction('BAPI_OUTB_DELIVERY_CREATE_SLS');

                    $item_no = 10;

                    for ($i = 0; $i < count($list_item); $i++) {
                        $sales_order_items[] = array(
                            "REF_DOC" => $result_query['SALESDOCUMENT'],
                            "REF_ITEM" => $item_no,
                            "DLV_QTY" => $list_item[$i]['qty'],
                            "SALES_UNIT" => $this->convertValueToArray($targetQtyUom->value)["PC"]
                        );

                        $item_no += 10;
                    }

                    $query = array(
                        'SHIP_POINT' => $plant,
                        'DUE_DATE' => date('Ymd'),
                        'SALES_ORDER_ITEMS' => $sales_order_items,
                    );

                    $result_query = $f->invoke($query);

                    $error_log = "error:processing results";
                    if (trim($result_query['DELIVERY']) != '' && $result_query['DELIVERY'] != null) {
                        $f_commit = $c->getFunction('BAPI_TRANSACTION_COMMIT');
                        $f_commit->invoke();
                    } else {
                        $return = $result_query['RETURN'];
                        $result_test = '';
                        //untuk dapetin list error message
                        for ($i = 0; $i < count($return); $i++) {
                            if ($return[$i]['TYPE'] == 'E') {
                                $result_test .= $return[$i]['MESSAGE'] . '-';
                            }
                        }
                        $data['result'] = $result_test;
                        $data['message'] = $error_log;
                    }

                    // Update status menjadi Released
                    $vhsRequest->update([
                        'latest_status' => 'Released',
                        'updated_by' => $userId
                    ]);

                    VHSRequestLog::create([
                        "created_by" => $userId,
                        "updated_by" => $userId,
                        "vhs_request_id" => $request->id,
                        "status" => "Released"
                    ]);

                    DB::commit();
                    $data['result'] = NULL;
                    $data['message'] = 'Request released successfully.';
                } catch (SapException $ex) {
                    DB::rollback();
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

    public function bulkRelease(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $userId = $auth->userId;
                $parameter = $request->all();
                $requestIds = $parameter['ids'];

                DB::beginTransaction();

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
                    // Buat koneksi ke SAP

                    $options = ['use_function_desc_cache' => false];
                    $c = new SapConnection($config, $options);

                    $error_log = "error:access function SAP";
                    $f = $c->getFunction('ZFMMM018');

                    foreach ($requestIds as $id) {
                        // Dapatkan request berdasarkan ID
                        $vhsRequest = VHSRequest::with('details')->where('id', $id)
                            ->where('available_status', 'Yes')
                            ->where('latest_status', 'Submitted')
                            ->first();

                        if (!$vhsRequest) {
                            continue; // Skip jika request tidak ditemukan atau tidak dalam status yang benar
                        }

                        $customerStorage = CustomerStorage::where('customer_id', $vhsRequest->customer_id)->first();

                        $sname = strtolower($customerStorage->workLocation->sname);
                        $plant = preg_match('/^\d+/', $sname, $matches) ? $matches[0] : 0;

                        // Cek stok barang di SAP
                        $isStockAvailable = true;
                        foreach ($vhsRequest->details as $item) {
                            $result = $f->invoke([
                                'MATNR' => strval($item->part_number),
                                'WERKS' => strval($plant),
                                'LGORT' => strval($customerStorage->storage_location)
                            ]);

                            if ($result['WMARD']['LABST'] < $item->qty_request) {
                                $isStockAvailable = false;
                                break;
                            }
                        }

                        if ($isStockAvailable) {
                            // Update status menjadi Released

                            $vhsRequest->update([
                                'latest_status' => 'Released',
                                'updated_by' => $userId
                            ]);
                        } else {
                            $vhsRequest->update([
                                'available_status' => 'No',
                                'updated_by' => $userId
                            ]);
                        }
                    }

                    DB::commit();
                    $data['result'] = NULL;
                    $data['message'] = 'Requests released successfully.';
                } catch (SapException $ex) {
                    DB::rollback();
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

    public function uploadAttachment(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $parameter = $request->all();

                // Validasi file
                $validator = app('validator')->make($request->all(), [
                    'attachment' => 'mimes:pdf|max:51200', // Validasi hanya menerima file PDF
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
                        return response()->json(['data' => $data], 200);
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
            $auth = $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $parameter = $request->all();

                $vhsRequests = VHSRequest::where('id', $id)->first();

                if ($vhsRequests) {
                    $attachment = $vhsRequests->attachment;

                    if (!$attachment) {
                        $data['result'] = NULL;
                        $data['message'] = 'No attachment uploaded!';
                        return response()->json(['data' => $data], 200);
                    }

                    $filePath = app()->basePath("public/uploads/vhs/$attachment");

                    if (file_exists($filePath)) {
                        if (unlink($filePath)) {
                            $vhsRequests->attachment = null;
                            $vhsRequests->save();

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
            $auth = $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $userId = $auth->userId;
                $requestNo = VHSRequest::where('id', $id)
                    ->where('available_status', 'No')
                    ->where('latest_status', 'Submitted')
                    ->first();

                if ($requestNo) {
                    $requestReference = $requestNo->request_reference;
                    $customerStorage = CustomerStorage::where('customer_id', $requestNo->customer_id)
                        ->with('workLocation')
                        ->first();
                    $site = strtolower($customerStorage->workLocation->sname);
                    $plant = preg_match('/^\d+/', $site, $matches) ? $matches[0] : 0;

                    // Ambil request terkait dengan request_reference yang sama dan available_status 'Yes'
                    $yesRequest = VHSRequest::where('request_reference', $requestReference)
                        ->where('available_status', 'Yes')
                        ->first();

                    $noDetails = VHSRequestDetail::where('vhs_request_id', $requestNo->id)->get();
                    $details = $noDetails;

                    if ($yesRequest) {
                        if ($yesRequest->latest_status == 'Submitted') {
                            $yesDetails = VHSRequestDetail::where('vhs_request_id', $yesRequest->id)->get();
                            $details = $yesDetails->merge($noDetails);
                        }
                    }

                    // Menggabungkan kuantitas barang yang sama dari kedua request
                    $materialQty = [];
                    foreach ($details as $detail) {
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
                        $f = $c->getFunction('ZFMMM018');
                        $result_status = [];

                        foreach ($materialQty as $materialNumber => $qty) {
                            $result = $f->invoke([
                                "MATNR" => strval($materialNumber),
                                "WERKS" => strval($plant),
                                "LGORT" => strval($customerStorage->storage_location)
                            ]);
                            $result_status[] = [
                                'materialNumber' => $materialNumber,
                                'requestedQty' => $qty,
                                'availableQty' => $result['WMARD']['LABST']
                            ];
                        }
                        $c->close();

                        // Proses hasil pengecekan stok
                        $isAllAvailable = true;

                        foreach ($result_status as $result) {
                            if ($result['requestedQty'] > $result['availableQty']) {
                                $isAllAvailable = false;
                                break;
                            }
                        }

                        if ($isAllAvailable) {
                            // Jika semua stok mencukupi, ubah available_status menjadi 'Yes'
                            $requestNo->available_status = 'Yes';
                            $requestNo->updated_by = $userId;
                            $requestNo->save();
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
            $auth = $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $userId = $auth->userId;
                $parameter = $request->all();
                $requestIds = $parameter['ids'];

                foreach ($requestIds as $id) {
                    // Dapatkan request berdasarkan ID
                    $vhsRequest = VHSRequest::with('details')->where('id', $id)
                        ->where('latest_status', 'Released')
                        ->first();

                    if (!$vhsRequest) {
                        continue; // Skip jika request tidak ditemukan atau tidak dalam status yang benar
                    }

                    $vhsRequest->update([
                        'latest_status' => 'Reconsilled',
                        'updated_by' => $userId
                    ]);

                    VHSRequestLog::create([
                        "created_by" => $userId,
                        "updated_by" => $userId,
                        "vhs_request_id" => $id,
                        "status" => "Reconsilled"
                    ]);
                }
                $data['result'] = NULL;
                $data['message'] = 'Requests reconsilled successfully.';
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

    public function getAttachment(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {

                $vhsRequests = VHSRequest::where('id', $id)->first();

                if ($vhsRequests) {
                    $attachment = $vhsRequests->attachment;

                    if (!$attachment) {
                        $data['result'] = NULL;
                        $data['message'] = 'No attachment uploaded!';
                        return response()->json(['data' => $data], 200);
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
            $auth = $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $name = $parameter['name'];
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
            $auth = $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $userId = $auth->userId;
                $parameter = $request->all();
                $requestIds = $parameter['ids'];
                $BANumber = $parameter['BANumber'];

                if ($BANumber) {
                    foreach ($requestIds as $id) {
                        // Dapatkan request berdasarkan ID
                        $vhsRequest = VHSRequest::with('details')->where('id', $id)
                            ->where('latest_status', 'Reconsilled')
                            ->first();

                        if (!$vhsRequest) {
                            continue; // Skip jika request tidak ditemukan atau tidak dalam status yang benar
                        }

                        $vhsRequest->update([
                            'ba_number' => $BANumber,
                            'latest_status' => 'BA Receipt',
                            'updated_by' => $userId
                        ]);

                        VHSRequestLog::create([
                            "created_by" => $userId,
                            "updated_by" => $userId,
                            "vhs_request_id" => $id,
                            "status" => "BA Receipt"
                        ]);
                    }
                    $data['result'] = NULL;
                    $data['message'] = 'Requests status changed to BA Receipt successfully.';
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
            $auth = $this->globalController->auth($bearerToken);
            $perPage = $parameter['perPage'] ?? 5;
            $page = $parameter['page'] ?? 1;
            $status = $parameter['status'];
            $requestReference = $parameter['requestReference'] ?? null;
            $requestBy = $parameter['requestBy'] ?? null;
            $vhsNumber = $parameter['vhsNumber'] ?? null;
            $requestDate = $parameter['requestDate'] ?? null;
            $BAReceipt = $parameter['BAReceipt'] ?? null;
            $month = $parameter['month'] ?? date('m');
            $year = $parameter['year'] ?? date('Y');

            if (!isset($auth->original['error'])) {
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
                    'details' => function ($query) {
                        $query->select('id', 'vhs_request_id', 'part_number', 'part_description', 'qty_request');
                    }
                ])
                    ->where('latest_status', $status)
                    ->select('id', 'request_reference', 'ba_number', 'latest_status', 'request_by', 'vhs_number', 'request_date', 'amount', 'attachment')
                    ->whereMonth('request_date', $month)
                    ->whereYear('request_date', $year);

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

                $data = $query->paginate($perPage, ['*'], 'page', $page);

                if (count($data) == 0) {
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
            $auth = $this->globalController->auth($bearerToken);
            $month = $parameter['month'] ?? null;
            $year = $parameter['year'] ?? null;

            if (!isset($auth->original['error'])) {
                $data['BAReceived']['total'] = VHSRequest::where('latest_status', 'BA Receipt')
                    ->whereMonth('request_date', $month)
                    ->whereYear('request_date', $year)
                    ->count();
                $data['readytoBilled']['total'] = VHSRequest::where('latest_status', 'Ready to Billed')
                    ->whereMonth('request_date', $month)
                    ->whereYear('request_date', $year)
                    ->count();
                $data['billed']['total'] = VHSRequest::where('latest_status', 'Billed')
                    ->whereMonth('request_date', $month)
                    ->whereYear('request_date', $year)
                    ->count();
                $data['all']['total'] = VHSRequest::whereIn('latest_status', ['BA Receipt', 'Ready to Billed', 'Billed'])
                    ->whereMonth('request_date', $month)
                    ->whereYear('request_date', $year)
                    ->count();

                $totalPreviousBAReceived = VHSRequest::where('latest_status', 'BA Receipt')
                    ->whereMonth('request_date', $month - 1)
                    ->whereYear('request_date', $year)
                    ->count();
                $totalPreviousReadytoBilled = VHSRequest::where('latest_status', 'Ready to Billed')
                    ->whereMonth('request_date', $month - 1)
                    ->whereYear('request_date', $year)
                    ->count();
                $totalPreviousBilled = VHSRequest::where('latest_status', 'Billed')
                    ->whereMonth('request_date', $month - 1)
                    ->whereYear('request_date', $year)
                    ->count();
                $totalPreviousAll = VHSRequest::whereIn('latest_status', ['BA Receipt', 'Ready to Billed', 'Billed'])
                    ->whereMonth('request_date', $month - 1)
                    ->whereYear('request_date', $year)
                    ->count();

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
            $auth = $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $userId = $auth->userId;
                $status = $parameter['status'];
                $month = $parameter['month'];
                $year = $parameter['year'];

                $dateFrom = $year . '-' . $month . '-01';
                $dateTo = date('Y-m-t', strtotime($dateFrom));

                if (!$status) {
                    $data['result'] = NULL;
                    $data['message'] = 'Please input status!';
                    return response()->json(['data' => $data], 200);
                }

                $SAPFunction = array('ZTSPFM_SD003', 'ZTSPFM_SD004');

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
                    foreach ($SAPFunction as $function) {
                        $options = ['use_function_desc_cache' => false];
                        $c = new SapConnection($config, $options);

                        $error_log = "error:access function SAP";
                        $f = $c->getFunction($function);

                        $result_status = $f->invoke([
                            'BILLINGDATEFROM' => date('Ymd', strtotime($dateFrom)),
                            'BILLINGDATETO' => date('Ymd', strtotime($dateTo))
                        ]);

                        $c->close();

                        foreach ($result_status['BILLINGDOCLIST'] as $result) {
                            $request = VHSRequest::where('delivery_order', $result['DO_NUMBER'])->first();

                            if ($request) {
                                $request->update([
                                    'updated_by' => $userId,
                                    'latest_status' => $status
                                ]);

                                VHSRequestLog::create([
                                    "created_by" => $userId,
                                    "updated_by" => $userId,
                                    "vhs_request_id" => $request->id,
                                    "status" => $status
                                ]);
                            }
                        }
                    }

                    $data['result'] = NULL;
                    $data['message'] = 'Status refreshed successfully!';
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
