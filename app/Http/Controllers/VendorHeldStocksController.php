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
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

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
                $customerName = strtolower($request->input('customerName'));
                $customer = Customer::whereRaw('LOWER(company_name) LIKE ?', ["$customerName%"])->get();

                if (count($customer) != 0) {
                    $data['result'] = $customer;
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
    public function getSubmittedWR(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $bearerToken = $request->bearerToken();
        $parameter = $request->all();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = $this->globalController->auth($bearerToken);
            $perPage = $request->query('perPage', 5);
            $page = $request->query('page', 1);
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
                    ->where('latest_status', "Submitted")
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
                $requestReference = $parameter['requestReference'];
                $customerId = $parameter['customerId'];
                $newQty = $parameter['newQty'];

                $customer = Customer::where('id', $customerId)->first();

                if (isset($customer)) {
                    $detail = VHSRequestDetail::find($id);
                    if (!$detail) {
                        return response()->json(['result' => 'Error', 'message' => 'Detail not found!'], 404);
                    }

                    $request = VHSRequest::find($detail->vhs_request_id);
                    if (!$request) {
                        return response()->json(['result' => 'Error', 'message' => 'Request not found!'], 404);
                    }

                    $materialNumber = $detail->part_number;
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
                        $options = [
                            'use_function_desc_cache' => false,
                        ];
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

                        // Compare new qty with stock
                        if ($newQty <= $stock) {
                            // Update the existing request detail
                            $detail->qty = $newQty;
                            $detail->save();
                            return response()->json(['result' => 'Success', 'message' => 'Detail updated successfully!'], 200);
                        } else {
                            // New qty is more than stock
                            $extraQty = $newQty - $stock;

                            // Update the existing request detail to available stock
                            if ($request->available_status == 'Yes') {
                                $detail->qty = $stock;
                                $detail->save();
                            }

                            // Handle existing request with available_status 'No'
                            $noStatusRequest = VHSRequest::where('request_reference', $request->request_reference)
                                ->where('available_status', 'No')
                                ->first();

                            if ($noStatusRequest) {
                                $noStatusDetail = VHSRequestDetail::where('vhs_request_id', $noStatusRequest->id)
                                    ->where('part_number', $materialNumber)
                                    ->first();

                                if ($noStatusDetail) {
                                    $noStatusDetail->qty += $extraQty;
                                    $noStatusDetail->save();
                                } else {
                                    VHSRequestDetail::create([
                                        "created_by" => $userId,
                                        "updated_by" => $userId,
                                        "vhs_request_id" => $noStatusRequest->id,
                                        "part_number" => $detail->part_number,
                                        "part_description" => $detail->part_description,
                                        "qty" => $extraQty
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
                                    "qty" => $extraQty
                                ]);
                            }

                            return response()->json(['result' => 'Success', 'message' => 'Detail updated successfully with new request created!'], 200);
                        }
                    } catch (SapException $ex) {
                        $data['result'] = $error_log;
                        $data['message'] = $ex->getMessage();
                    }
                } else {
                    $data['result'] = NULL;
                    $data['message'] = 'Customer not found!';
                }
                $vhsDetail = VHSRequestDetail::where('id', $id)->update([
                    "qty_request" => $qty
                ]);

                if ($vhsDetail) {
                    $data = VHSRequestDetail::find($id);
                } else {
                    $data['result'] = NULL;
                    $data['message'] = 'Failed updating VHS Request Detail!';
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
                $vhsDetail = VHSRequestDetail::where('id', $id)->delete();

                if ($vhsDetail) {
                    $data['result'] = NULL;
                    $data['message'] = 'Successfully delete detail';
                } else {
                    $data['result'] = NULL;
                    $data['message'] = 'Failed updating VHS Request Detail!';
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

    public function release(Request $request)
    {
    }

    public function refreshCheckStock(Request $request)
    {
    }
}
