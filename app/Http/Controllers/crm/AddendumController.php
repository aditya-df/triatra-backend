<?php

namespace App\Http\Controllers\crm;

use App\Http\Controllers\Controller;
use App\Http\Controllers\GlobalController;
use App\Http\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AddendumController extends Controller
{
    protected  $globalController;

    public function __construct(GlobalController $globalController)
    {
        $this->globalController = $globalController;
    }

    private function buildCustomWhereClause($filterObj)
    {
        $rules = $filterObj['filters']["rules"];
        $combinator = $filterObj['filters']["combinator"];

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
                        if ($field == 'quote_id') {
                            $condition = "trx_quotes.quote_number_id_crm LIKE '%$value%'";
                        }
                        if ($field == 'latest_status') {
                            $condition = "trx_addendums.latest_status LIKE '%$value%'";
                        }
                        if ($field == 'pjb_id') {
                            $condition = "trx_purchase_agreements.agreement_number LIKE '%$value%'";
                        }
                        if ($field == 'pjb_type') {
                            $condition = "trx_addendums.pjb_type LIKE '%$value%'";
                        }
                        if ($field == 'request_date') {
                            $condition = "trx_addendums.request_date LIKE '%$value%'";
                        }
                        break;
                    case 'beginsWith':
                        $operatorValue = 'LIKE';
                        if ($field == 'quote_id') {
                            $condition = "trx_quotes.quote_number_id_crm LIKE '$value%'";
                        }
                        if ($field == 'latest_status') {
                            $condition = "trx_addendums.latest_status LIKE '$value%'";
                        }
                        if ($field == 'pjb_id') {
                            $condition = "trx_purchase_agreements.agreement_number LIKE '$value%'";
                        }
                        if ($field == 'pjb_type') {
                            $condition = "trx_addendums.pjb_type LIKE '$value%'";
                        }
                        if ($field == 'request_date') {
                            $condition = "trx_addendums.request_date LIKE '$value%'";
                        }
                        break;
//                    case 'endsWith':
//                        $operatorValue = 'LIKE';
//                        if ($field == 'quote_id') {
//                            $condition = "trx_quotes.quote_number LIKE '%$value'";
//                        }
//                        break;
//                    case 'null':
//                        $operatorValue = 'IS';
//                        if ($field == 'quote_id') {
//                            $condition = "trx_quotes.quote_number IS NULL";
//                        }
//                        break;
//                    case 'notNull':
//                        $operatorValue = 'IS NOT';
//                        if ($field == 'quote_id') {
//                            $condition = "trx_quotes.quote_number IS NOT NULL";
//                        }
//                        break;
//                    // Add more cases for other operators as needed
                }

                if ($condition) {
                    return $condition;
                } else {
                    if ($field == 'quote_id') {
                        return "trx_quotes.quote_number_id_crm $operatorValue '$value'";
                    } elseif ($field == 'latest_status') {
                        return "trx_addendums.latest_status $operatorValue '$value'";
                    } elseif ($field == 'pjb_id') {
                        return "trx_purchase_agreements.agreement_number $operatorValue '$value'";
                    } else if ($field == 'pjb_type') {
                        return "trx_addendums.pjb_type $operatorValue '$value'";
                    } else if ($field == 'request_date') {
                        return "trx_addendums.request_date $operatorValue '$value'";
                    }
                }
            }
        });

        return $conditions->implode(" $combinator ");
    }

    function filterDataArray($data, $parameter, $value) {
        return array_filter($data, function($item) use ($parameter, $value) {
            return $item[$parameter] == $value;
        });
    }

    function addendumList(Request $request): JsonResponse {
        $bearerToken = $request->bearerToken();
        if (!$bearerToken) {
            return response()->json([
                'message' => 'Authentication required!'
            ], 401);
        }
        $auth = (object) $this->globalController->auth($bearerToken);
        if(isset($auth->original['error'])) {
            return response()->json([
                "message" => 'Token Verification failed!'
            ],401);
        }
        $data_user = $this->globalController->get_info_user($auth->userId);
        $userId = $auth->userId;
        $get_emp = Employee::where('user_id', $userId)->first();

        $status = $request->status;
        $per_page = $request->per_page;
        $page = $request->page;
        $sort_by = "";
        $sort_type = $request->sort_type ?? 'asc';
        $filters = $request->filters;

        switch ($sort_by) {
            case 'quote_id':
                $sort_by = 'trx_quotes.quote_number_id_crm';
                break;
            case 'latest_status':
                $sort_by = 'trx_addendums.latest_status';
                break;
            case 'pjb_id':
                $sort_by = 'trx_purchase_agreements.agreement_number';
                break;
            case 'pjb_type':
                $sort_by = 'trx_addendums.pjb_type';
                break;
            case 'request_date':
                $sort_by = 'trx_addendums.request_date';
                break;
            default:
                $sort_by = 'trx_addendums.id';
                break;
        }

        $offset = ($page - 1) * $per_page;
        $paginationEmpty = [
            'currentPage' => (int) $page,
            'pageSize' => (int) $per_page,
            'totalPages' => 1,
            'totalRecord' => 0,
        ];
        $related = [
        ];

        $sort_type = in_array(strtolower($sort_type), ['asc', 'desc']) ? $sort_type : 'asc';

        $whereCondition = '';
        if ($filters) {
            $filterObj = json_decode($filters, true);
            $whereCondition = $this->buildCustomWhereClause($filterObj);
        }

        $countQuery = "
                SELECT
                    COUNT(*) as total
                FROM trx_addendums
                    LEFT JOIN trx_purchase_agreements ON trx_addendums.purchase_agreement_id = trx_purchase_agreements.id
                    LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id";
        $dataQuery = "
                SELECT DISTINCT
                    trx_addendums.id,
                    trx_quotes.quote_number_id_crm,
                    trx_purchase_agreements.agreement_number,
                    trx_addendums.request_date,
                    trx_addendums.latest_status,
                    trx_addendums.pjb_type,
                    trx_quote_products.product_name
                FROM
                    trx_addendums
                LEFT JOIN trx_purchase_agreements ON trx_addendums.purchase_agreement_id = trx_purchase_agreements.id
                LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id
                LEFT JOIN trx_addendum_products ON trx_addendums.id = trx_addendum_products.addendum_id
                LEFT JOIN trx_quote_products ON trx_addendum_products.quote_product_id = trx_quote_products.id
            ";

        if ($status == 'active') {
            $specialWhere = "(trx_addendums.latest_status = 'Fully Approved' OR trx_addendums.latest_status = 'Completed')";
            if ($whereCondition || $specialWhere) {
                $countQuery .= " WHERE ";
                $conditions = [];
                if ($whereCondition) {
                    $conditions[] = $whereCondition;
                }
                if ($specialWhere) {
                    $conditions[] = $specialWhere;
                }

                $countQuery .= implode(' AND ', $conditions);
            }
            $countQuery .= ";";
            $totalCount = DB::connection('crm')->select($countQuery)[0]->total;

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

            $dataQuery .= " ORDER BY $sort_by $sort_type LIMIT $per_page OFFSET $offset;";
            $purchaseAgreement = DB::connection('crm')->select($dataQuery);

            $pagination = [
                'currentPage' => $page,
                'pageSize' => $per_page,
                'totalPages' => ceil(($totalCount ? $totalCount : 1) / $per_page),
                'totalRecord' => $totalCount,
            ];

            if ($totalCount > 0) {
                return response()->json([
                    'data' => $purchaseAgreement,
                    'pagination' => $pagination,
                    'related' => $related,
                ]);
            } else {
                return response()->json([
                    'data' => null,
                    'pagination' => $paginationEmpty,
                    'related' => $related,
                ]);
            }
        } else {
            $position_name = $data_user["findOra"]->position->sname;
            if ($position_name === "BUSINESS CONSULTANT") {
                $specialWhere = "(trx_addendums.latest_status != 'Fully Approved' AND trx_addendums.latest_status != 'Completed') AND (trx_quotes.employee_id = $get_emp->id)";
                if ($whereCondition || $specialWhere) {
                    $countQuery .= " WHERE ";
                    $conditions = [];
                    if ($whereCondition) {
                        $conditions[] = $whereCondition;
                    }
                    if ($specialWhere) {
                        $conditions[] = $specialWhere;
                    }

                    $countQuery .= implode(' AND ', $conditions);
                }
                $countQuery .= ";";
                $totalCount = DB::connection('crm')->select($countQuery)[0]->total;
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

                $dataQuery .= " ORDER BY $sort_by $sort_type LIMIT $per_page OFFSET $offset;";
                $purchaseAgreement = DB::connection('crm')->select($dataQuery);

                $pagination = [
                    'currentPage' => $page,
                    'pageSize' => $per_page,
                    'totalPages' => ceil(($totalCount ? $totalCount : 1) / $per_page),
                    'totalRecord' => $totalCount,
                ];

                if ($totalCount > 0) {
                    return response()->json([
                        'data' => $purchaseAgreement,
                        'pagination' => $pagination,
                        'related' => $related,
                    ]);
                } else {
                    return response()->json([
                        'data' => null,
                        'pagination' => $paginationEmpty,
                        'related' => $related,
                    ]);
                }
            } else {
                if ($position_name === "LEGAL ASSOCIATE") {
                    $specialWhere = "((trx_approvals.processed = 'waiting' AND trx_approvals.employee_id = $get_emp->id) OR trx_addendums.latest_status = 'Pending approval by BOD')";
                } else {
                    $specialWhere = "(trx_approvals.processed = 'waiting' AND trx_approvals.employee_id = $get_emp->id)";
                }
                $countQuery = "
                SELECT COUNT(DISTINCT  trx_addendums.id,
                                 trx_quotes.quote_number_id_crm,
                                 trx_purchase_agreements.agreement_number,
                                 trx_addendums.request_date,
                                 trx_addendums.latest_status,
                                 trx_addendums.pjb_type,
                                 trx_quote_products.product_name) as total
                FROM trx_addendums
                    LEFT JOIN trx_purchase_agreements ON trx_addendums.purchase_agreement_id = trx_purchase_agreements.id
                    LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id
                    LEFT JOIN trx_addendum_products ON trx_addendums.id = trx_addendum_products.addendum_id
                    LEFT JOIN trx_quote_products ON trx_quotes.id = trx_quote_products.quote_id
                    LEFT JOIN `main-db`.trx_approvals ON  trx_addendums.approval_id = `main-db`.trx_approvals.id
                ";

                if ($whereCondition || $specialWhere) {
                    $countQuery .= " WHERE ";
                    $conditions = [];
                    if ($whereCondition) {
                        $conditions[] = $whereCondition;
                    }
                    if ($specialWhere) {
                        $conditions[] = $specialWhere;
                    }

                    $countQuery .= implode(' AND ', $conditions);
                }
                $countQuery .= ";";
                $totalCount = DB::connection('crm')->select($countQuery)[0]->total;

                $dataQuery = "
                SELECT DISTINCT  trx_addendums.id,
                                 trx_quotes.quote_number_id_crm,
                                 trx_purchase_agreements.agreement_number,
                                 trx_addendums.request_date,
                                 trx_addendums.latest_status,
                                 trx_addendums.pjb_type,
                                 trx_quote_products.product_name
                FROM trx_addendums
                    LEFT JOIN trx_purchase_agreements ON trx_addendums.purchase_agreement_id = trx_purchase_agreements.id
                    LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id
                    LEFT JOIN trx_addendum_products ON trx_addendums.id = trx_addendum_products.addendum_id
                    LEFT JOIN trx_quote_products ON trx_quotes.id = trx_quote_products.quote_id
                    LEFT JOIN `main-db`.trx_approvals ON  trx_addendums.approval_id = `main-db`.trx_approvals.id
                ";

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

                $dataQuery .= " ORDER BY $sort_by $sort_type LIMIT $per_page OFFSET $offset;";
                $purchaseAgreement = DB::connection('crm')->select($dataQuery);


                $pagination = [
                    'currentPage' => $page,
                    'pageSize' => $per_page,
                    'totalPages' => ceil(($totalCount ? $totalCount : 1) / $per_page),
                    'totalRecord' => $totalCount,
                ];

                if ($totalCount > 0) {
                    return response()->json([
                        'data' => $purchaseAgreement,
                        'pagination' => $pagination,
                        'related' => $related,
                    ]);
                } else {
                    return response()->json([
                        'data' => null,
                        'pagination' => $paginationEmpty,
                        'related' => $related,
                    ]);
                }
            }
        }
    }
}
