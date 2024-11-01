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

    function insertFromCrm(Request $request):JsonResponse {
        $data = $request->all();
        if ($data) {
            try {
                foreach ($data as $value) {
                    $quote_number_id = $value['quote_number_id'];

                    $quote = Quote::where('quote_number_id', $quote_number_id)->first();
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
        $status = $request->status;
        $per_page = $request->per_page;
        $get_emp = Employee::where('user_id', $userId)->first();

        if ($status == 'active') {
            $purchaseAgreement = PurchaseAgreement::with("products.quoteProduct")->where('latest_status', 'Fully Approved')->orWhere("latest_status", "Completed")->paginate($per_page);
        } else {

            $position_name = $data_user["findOra"]->position->sname;
            if ($position_name === "BUSINESS CONSULTANT") {
                $purchaseAgreement = PurchaseAgreement::with("products.quoteProduct")->where('latest_status', "!=",'Fully Approved')->orWhere("latest_status", "!=","Completed")->paginate($per_page);
            } else {
                $purchaseAgreement = PurchaseAgreement::with(['products.quoteProduct'])
                    ->join('main-db.trx_approvals', 'trx_purchase_agreements.approval_id', '=', 'trx_approvals.id')
                    ->where('trx_approvals.employee_id', $get_emp->id)
                    ->where(function ($query) {
                        $query->where('trx_approvals.processed', 'waiting')
                            ->orWhere('trx_approvals.processed', 'rejected');
                    })
                    ->select('trx_purchase_agreements.*')
                    ->paginate($per_page);

            }
        }

        return response()->json([
            'message' => 'Purchase Agreement List',
            'data' => $purchaseAgreement
        ]);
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
}
