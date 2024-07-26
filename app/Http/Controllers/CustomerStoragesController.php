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
use App\Http\Models\Customer;
use App\Http\Models\WorkLocation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class CustomerStoragesController extends Controller
{
    protected $globalController;

    public function __construct(GlobalController $globalController)
    {
        $this->globalController = $globalController;
    }

    public function index(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $perPage = $parameter['perPage'] ?? 5;
                $page = $parameter['page'] ?? 1;

                // Default sorting
                $sortBy = $parameter['sortBy'] ?? 'id';
                $sortOrder = $parameter['sortOrder'] ?? 'asc';

                // Validate sortOrder
                $sortOrder = in_array(strtolower($sortOrder), ['asc', 'desc']) ? $sortOrder : 'asc';

                $data = CustomerStorage::join(DB::connection('customer')->getDatabaseName() . '.ms_customers as customers', 'ms_customer_storages.customer_id', '=', 'customers.id')
                    ->join(DB::connection('main')->getDatabaseName() . '.ms_work_locations as work_locations', 'ms_customer_storages.work_locations_id', '=', 'work_locations.id')
                    ->select('ms_customer_storages.id', 'customers.code as code', 'work_locations.sname', 'work_locations.description', 'ms_customer_storages.storage_location')
                    ->orderBy($sortBy, $sortOrder)
                    ->paginate($perPage, ['*'], 'page', $page);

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

    public function getCustomerByCode(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $code = strtolower($parameter["code"]);
                $data = Customer::whereRaw('LOWER(code) LIKE ?', ["%$code%"])
                    ->select("id", "code", "company_name")
                    ->get();

                if (count($data) == 0) {
                    $data['result'] = NULL;
                    $data['message'] = 'No customer found!';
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

    public function getSiteByName(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $name = strtolower($parameter["name"]);
                $data = WorkLocation::whereRaw('LOWER(sname) LIKE ?', ["%$name%"])
                    ->select("id", "code", "sname", "description")
                    ->get();

                if (count($data) == 0) {
                    $data['result'] = NULL;
                    $data['message'] = 'No site found!';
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

    // getStorageLocation
    // public function getStorageLocation(Request $request)
    // {
    //     date_default_timezone_set('Asia/Jakarta');
    //     $parameter = $request->all();
    //     $bearerToken = $request->bearerToken();

    //     if ($bearerToken != '' && $bearerToken != null) {
    //         $auth = $this->globalController->auth($bearerToken);
    //         if (!isset($auth->original['error'])) {
    //             $name = strtolower($parameter["name"]);
    //             $data = WorkLocation::whereRaw('LOWER(sname) LIKE ?', ["%$name%"])
    //                 ->select("id", "code", "sname", "description")
    //                 ->get();

    //             if (count($data) == 0) {
    //                 $data['result'] = NULL;
    //                 $data['message'] = 'No site found!';
    //                 return response()->json(['data' => $data], 200);
    //             }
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

    public function create(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $userId = $auth->userId;
                $customerId = $parameter["customerId"];
                $workLocationId = $parameter["workLocationId"];
                $storageLocation = $parameter["storageLocation"];

                $customer = Customer::where("id", $customerId)->first();

                if (!$customer) {
                    $data['result'] = NULL;
                    $data['message'] = 'Customer not found!';
                    return response()->json(['data' => $data], 200);
                }

                $workLocation = WorkLocation::where("id", $workLocationId)->first();

                if (!$workLocation) {
                    $data['result'] = NULL;
                    $data['message'] = 'Work Location not found!';
                    return response()->json(['data' => $data], 200);
                }

                $data = CustomerStorage::create([
                    "created_by" => $userId,
                    "updated_by" => $userId,
                    "customer_id" => $customerId,
                    "work_locations_id" => $workLocationId,
                    "storage_location" => $storageLocation
                ]);

                if (!isset($data)) {
                    $data['result'] = NULL;
                    $data['message'] = 'Failed to create new data!';
                } else {
                    $data['result'] = NULL;
                    $data['message'] = 'Success creating new data!';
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

    public function update(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $userId = $auth->userId;
                $customerId = $parameter["customerId"];
                $workLocationId = $parameter["workLocationId"];
                $storageLocation = $parameter["storageLocation"];

                $query = CustomerStorage::where("id", $id);

                $customerStorage = $query->first();

                if (!$customerStorage) {
                    $data['result'] = NULL;
                    $data['message'] = 'Customer Storage not found!';
                    return response()->json(['data' => $data], 200);
                }

                $customer = Customer::where("id", $customerId)->first();

                if (!$customer) {
                    $data['result'] = NULL;
                    $data['message'] = 'Customer not found!';
                    return response()->json(['data' => $data], 200);
                }

                $workLocation = WorkLocation::where("id", $workLocationId)->first();

                if (!$workLocation) {
                    $data['result'] = NULL;
                    $data['message'] = 'Work Location not found!';
                    return response()->json(['data' => $data], 200);
                }

                $result = $query->update([
                    "updated_by" => $userId,
                    "customer_id" => $customerId,
                    "work_locations_id" => $workLocationId,
                    "storage_location" => $storageLocation
                ]);

                if (!isset($result)) {
                    $data['result'] = NULL;
                    $data['message'] = 'failed to update data!';
                } else {
                    $data['result'] = NULL;
                    $data['message'] = 'Success updating data!';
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

    public function delete(Request $request, $id)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $query = CustomerStorage::where("id", $id);

                $customerStorage = $query->first();

                if (!$customerStorage) {
                    $data['result'] = NULL;
                    $data['message'] = 'Customer Storage not found!';
                    return response()->json(['data' => $data], 200);
                }

                $result = $query->delete();

                if (!$result) {
                    $data['result'] = NULL;
                    $data['message'] = 'failed to delete data!';
                } else {
                    $data['result'] = NULL;
                    $data['message'] = 'Success deleting data!';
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
}

?>