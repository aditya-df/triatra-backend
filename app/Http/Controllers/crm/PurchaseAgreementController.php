<?php
// PJB Controller
namespace App\Http\Controllers\crm;

use App\Http\Controllers\Controller;
use App\Http\Controllers\GlobalController;
use App\Http\Controllers\TransactionApprovalTrait;
use App\Http\Models\Crm\PurchaseAgreement;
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
                    if (!$quote || !$quoteProduct) {
                        return response()->json([
                            'message' => 'Quote not found'
                        ], 404);
                    }

                    //bulk insert into purchase agreement
                    $purchase_agreement = new PurchaseAgreement();
                    $purchase_agreement->pjb_type = $value['pjb_type'];
                    $purchase_agreement->quote_id = $quote->id;
                    $purchase_agreement->status = "In Progress";

                    if ($value['pjb_type'] === "Triatra") {
                        $purchase_agreement->aggrement_number = $value['pjb_id'];
                    }

                    if ($purchase_agreement->save()) {
                        foreach ($quoteProduct as $product) {
                            $purchase_agreement->products()->create([
                                "quote_product_id" => $product->id,
                                "quantity" => $product->quantity,
                            ]);
                        }
                        return response()->json([
                            'message' => 'Purchase Agreement created successfully'
                        ]);
                    } else {
                        return response()->json([
                            'message' => 'Failed to create Purchase Agreement'
                        ], 500);
                    }
                }
                return response()->json([
                    'message' => 'Purchase Agreement Controller'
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
            'products.*.quote_product_id' => 'required',
            'products.*.quantity' => 'required',
            'products.*.estimate_delivery' => 'required',
            'products.*.term_of_payment' => 'required',
            'products.*.location_delivery' => 'required',
            'products.*.incoterm' => 'required',
            'quote_id' => 'required',
            'type_payment' => 'required',
            'down_payment' => 'required',
            'pjb_type' => 'required',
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

        $product = $request->products[0]['product'];
        $quantity = $request->products[0]['quantity'];
        $specification = $request->products[0]['specification'];
        $term_of_condition = $request->products[0]['term_of_condition'];
        $location_delivery = $request->products[0]['location_delivery'];

        $get_emp = Employee::where('employee_id', $purchaseAgreement->employee_id)->first();

        DB::beginTransaction();

        try {
            $purchaseAgreement = $purchaseAgreement->update([
                "agreement_number" => $request->agreement_number,
                "request_date" => $request->request_date,
                "seller_name" => $request->seller_name,
                "seller_address" => $request->seller_address,
                "seller_province" => $request->seller_province,
                "seller_city" => $request->seller_city,
                "seller_sub_district" => $request->seller_sub_district,
                "seller_postal_code" => $request->seller_postal_code,
                "customer_id" => $request->customer_id,
                "product" => $product,
                "quantity" => $quantity,
                "specification" => $specification,
                "term_of_condition" => $term_of_condition,
                "location_delivery" => $location_delivery,
                "quote_id" => $request->quote_id,
                "type_payment" => $request->type_payment,
                "down_payment" => $request->down_payment,
                "attachment_pjb_by_customer" => $filename,
                "created_by" => $userId,
            ]);

            foreach ($request->products as $product) {
                $purchaseAgreement->products()->create([
                    "estimate_date" => $product['estimate_date'],
                ]);
            }

            $approval = $this->addNewApproval("Purchase Agreement", $get_emp->user_id, $get_emp->user_id,$get_emp->id,0, date("Y-m-d"),$purchaseAgreement->id,1, "");

            if (!$approval['status']) {
                $purchaseAgreement->products()->delete();
                $purchaseAgreement->delete();

                DB::rollBack();
                return response()->json([
                    'message' => 'Failed to request Purchase Agreement'
                ], 500);
            }
            $purchaseAgreement->update([
                "approval_id" => $approval->id,
                "status" => "Pending by Sales Manager"
            ]);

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

        $userId = $auth->userId;
        $status = $request->status;
        $get_emp = Employee::where('user_id', $userId)->first();

        if ($status == 'active') {
            $purchaseAgreement = PurchaseAgreement::where('status', 'Fully Approved')->orWhere("status", "Completed")->get();
        } else {
            $purchaseAgreement = PurchaseAgreement::whereHas('approval', function ($query) use ($get_emp) {
                $query->where('employee_id', $get_emp->id)->where('status', 'waiting')->orWhere('status','rejected');
            })->where("status",'In Progress')->get();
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

        $purchaseAgreement = PurchaseAgreement::with("quote","employee")->where('id', $id)->first();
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
            $path = app()->basePath("public/uploads/purchase_agreement/".$purchaseAgreement->attachment_signed_pjb_bod);
            return response()->download($path);
        } else if ($purchaseAgreement->status === "Completed") {
            $path = app()->basePath("public/uploads/purchase_agreement/".$purchaseAgreement->attachment_signed_pjb_customer);
            return response()->download($path);
        } else {
            $path = app()->basePath("public/uploads/purchase_agreement/".$purchaseAgreement->attachment_pjb_by_customer);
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
            'seller_sub_district' => 'required',
            'seller_postal_code' => 'required',
            'customer_id' => 'required',
            'products' => 'required|array|min:1', // make sure products is an array and has at least 1 item,
            'products.*.product' => 'required',
            'products.*.quantity' => 'required',
            'products.*.specification' => 'required',
            'products.*.estimate_date' => 'required|date',
            'products.*.term_of_condition' => 'required',
            'products.*.location_delivery' => 'required',
            'quote_id' => 'required',
            'type_payment' => 'required',
            'down_payment' => 'required',
            'pjb_type' => 'required',
        ]);

        if ($request->hasFile("attachment")) {
            $file = $request->file("attachment");
            $filename = $userId . '-' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
            $file->move(app()->basePath("public/uploads/purchase_agreement"),$filename);
            $request['attachment_pjb_by_customer'] = $filename;
        }
    }
}
