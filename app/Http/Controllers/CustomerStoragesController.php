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

    private function buildCustomWhereClause($filterObj)
    {
        $rules = $filterObj['rules'];
        $combinator = $filterObj['combinator'];

        $conditions = collect($rules)->map(function ($rule) {
            if (isset($rule['rules'])) {
                // Handle nested rules
                $nestedConditions = $this->buildCustomWhereClause($rule);
                return "($nestedConditions)";
            } else {
                $field = $rule['field'];
                $value = $rule['value'];
                $operator = $rule['operator'];
                $condition = '';

                switch ($operator) {
                    case '=':
                        $operatorValue = '=';
                        break;
                    case '!=':
                        $operatorValue = '<>';
                        break;
                    case '>':
                        $operatorValue = '>';
                        break;
                    case '<':
                        $operatorValue = '<';
                        break;
                    case '>=':
                        $operatorValue = '>=';
                        break;
                    case '<=':
                        $operatorValue = '<=';
                        break;
                    case 'contains':
                        $operatorValue = 'LIKE';
                        if ($field == 'code') {
                            $condition = "customers.sname LIKE '%$value%'";
                        }
                        if ($field == 'sname') {
                            $condition = "work_locations.sname LIKE '%$value%'";
                        }
                        if ($field == 'storage_location') {
                            $condition = "ms_customer_storages.storage_location LIKE '%$value%'";
                        }
                        break;
                    case 'beginsWith':
                        $operatorValue = 'LIKE';
                        if ($field == 'code') {
                            $condition = "customers.code LIKE '$value%'";
                        }
                        if ($field == 'sname') {
                            $condition = "work_locations.sname LIKE '$value%'";
                        }
                        if ($field == 'storage_location') {
                            $condition = "ms_customer_storages.storage_location LIKE '$value%'";
                        }
                        break;
                    case 'endsWith':
                        $operatorValue = 'LIKE';
                        if ($field == 'code') {
                            $condition = "customers.code LIKE '%$value'";
                        }
                        if ($field == 'sname') {
                            $condition = "work_locations.sname LIKE '%$value'";
                        }
                        if ($field == 'storage_location') {
                            $condition = "ms_customer_storages.storage_location LIKE '%$value'";
                        }
                        break;
                    case 'null':
                        $operatorValue = 'IS';
                        if ($field == 'code') {
                            $condition = "customers.code IS NULL";
                        }
                        if ($field == 'sname') {
                            $condition = "work_locations.sname IS NULL";
                        }
                        if ($field == 'storage_location') {
                            $condition = "ms_customer_storages.storage_location IS NULL";
                        }
                        break;
                    case 'notNull':
                        $operatorValue = 'IS NOT';
                        if ($field == 'code') {
                            $condition = "customers.code IS NOT NULL";
                        }
                        if ($field == 'sname') {
                            $condition = "work_locations.sname IS NOT NULL";
                        }
                        if ($field == 'storage_location') {
                            $condition = "ms_customer_storages.storage_location IS NOT NULL";
                        }
                        break;
                    // Add more cases for other operators as needed
                }

                if ($condition) {
                    return $condition;
                } else {
                    if ($field == 'code') {
                        return "customers.code $operatorValue '$value'";
                    } elseif ($field == 'sname') {
                        return "work_locations.sname $operatorValue '$value'";
                    } elseif ($field == 'storage_location') {
                        return "ms_customer_storages.storage_location $operatorValue '$value'";
                    } else {
                        return "ms_customer_storages.$field $operatorValue '$value'";
                    }
                }
            }
        });

        return $conditions->implode(" $combinator ");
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
                $filters = $parameter['filters'] ?? null;

                $specialWhere = null;

                $offset = ($page - 1) * $perPage;

                $paginationEmpty = [
                    'currentPage' => (int) $page,
                    'pageSize' => (int) $perPage,
                    'totalPages' => 1,
                    'totalRecord' => 0,
                ];

                $dataNull = [
                    'id' => null,
                    'created_at' => null,
                    'created_by' => null,
                    'updated_at' => null,
                    'updated_by' => null,
                    'customer_id' => null,
                    'work_locations_id' => null,
                    'storage_location' => null,
                    'code' => null,
                    'sname' => null,
                    'description' => null
                ];

                $related = [
                    [
                        'model' => 'customers',
                        'fields' => ['code'],
                    ],
                    [
                        'model' => 'work_locations',
                        'fields' => ['sname', 'description'],
                    ],
                    // Add more related models and fields as needed
                ];

                // Default sorting
                $sortBy = $parameter['sortBy'] ?? 'id';
                $sortOrder = $parameter['sortOrder'] ?? 'asc';

                // Validate sortOrder
                $sortOrder = in_array(strtolower($sortOrder), ['asc', 'desc']) ? $sortOrder : 'asc';

                $whereCondition = '';
                if ($filters) {
                    $filterObj = json_decode($filters, true);
                    $whereCondition = $this->buildCustomWhereClause($filterObj);
                }

                // Build the custom SQL query for count
                $countQuery = "
                    SELECT
                        COUNT(*) AS total
                    FROM
                        ms_customer_storages
                    LEFT JOIN
                        `customer-db`.ms_customers AS customers ON ms_customer_storages.customer_id = customers.id
                    LEFT JOIN
                        `main-db`.ms_work_locations AS work_locations ON ms_customer_storages.work_locations_id = work_locations.id";

                if ($whereCondition || $specialWhere) {
                    $countQuery .= " WHERE ";
                    $conditions = [];
                    if ($whereCondition) {
                        $conditions[] = $whereCondition;
                    }
                    if ($specialWhere) {
                        $conditions[] = $specialWhere;
                    }
                    $countQuery .= implode(" AND ", $conditions);
                }

                $countQuery .= ";";
                // Get the total count of records that match the filter criteria
                $totalCount = DB::connection('vhs')->select($countQuery)[0]->total;

                // Build the custom SQL query for data retrieval
                $dataQuery = "
                    SELECT
                        ms_customer_storages.*, 
                        customers.code AS code, 
                        work_locations.sname,
                        work_locations.description
                    FROM
                        ms_customer_storages
                    LEFT JOIN
                        `customer-db`.ms_customers AS customers ON ms_customer_storages.customer_id = customers.id
                    LEFT JOIN
                        `main-db`.ms_work_locations AS work_locations ON ms_customer_storages.work_locations_id = work_locations.id";

                if ($whereCondition || $specialWhere) {
                    $dataQuery .= " WHERE ";
                    $conditions = [];
                    if ($whereCondition) {
                        $conditions[] = $whereCondition;
                    }
                    if ($specialWhere) {
                        $conditions[] = $specialWhere;
                    }
                    $dataQuery .= implode(" AND ", $conditions);
                }

                $dataQuery .= " ORDER BY $sortBy $sortOrder LIMIT $perPage OFFSET $offset;";

                $data = DB::connection('vhs')->select($dataQuery);

                $pagination = [
                    'currentPage' => $page,
                    'pageSize' => $perPage,
                    'totalPages' => ceil(($totalCount ? $totalCount : 1) / $perPage),
                    'totalRecord' => $totalCount,
                ];

                if (count($data) > 0) {
                    $connectionRespond = ['data' => $data, 'pagination' => $pagination, 'related' => $related];
                    return response()->json(['status' => 200, 'values' => $connectionRespond]);
                } else {
                    $connectionRespond = ['data' => [$dataNull], 'pagination' => $paginationEmpty, 'related' => $related];
                    return response()->json(['status' => 200, 'values' => $connectionRespond]);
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