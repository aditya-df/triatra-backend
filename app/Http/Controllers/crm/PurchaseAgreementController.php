<?php
// PJB Controller
namespace App\Http\Controllers\crm;

use App\Http\Controllers\Controller;
use App\Http\Controllers\GlobalController;
use App\Http\Controllers\TransactionApprovalTrait;
use App\Http\Models\Crm\PurchaseAgreement;
use App\Http\Models\Crm\PurchaseAgreementProduct;
use App\Http\Models\Crm\Quote;
use App\Http\Models\Crm\QuoteProduct;
use App\Http\Models\Employee;
use App\Models\SystemConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PurchaseAgreementController extends Controller{
    protected $globalController;

    use TransactionApprovalTrait;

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
                            $condition = "trx_purchase_agreements.latest_status LIKE '%$value%'";
                        }
                        if ($field == 'pjb_id') {
                            $condition = "trx_purchase_agreements.agreement_number LIKE '%$value%'";
                        }
                        if ($field == 'pjb_type') {
                            $condition = "trx_purchase_agreements.pjb_type LIKE '%$value%'";
                        }
                        if ($field == 'request_date') {
                            $condition = "trx_purchase_agreements.request_date LIKE '%$value%'";
                        }
                        break;
                    case 'beginsWith':
                        $operatorValue = 'LIKE';
                        if ($field == 'quote_id') {
                            $condition = "trx_quotes.quote_number_id_crm LIKE '$value%'";
                        }
                        if ($field == 'latest_status') {
                            $condition = "trx_purchase_agreements.latest_status LIKE '$value%'";
                        }
                        if ($field == 'pjb_id') {
                            $condition = "trx_purchase_agreements.agreement_number LIKE '$value%'";
                        }
                        if ($field == 'pjb_type') {
                            $condition = "trx_purchase_agreements.pjb_type LIKE '$value%'";
                        }
                        if ($field == 'request_date') {
                            $condition = "trx_purchase_agreements.request_date LIKE '$value%'";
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
                        return "trx_purchase_agreements.latest_status $operatorValue '$value'";
                    } elseif ($field == 'pjb_id') {
                        return "trx_purchase_agreements.agreement_number $operatorValue '$value'";
                    } else if ($field == 'pjb_type') {
                        return "trx_purchase_agreements.pjb_type $operatorValue '$value'";
                    } else if ($field == 'request_date') {
                        return "trx_purchase_agreements.request_date $operatorValue '$value'";
                    }
                }
            }
        });

        return $conditions->implode(" $combinator ");
    }

    function insertFromCrm(Request $request):JsonResponse {
        $data = $request->all();
        if ($data) {
            try {
                foreach ($data as $value) {
                    $quote_number_id = $value['quote_number_id'];

                    $quote = Quote::where('quote_number_id_crm', $quote_number_id)->first();
                    $quoteProduct = QuoteProduct::where('quote_id', $quote->id)->get();
                    $get_emp = Employee::where('id', $quote->employee_id)->first();
                    if (!$quote || !$quoteProduct) {
                        return response()->json([
                            'message' => 'Quote not found'
                        ], 404);
                    }

                    DB::beginTransaction();

                    //bulk insert into purchase agreement
                    $purchase_agreement = new PurchaseAgreement();
                    $purchase_agreement->request_date = $value['date'];
                    $purchase_agreement->pjb_type = $value['pjb_type'];
                    $purchase_agreement->quote_id = $quote->id;
                    $purchase_agreement->latest_status = "In Progress";
                    $purchase_agreement->customer_id = $quote->customer_id;
                    $purchase_agreement->created_by = $get_emp->user_id;
                    $purchase_agreement->agreement_number = $value['pjb_id'];
                    $purchase_agreement->type_payment = "";
                    $purchase_agreement->down_payment = 0;

                    if ($purchase_agreement->save()) {
                        foreach ($quoteProduct as $product) {
                            $purchase_agreement->products()->create([
                                "quote_product_id" => $product->id,
                                "quantity" => $product->quantity,
                                "term_of_payment" => "",
                                "location_delivery" => "",
                                "estimate_delivery" => 0,
                                "incoterm" => "",
                                "created_by" => $get_emp->user_id,
                            ]);
                        }

                        DB::commit();
                    } else {
                        DB::rollBack();
                        return response()->json([
                            'message' => 'Failed to create Purchase Agreement'
                        ], 500);
                    }
                }

                return response()->json([
                    'message' => 'Purchase Agreement created successfully'
                ]);
            } catch (\Exception $e) {
                return response()->json([
                    'message' => $e->getMessage()
                ], 500);
            }
        } else {
            return response()->json([
                'message' => "Data is empty"
            ],500);
        }
    }

    function requestPurchaseAgreement(Request $request, $id): JsonResponse {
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


        $userId = $auth->userId;

        $purchaseAgreement = PurchaseAgreement::with("quote","products")->where('id', $id)->first();
        if (!$purchaseAgreement) {
            return response()->json([
                'message' => 'Purchase Agreement not found'
            ], 404);
        }

        $this->validate($request,[
            'agreement_number' => 'required',
            'request_date' => 'required|date',
            'seller_name' => 'required',
            'seller_address' => 'required',
            'seller_province' => 'required',
            'seller_city' => 'required',
            'seller_district' => 'required',
            'seller_postal_code' => 'required',
            'customer_id' => 'required',
            'products' => 'required|array|min:1', // make sure products is an array and has at least 1 item,
            'products.*.id' => 'required',
            'products.*.quote_product_id' => 'required',
            'products.*.quantity' => 'required',
            'products.*.estimate_delivery' => 'required',
            'products.*.term_of_payment' => 'required',
            'products.*.location_delivery' => 'required',
            'products.*.incoterm' => 'required',
            'type_payment' => 'required',
            'down_payment' => 'required',
        ]);

        $filename = "";
        if ($request->pjb_type === "Customer") {
            if ($request->hasFile("attachment")) {
                $file = $request->file("attachment");
                $filename = $userId . '-' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
                $file->move(app()->basePath("public/uploads/purchase_agreement"),$filename);
                $request['attachment_pjb_by_customer'] = $filename;
            }
        }

        $get_emp = Employee::where('id', $purchaseAgreement->quote->employee_id)->first();

        DB::beginTransaction();

        try {
            $purchaseAgreement->request_date = $request->request_date;
            $purchaseAgreement->agreement_number = $request->agreement_number;
            $purchaseAgreement->seller_name = $request->seller_name;
            $purchaseAgreement->seller_address = $request->seller_address;
            $purchaseAgreement->seller_province = $request->seller_province;
            $purchaseAgreement->seller_city = $request->seller_city;
            $purchaseAgreement->seller_district = $request->seller_district;
            $purchaseAgreement->seller_postal_code = $request->seller_postal_code;
            $purchaseAgreement->customer_id = $request->customer_id;
            $purchaseAgreement->type_payment = $request->type_payment;
            $purchaseAgreement->down_payment = $request->down_payment;
            $purchaseAgreement->pjb_customer = $filename;
            $purchaseAgreement->created_by = $userId;
            $purchaseAgreement->updated_by = $userId;
//            $purchaseAgreement = $purchaseAgreement->update([
//                "agreement_number" => $request->agreement_number,
//                "request_date" => $request->request_date,
//                "seller_name" => $request->seller_name,
//                "seller_address" => $request->seller_address,
//                "seller_province" => $request->seller_province,
//                "seller_city" => $request->seller_city,
//                "seller_district" => $request->seller_district,
//                "seller_postal_code" => $request->seller_postal_code,
//                "customer_id" => $request->customer_id,
//                "type_payment" => $request->type_payment,
//                "down_payment" => $request->down_payment,
//                "pjb_customer" => $filename,
//                "created_by" => $userId,
//                "updated_by" => $userId,
//            ]);

            foreach ($request->products as $product) {
                try {
                    PurchaseAgreementProduct::where("id",$product['id'])->update([
                        "quote_product_id" => $product['quote_product_id'],
                        "quantity" => $product['quantity'],
                        "term_of_payment" => $product['term_of_payment'],
                        "location_delivery" => $product['location_delivery'],
                        "estimate_delivery" => $product['estimate_delivery'],
                        "incoterm" => $product['incoterm'],
                        "updated_by" => $userId,
                        "created_by" => $userId,
                    ]);
                } catch (\Exception $e) {
                    DB::rollBack();
                    return response()->json([
                        'message' => $e->getMessage()
                    ], 500);
                }
            }

            $approval = $this->addNewApproval("PJB", $get_emp->user_id, $get_emp->user_id,$get_emp->id,25, date("Y-m-d"),$id,1, "");

            if (!$approval['status']) {
                DB::rollBack();
                return response()->json([
                    'message' => 'Failed to request Purchase Agreement'
                ], 500);
            }

            $purchaseAgreement->approval_id = $approval['values']->id;
            $purchaseAgreement->latest_status = "Pending by Sales Manager";
            $purchaseAgreement->save();

            DB::commit();

            return response()->json([
                'message' => 'Request Purchase Agreement Successfully!',
                'data' => $purchaseAgreement
            ],201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => $e->getMessage()
            ], 500);
        }
    }

    function purchaseAgreementList(Request $request): JsonResponse {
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
                $sort_by = 'trx_purchase_agreements.latest_status';
                break;
            case 'pjb_id':
                $sort_by = 'trx_purchase_agreements.agreement_number';
                break;
            case 'pjb_type':
                $sort_by = 'trx_purchase_agreements.pjb_type';
                break;
            case 'request_date':
                $sort_by = 'trx_purchase_agreements.request_date';
                break;
            default:
                $sort_by = 'trx_purchase_agreements.id';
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
            [
                'model' => 'trx_quotes',
                'fields' => ['quote_number_id', 'quote_number_id_crm'],
            ],
        ];

        $sort_type = in_array(strtolower($sort_type), ['asc', 'desc']) ? $sort_type : 'asc';

        $whereCondition = '';
        if ($filters) {
            $filterObj = json_decode($filters, true);
            $whereCondition = $this->buildCustomWhereClause($filterObj);
        }

        $countQuery = "SELECT COUNT(*) as total FROM trx_purchase_agreements LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id";
        $dataQuery = "
                SELECT DISTINCT
                    trx_purchase_agreements.id,
                    trx_quotes.quote_number_id_crm,
                    trx_purchase_agreements.agreement_number,
                    trx_purchase_agreements.request_date,
                    trx_purchase_agreements.latest_status,
                    trx_purchase_agreements.pjb_type,
                    trx_quote_products.product_name
                FROM
                    trx_purchase_agreements
                LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id
                LEFT JOIN trx_purchase_agreement_products ON trx_purchase_agreements.id = trx_purchase_agreement_products.purchase_agreement_id
                LEFT JOIN trx_quote_products ON trx_purchase_agreement_products.quote_product_id = trx_quote_products.id
            ";

        if ($status == 'active') {
            $specialWhere = "(trx_purchase_agreements.latest_status = 'Fully Approved' OR trx_purchase_agreements.latest_status = 'Completed')";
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
                $specialWhere = "(trx_purchase_agreements.latest_status != 'Fully Approved' OR trx_purchase_agreements.latest_status != 'Completed') AND (trx_quotes.employee_id = $get_emp->id)";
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
                if ($whereCondition) {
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
                $specialWhere = "(trx_purchase_agreements.approval_id IS NOT NULL AND trx_approvals.employee_id = $get_emp->id)";
                $countQuery = "
                SELECT COUNT(*) as total
                FROM trx_purchase_agreements
                    LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id
                    LEFT JOIN trx_purchase_agreement_products ON trx_purchase_agreements.id = trx_purchase_agreement_products.purchase_agreement_id
                    LEFT JOIN trx_quote_products ON trx_quotes.id = trx_quote_products.quote_id
                    LEFT JOIN `main-db`.trx_approvals ON  trx_purchase_agreements.approval_id = `main-db`.trx_approvals.id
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
                SELECT DISTINCT  trx_purchase_agreements.id,
                                 trx_quotes.quote_number_id_crm,
                                 trx_purchase_agreements.agreement_number,
                                 trx_purchase_agreements.request_date,
                                 trx_purchase_agreements.latest_status,
                                 trx_purchase_agreements.pjb_type,
                                 trx_quote_products.product_name
                FROM trx_purchase_agreements
                    LEFT JOIN trx_quotes ON trx_purchase_agreements.quote_id = trx_quotes.id
                    LEFT JOIN trx_purchase_agreement_products ON trx_purchase_agreements.id = trx_purchase_agreement_products.purchase_agreement_id
                    LEFT JOIN trx_quote_products ON trx_quotes.id = trx_quote_products.quote_id
                    LEFT JOIN `main-db`.trx_approvals ON  trx_purchase_agreements.approval_id = `main-db`.trx_approvals.id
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

    function purchaseAgreementDetail(Request $request, $id): JsonResponse {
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

        $purchaseAgreement = PurchaseAgreement::with("quote.employee","products.quoteProduct","customer")->where('id', $id)->first();
        if (!$purchaseAgreement) {
            return response()->json([
                'message' => 'Purchase Agreement not found'
            ], 404);
        }

        return response()->json([
            'message' => 'Purchase Agreement Detail',
            'data' => $purchaseAgreement
        ]);
    }

    function getAttachment(Request  $request, $id) {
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

        $purchaseAgreement = PurchaseAgreement::where('id', $id)->first();
        if (!$purchaseAgreement) {
            return response()->json([
                'message' => 'Purchase Agreement not found'
            ], 404);
        }

        if ($purchaseAgreement->status === "Fully Approved") {
            $path = app()->basePath("public/uploads/purchase_agreement/".$purchaseAgreement->file_pjb_sign_bod);
            return response()->download($path);
        } else if ($purchaseAgreement->status === "Completed") {
            $path = app()->basePath("public/uploads/purchase_agreement/".$purchaseAgreement->file_pjb_sign_customer);
            return response()->download($path);
        } else {
            $path = app()->basePath("public/uploads/purchase_agreement/".$purchaseAgreement->pjb_customer);
            return response()->download($path);
        }

    }

    function editPurchaseAgreement(Request  $request, $id) : JsonResponse {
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

        $userId = $auth->userId;

        $purchaseAgreement = PurchaseAgreement::where('id', $id)->first();
        if (!$purchaseAgreement) {
            return response()->json([
                'message' => 'Purchase Agreement not found'
            ], 404);
        }

        $this->validate($request,[
            'agreement_number' => 'required',
            'request_date' => 'required|date',
            'seller_name' => 'required',
            'seller_address' => 'required',
            'seller_province' => 'required',
            'seller_city' => 'required',
            'seller_district' => 'required',
            'seller_postal_code' => 'required',
            'customer_id' => 'required',
            'products' => 'required|array|min:1', // make sure products is an array and has at least 1 item,
            'products.*.id' => 'required',
            'products.*.quote_product_id' => 'required',
            'products.*.quantity' => 'required',
            'products.*.estimate_delivery' => 'required',
            'products.*.term_of_payment' => 'required',
            'products.*.location_delivery' => 'required',
            'products.*.incoterm' => 'required',
            'type_payment' => 'required',
            'down_payment' => 'required',
        ]);

        $filename = $purchaseAgreement->pjb_customer;
        if ($request->hasFile("attachment")) {
            $file = $request->file("attachment");
            $filename = $userId . '-' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
            $file->move(app()->basePath("public/uploads/purchase_agreement"),$filename);
            $request['attachment_pjb_by_customer'] = $filename;
        }

        DB::beginTransaction();

        try {
            $purchaseAgreement = $purchaseAgreement->update([
                "agreement_number" => $request->agreement_number,
                "request_date" => $request->request_date,
                "seller_name" => $request->seller_name,
                "seller_address" => $request->seller_address,
                "seller_province" => $request->seller_province,
                "seller_city" => $request->seller_city,
                "seller_district" => $request->seller_district,
                "seller_postal_code" => $request->seller_postal_code,
                "customer_id" => $request->customer_id,
                "type_payment" => $request->type_payment,
                "down_payment" => $request->down_payment,
                "pjb_customer" => $filename,
                "created_by" => $userId,
            ]);

            foreach ($request->products as $product) {
                $purchaseAgreement->products()->where("id",$product['id'])->update([
                    "quote_product_id" => $product['quote_product_id'],
                    "quantity" => $product['quantity'],
                    "term_of_payment" => $product['term_of_payment'],
                    "location_delivery" => $product['location_delivery'],
                    "estimate_delivery" => $product['estimate_delivery'],
                    "incoterm" => $product['incoterm'],
                ]);
            }

            DB::commit();

            return response()->json([
                'message' => 'Request Purchase Agreement Successfully!'
            ],201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => $e->getMessage()
            ], 500);
        }
    }

    function newAddendum(Request $request) {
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

        $purchase_agreement_id = $request->purchase_agreement_id;
    }

    function getSeller(Request $request)
    {
        $id = $request->system_conf_id;
        $idArray = explode(",", $id);

        $result = SystemConfig::whereIn('id', $idArray)->get();

        $data = [];
        foreach ($result as $item) {
            switch ($item['name_space']) {
                case "PJB Seller Name" :
                    $data['seller_name'] = $item['value'];
                    break;
                case "PJB Seller Address" :
                    $data['seller_address'] = $item['value'];
                    break;
                case "PJB Seller Province" :
                    $data['seller_province'] = $item['value'];
                    break;
                case "PJB Seller City" :
                    $data['seller_city'] = $item['value'];
                    break;
                case "PJB Seller District" :
                    $data['seller_district'] = $item['value'];
                    break;
            }
        }
        return response()->json([
            'data' => $data
        ]);
    }
}
