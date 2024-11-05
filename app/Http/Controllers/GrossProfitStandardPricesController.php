<?php

namespace App\Http\Controllers;

set_time_limit(0);
ini_set('memory_limit', '2G');

use App\Http\Controllers\GlobalController;

use App\Http\Models\GrossProfitMargins;
use App\Http\Models\TransactionTypes;
use App\Http\Models\WorkLocation;
use Illuminate\Http\Request;
// use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Validator;
use Illuminate\Support\Facades\Log;

class GrossProfitStandardPricesController extends Controller
{
    protected $globalController;

    protected $emojiPattern = '/[\x{1F600}-\x{1F64F}|\x{1F300}-\x{1F5FF}|\x{1F680}-\x{1F6FF}|\x{1F700}-\x{1F77F}|\x{2600}-\x{26FF}|\x{2700}-\x{27BF}]/u';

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
                        if ($field == 'transaction_type') {
                            $condition = "transaction_types.description LIKE '%$value%'";
                        }
                        if ($field == 'sname') {
                            $condition = "work_locations.sname LIKE '%$value%'";
                        }
                        break;
                    case 'beginsWith':
                        $operatorValue = 'LIKE';
                        if ($field == 'transaction_type') {
                            $condition = "transaction_types.description LIKE '$value%'";
                        }
                        if ($field == 'sname') {
                            $condition = "work_locations.sname LIKE '$value%'";
                        }
                        break;
                    case 'endsWith':
                        $operatorValue = 'LIKE';
                        if ($field == 'transaction_type') {
                            $condition = "transaction_types.description LIKE '%$value'";
                        }
                        if ($field == 'sname') {
                            $condition = "work_locations.sname LIKE '%$value'";
                        }
                        break;
                    case 'null':
                        $operatorValue = 'IS';
                        if ($field == 'transaction_type') {
                            $condition = "transaction_types.description IS NULL";
                        }
                        if ($field == 'sname') {
                            $condition = "work_locations.sname IS NULL";
                        }
                        break;
                    case 'notNull':
                        $operatorValue = 'IS NOT';
                        if ($field == 'transaction_type') {
                            $condition = "transaction_types.description IS NOT NULL";
                        }
                        if ($field == 'sname') {
                            $condition = "work_locations.sname IS NOT NULL";
                        }
                        break;
                    // Add more cases for other operators as needed
                }

                if ($condition) {
                    return $condition;
                } else {
                    if ($field == 'transaction_type') {
                        return "transaction_types.description $operatorValue '$value'";
                    } elseif ($field == 'sname') {
                        return "work_locations.sname $operatorValue '$value'";
                    } else {
                        return "ms_gp_margins.$field $operatorValue '$value'";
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
                    'work_location_id' => null,
                    'transaction_type_id' => null,
                    'gp_margin_standard_price' => null,
                    'valid_from' => null,
                    'valid_to' => null,
                    'status' => null
                ];

                $related = [
                    [
                        'model' => 'transaction_types',
                        'fields' => ['description'],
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
                    // $filterObj = json_decode($filters, true);
                    // $whereCondition = $this->buildCustomWhereClause($filterObj);
                    $whereCondition = $this->buildCustomWhereClause($filters);
                }

                // Build the custom SQL query for count
                $countQuery = "
                    SELECT
                        COUNT(*) AS total
                    FROM
                        ms_gp_margins
                    LEFT JOIN
                        ms_transaction_types AS transaction_types ON ms_gp_margins.transaction_type_id = transaction_types.id
                    LEFT JOIN
                        `main-db`.ms_work_locations AS work_locations ON ms_gp_margins.work_location_id = work_locations.id";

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
                $totalCount = DB::connection('crm')->select($countQuery)[0]->total;

                // Build the custom SQL query for data retrieval
                $dataQuery = "
                    SELECT
                        ms_gp_margins.*,
                        transaction_types.description AS transaction_type_description,
                        work_locations.sname,
                        work_locations.description AS work_location_description
                    FROM
                        ms_gp_margins
                    LEFT JOIN
                        ms_transaction_types AS transaction_types ON ms_gp_margins.transaction_type_id = transaction_types.id
                    LEFT JOIN
                        `main-db`.ms_work_locations AS work_locations ON ms_gp_margins.work_location_id = work_locations.id";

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

                $data = DB::connection('crm')->select($dataQuery);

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

    public function getTransactionTypes(Request $request)
    {
        date_default_timezone_set('Asia/Jakarta');
        $parameter = $request->all();
        $bearerToken = $request->bearerToken();

        if ($bearerToken != '' && $bearerToken != null) {
            $auth = $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $description = $parameter["description"] ? strtolower($parameter["description"]) : null;
                $query = TransactionTypes::query();

                if ($description) {
                    $query->whereRaw('description LIKE ?', ["%$description%"]);
                }

                $data = $query->get();

                if (count($data) == 0) {
                    $data['result'] = NULL;
                    $data['message'] = 'No transaction type found!';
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
                $name = $parameter["name"] ? strtolower($parameter["name"]) : null;
                $query = WorkLocation::query();

                if ($name) {
                    $query->whereRaw('LOWER(sname) LIKE ?', ["%$name%"])
                    ->select("id", "code", "sname", "description");
                }

                $data = $query->get();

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
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $userId = $auth->userId;
                $transactionTypeId = $parameter["transactionTypeId"];
                $workLocationId = $parameter["workLocationId"];
                $gpMarginStandardPrice = $parameter["gpMarginStandardPrice"];
                $validFrom = $parameter["validFrom"];
                $validTo = $parameter["validTo"];
                $status = $parameter["status"];

                if (!is_numeric($gpMarginStandardPrice) || intval($gpMarginStandardPrice) != $gpMarginStandardPrice || $gpMarginStandardPrice <= 0) {
                    $data['message'] = 'gpMarginStandardPrice must be a positive integer';
                    return response()->json(['data' => $data], 200);
                }

                $workLocation = WorkLocation::where("id", $workLocationId)->first();

                if (!$workLocation) {
                    $data['result'] = NULL;
                    $data['message'] = 'Work Location not found!';
                    return response()->json(['data' => $data], 200);
                }

                $transactionType = TransactionTypes::where("id", $transactionTypeId)->first();

                if (!$transactionType) {
                    $data['result'] = NULL;
                    $data['message'] = 'Transaction Type not found!';
                    return response()->json(['data' => $data], 200);
                }

                $data = GrossProfitMargins::create([
                    "created_by" => $userId,
                    "updated_by" => $userId,
                    "work_location_id" => $workLocationId,
                    "transaction_type_id" => $transactionTypeId,
                    "gp_margin_standard_price" => $gpMarginStandardPrice,
                    "valid_from" => $validFrom,
                    "valid_to" => $validTo,
                    "status" => $status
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
            $auth = (object) $this->globalController->auth($bearerToken);
            if (!isset($auth->original['error'])) {
                $userId = $auth->userId;
                $transactionTypeId = $parameter["transactionTypeId"];
                $workLocationId = $parameter["workLocationId"];
                $gpMarginStandardPrice = $parameter["gpMarginStandardPrice"];
                $validFrom = $parameter["validFrom"];
                $validTo = $parameter["validTo"];
                $status = $parameter["status"];

                $query = GrossProfitMargins::where("id", $id);

                $gpMargin = $query->first();

                if (!$gpMargin) {
                    $data['result'] = NULL;
                    $data['message'] = 'GP Margin not found!';
                    return response()->json(['data' => $data], 200);
                }

                $workLocation = WorkLocation::where("id", $workLocationId)->first();

                if (!$workLocation) {
                    $data['result'] = NULL;
                    $data['message'] = 'Work Location not found!';
                    return response()->json(['data' => $data], 200);
                }

                $transactionType = TransactionTypes::where("id", $transactionTypeId)->first();

                if (!$transactionType) {
                    $data['result'] = NULL;
                    $data['message'] = 'Transaction Type not found!';
                    return response()->json(['data' => $data], 200);
                }

                $result = $query->update([
                    "updated_by" => $userId,
                    "work_location_id" => $workLocationId,
                    "transaction_type_id" => $transactionTypeId,
                    "gp_margin_standard_price" => $gpMarginStandardPrice,
                    "valid_from" => $validFrom,
                    "valid_to" => $validTo,
                    "status" => $status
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
                $query = GrossProfitMargins::where("id", $id);

                $gpMargin = $query->first();

                if (!$gpMargin) {
                    $data['result'] = NULL;
                    $data['message'] = 'GP Margin not found!';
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