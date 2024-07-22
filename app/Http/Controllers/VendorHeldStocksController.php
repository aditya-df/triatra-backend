<?php

namespace App\Http\Controllers;

set_time_limit(0);
ini_set('memory_limit', '2G');

use SAPNWRFC\Connection as SapConnection;
use SAPNWRFC\Exception as SapException;
use App\Http\Controllers\GlobalController;

use App\Models\User;
use App\Models\UserToken;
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
                    ->groupBy('trx_vhs_requests.request_reference')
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

    public function getCustomer(Request $request)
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
                    ->whereRaw('LOWER(company_name) LIKE ?', ["%$customerName%"])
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
                    $site = '';
                    $sname = strtolower($customerStorage->workLocation->sname);
                    $plant = preg_match('/^\d+/', $sname, $matches) ? $matches[0] : 0;

                    if (strpos($sname, 'tanjung redeb') !== false) {
                        $site = 'TJR';
                    } else if (strpos($sname, 'melak') !== false) {
                        $site = 'MLK';
                    } else if (strpos($sname, 'tanjung') !== false) {
                        $site = 'TJG';
                    } else if (strpos($sname, 'tabang') !== false) {
                        $site = 'TBG';
                    } else if (strpos($sname, 'sangatta') !== false) {
                        $site = 'SGT';
                    } else {
                        $data['result'] = NULL;
                        $data['message'] = 'Invalid site!';
                        return response()->json(['data' => $data], 200);
                    }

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
    public function getAllWRByStatus(Request $request)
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
                $query = VHSRequest::with([
                    'details' => function ($query) {
                        $query->select('id', 'vhs_request_id', 'part_number', 'part_description', 'qty_request');
                    }
                ])
                    ->where('latest_status', $status)
                    ->select('id', 'request_reference', 'latest_status', 'request_by', 'vhs_number', 'request_date')
                    ->orderByRaw("CASE WHEN available_status = 'Yes' THEN 0 ELSE 1 END");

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
                    $query->where('vhs_number', $vhsNumber);
                }
                if ($requestDate) {
                    $query->whereDate('request_date', $requestDate);
                }

                $data = $query->paginate($perPage, ['*'], 'page', $page);

                // if (count($data) ==) {
                //     # code...
                // }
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
                $site = '';
                $sname = strtolower($customerStorage->workLocation->sname);
                $plant = preg_match('/^\d+/', $sname, $matches) ? $matches[0] : 0;

                if (strpos($sname, 'tanjung redeb') !== false) {
                    $site = 'TJR';
                } else if (strpos($sname, 'melak') !== false) {
                    $site = 'MLK';
                } else if (strpos($sname, 'tanjung') !== false) {
                    $site = 'TJG';
                } else if (strpos($sname, 'tabang') !== false) {
                    $site = 'TBG';
                } else if (strpos($sname, 'sangatta') !== false) {
                    $site = 'SGT';
                    // } else {
                    //     $data['result'] = NULL;
                    //     $data['message'] = 'Invalid site!';
                    //     return response()->json(['data' => $data], 200);
                    // }
                } else {
                    $site = 'TES';
                }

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
                    }

                    $data['result'] = NULL;
                    $data['message'] = 'Detail deleted successfully!';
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

    public function release(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $parameter = $request->all();

                // Validasi file
                $validator = app('validator')->make($request->all(), [
                    'attachment' => 'mimes:jpeg,png,jpg,gif,pdf|max:51200', // Validasi hanya menerima file gambar dan PDF
                ]);

                if ($validator->fails()) {
                    $data['result'] = NULL;
                    $data['message'] = $validator->errors();
                    return response()->json(['data' => $data], 200);
                }

                $file = $request->file('attachment');
                if ($file) {
                    $fileName = $auth->userId . '-' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();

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

                    $customerStorage = CustomerStorage::where('customer_id', $vhsRequest->customer_id)->first();

                    $sname = strtolower($customerStorage->workLocation->sname);
                    $plant = preg_match('/^\d+/', $sname, $matches) ? $matches[0] : 0;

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

                        if ($isStockAvailable) {
                            // Update status menjadi Released
                            $file->move(app()->basePath('public/uploads/vhs'), $fileName);

                            $vhsRequest->update([
                                'attachment' => $fileName,
                                'latest_status' => 'Released'
                            ]);
                        } else {
                            $vhsRequest->update(['available_status' => 'No']);
                            $data['result'] = NULL;
                            $data['message'] = 'Stock is not sufficient in SAP.';
                            return response()->json(['data' => $data], 200);
                        }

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

    public function bulkRelease(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $parameter = $request->all();
                $requestIds = $parameter['ids'];

                // Validasi file
                $validator = app('validator')->make($request->all(), [
                    'attachment' => 'mimes:jpeg,png,jpg,gif,pdf|max:51200', // Validasi hanya menerima file gambar dan PDF
                ]);

                if ($validator->fails()) {
                    $data['result'] = NULL;
                    $data['message'] = $validator->errors();
                    return response()->json(['data' => $data], 200);
                }

                $file = $request->file('attachment');
                if ($file) {
                    $fileName = $auth->userId . '-' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
                    $filePath = app()->basePath('public/uploads/vhs') . '/' . $fileName;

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
                                $file->move(app()->basePath('public/uploads/vhs'), $fileName);

                                $vhsRequest->update([
                                    'attachment' => $fileName,
                                    'latest_status' => 'Released'
                                ]);
                            } else {
                                $vhsRequest->update(['available_status' => 'No']);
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
                        'billing_date' => date('Y-m-d'),
                        'latest_status' => 'Reconsilled'
                    ]);
                }
                $data['result'] = NULL;
                $data['message'] = 'Requests released successfully.';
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

                $vhsRequests = VHSRequest::where('id', $id)
                    ->first();

                if ($vhsRequests) {
                    $attachment = $vhsRequests->attachment;
                    $filePath = app()->basePath("public/uploads/vhs/$attachment");

                    if (file_exists($filePath)) {
                        return response(file_get_contents($filePath), 200)->header('Content-Type', 'image/jpeg');
                    } else {
                        $data['result'] = NULL;
                        $data['message'] = 'No image in storage found!';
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

    // Reconsilled
    public function BAReceipt(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = $this->globalController->auth($bearerToken);

            if (!isset($auth->original['error'])) {
                $parameter = $request->all();
                $requestIds = $parameter['ids'];
                $BANumber = $parameter['BANumber'];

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
                        'latest_status' => 'BA Receipt'
                    ]);
                }
                $data['result'] = NULL;
                $data['message'] = 'Requests released successfully.';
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
}
