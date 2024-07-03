<?php

namespace App\Http\Controllers;

set_time_limit(0);
ini_set('memory_limit', '2G');

use SAPNWRFC\Connection as SapConnection;
use SAPNWRFC\Exception as SapException;
use App\Http\Controllers\GlobalController;

use App\Models\User;
use App\Models\UserToken;
use App\Http\Models\CustomerStorage;
use App\Http\Models\VHSRequest;
use App\Http\Models\VHSRequestDetail;
use App\Http\Models\VHSRequestLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class VhsController extends Controller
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

                $query = VHSRequest::whereMonth('created_at', $month)
                    ->whereYear('created_at', $year)
                    ->orderBy('created_at', 'desc')
                    ->select(DB::raw('vhs_number as VHSNumber, request_by as requestBy, latest_status as latestStatus'))
                    ->withCount([
                        'vhsRequestDetails as totalItems' => function ($query) {
                            $query->select(DB::raw('SUM(qty_request)'));
                        }
                    ]);

                if (isset($parameter['limit'])) {
                    $limit = (int) $parameter['limit'];
                    $data = $query->take($limit)->get();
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

    // public function getProduct(Request $request)
    // {
    //     date_default_timezone_set('Asia/Jakarta');
    //     $error_log = "error:call function & variable declaration";
    //     $parameter = $request->all();
    //     $bearerToken = $request->bearerToken();

    //     if ($bearerToken != '' && $bearerToken != null) {
    //         $auth = $this->globalController->auth($bearerToken);
    //         if (!isset($auth->original['error'])) {
    //             $productNumber = $parameter['productNumber'];
    //         } else {
    //             $data['result'] = NULL;
    //             $data['message'] = 'Token verification failed!';
    //         }
    //     } else {
    //         $data['result'] = NULL;
    //         $data['message'] = 'Authorization Required!';
    //     }
    //     return response()->json(['data' => $data], 200);
    // }

    // public function create(Request $request)
    // {
    // }
}
