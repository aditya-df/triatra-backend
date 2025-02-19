<?php

namespace App\Http\Controllers\crm;

use App\Http\Controllers\Controller;
use App\Http\Models\Crm\DownPayment;
use App\Http\Models\Crm\DownPaymentProduct;
use App\Http\Models\Crm\PurchaseAgreement;
use App\Http\Models\Crm\Quote;
use App\Http\Models\Customer;
use App\Http\Models\EmailQueue;
use App\Http\Models\Employee;
use App\Http\Models\SystemConfig;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DPRequestController extends Controller {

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
                        if ($field == 'no_po') {
                            $condition = "trx_down_payments.no_po LIKE '%$value%'";
                        }
                        if ($field == 'latest_status') {
                            $condition = "trx_down_payments.latest_status LIKE '%$value%'";
                        }
                        if ($field == 'sales_name') {
                            $condition = "ms_employees.full_name LIKE '%$value%'";
                        }
                        if ($field == 'customer') {
                            $condition = "ms_customers.company_name LIKE '%$value%'";
                        }
                        if ($field == 'dp') {
                            $condition = "trx_down_payments.dp LIKE '%$value%'";
                        }
                        if ($field == 'dp_amount_total') {
                            $condition = "trx_down_payments.dp_amount_total LIKE '%$value%'";
                        }
                        break;
                    case 'beginsWith':
                        $operatorValue = 'LIKE';
                        if ($field == 'no_po') {
                            $condition = "trx_down_payments.no_po LIKE '%$value%'";
                        }
                        if ($field == 'latest_status') {
                            $condition = "trx_down_payments.latest_status LIKE '%$value%'";
                        }
                        if ($field == 'sales_name') {
                            $condition = "ms_employees.full_name LIKE '%$value%'";
                        }
                        if ($field == 'customer') {
                            $condition = "ms_customers.company_name LIKE '%$value%'";
                        }
                        if ($field == 'dp') {
                            $condition = "trx_down_payments.dp LIKE '%$value%'";
                        }
                        if ($field == 'dp_amount_total') {
                            $condition = "trx_down_payments.dp_amount_total LIKE '%$value%'";
                        }
                        break;
                }

                if ($condition) {
                    return $condition;
                } else {
                    if ($field == 'no_po') {
                        return "trx_down_payments.no_po $operatorValue '$value'";
                    } elseif ($field == 'latest_status') {
                        return "trx_down_payments.latest_status $operatorValue '$value'";
                    } elseif ($field == 'sales_name') {
                        return "ms_employees.full_name $operatorValue '$value'";
                    } else if ($field == 'customer') {
                        return "ms_customers.company_name $operatorValue '$value'";
                    } else if ($field == 'dp') {
                        return "trx_down_payments.dp $operatorValue '$value'";
                    } else if ($field == 'dp_amount_total') {
                        return "trx_down_payments.dp_amount_total $operatorValue '$value'";
                    } else if ($field == 'created_at') {
                        return "DATE(trx_down_payments.created_at) $operatorValue '$value'";
                    }
                }
            }
        });

        return $conditions->implode(" $combinator ");
    }

    private function getListEmployeeFinanceDept() {
        $query = "
            SELECT me.full_name, me.office_email, mp.sname, me.id, me.user_id FROM trx_organization_assignments
                JOIN `main-db`.ms_positions mp on trx_organization_assignments.position_id = mp.id
                JOIN `main-db`.ms_employees me on trx_organization_assignments.employee_id = me.id
            WHERE mp.sname LIKE '%FINANCE%'
        ";

        $data = DB::connection('main')->select($query);

        return $data;
    }

    function formatRupiah($amount)
    {
        return number_format($amount, 0, ',', '.');
    }

    private function getCustomerAbbreviation($customerName)
    {
        $words = explode(" ", strtoupper($customerName)); // Split name by space
        $abbr = "";
        foreach ($words as $word) {
            if (!empty($word)) {
                $abbr .= $word[0]; // Take the first letter of each word
            }
        }
        return substr($abbr, 0, 3); // Take first 3 letters as abbreviation
    }

    private function getNextRunningNumber($year)
    {
        $lastPo = DB::connection("crm")->table('trx_down_payments')
            ->whereYear('created_at', $year)
            ->orderBy('id', 'desc')
            ->first();

        $nextNumber = $lastPo ? intval(substr($lastPo->po_no, -4)) + 1 : 1;

        return str_pad($nextNumber, 4, "0", STR_PAD_LEFT); // Ensure 4-digit format (e.g., 0116)
    }

    public function generatePurchaseOrderNumber($customerName) {
        $romanMonths = [
            1 => 'I',
            2 => 'II',
            3 => 'III',
            4 => 'IV',
            5 => 'V',
            6 => 'VI',
            7 => 'VII',
            8 => 'VIII',
            9 => 'IX',
            10 => 'X',
            11 => 'XI',
            12 => 'XII'
        ];
        $currentMonth = (int)date('m');
        $currentMonthRoman = $romanMonths[$currentMonth];
        $currentYear = date('Y');

        return $currentYear . "-". $currentMonthRoman . "/PO/".$this->getCustomerAbbreviation($customerName). "/WG/".$this->getNextRunningNumber($currentYear);
    }

    public function getLogoTriatra() {
        $logo = SystemConfig::where("id",88)->first();
        return $logo->value;
    }

    public function formatingNumber($npwp) {
        // Hapus semua karakter selain angka
        $npwp = preg_replace('/\D/', '', $npwp);

        // Format NPWP menjadi 99.999.999.9-999.999
        return substr($npwp, 0, 2) . '.' .
            substr($npwp, 2, 3) . '.' .
            substr($npwp, 5, 3) . '.' .
            substr($npwp, 8, 1) . '-' .
            substr($npwp, 9, 3) . '.' .
            substr($npwp, 12, 3);
    }

    public function getHeadDocument ($documentInfo) {
        return '
            <head>
                <title>'.$documentInfo.'</title>
                <style>
                    * {
                        margin: 0;
                        padding: 0;
                        box-sizing: border-box;
                        font-family: "Courier New", Courier, monospace;
                        font-size: 12px;
                    }

                    .container {
                        max-width: 1000px;
                        margin: 20px auto;
                        padding: 20px;
                    }

                    .triatra-logo {
                        width: 200px;
                        height: 40px;
                    }

                    .page-break {
                        page-break-before: always;
                    }

                    .company-title {
                        font-size: 14px;
                        font-weight: bold;
                    }

                    .title {
                        font-size: 24px;
                        text-align: center;
                        font-weight: bold;
                        font-family: Arial, sans-serif;
                    }

                    table {
                        width: 100%;
                        border-collapse: collapse;
                    }

                    .no-border {
                        border: none;
                    }

                    .header-table td {
                        border: none;
                    }

                    .account-table td {
                        padding-bottom: 5px;
                    }

                    .footer-table {
                        margin-top: 80px;
                    }

                    .footer-line {
                        text-align: right;
                        padding-bottom: 10px;
                    }

                    .footer-line hr {
                        width: 300px;
                        margin: 0 0 0 auto;
                        border: none;
                        border-top: 1px solid black;
                    }

                    .text-right {
                        text-align: right;
                    }

                </style>
            </head>
        ';
    }

    public function getHeaderProformaInvoice() {
        return '
            <tr>
                <td style="border: 1px solid black">
                    <table class="header-table">
                        <tr>
                            <img src="'.$this->getLogoTriatra().'" alt="Logo" class="triatra-logo" style="padding: 10px;"/>
                            <td class="title">PROFORMA INVOICE</td>
                        </tr>
                        <tr>
                            <td style="padding-top: 12px">
                            <span class="company-title">PT TRIATRA SINERGI PRATAMA</span> <br>
                                Jl. Raya Bekasi Km. 22, Cakung Barat, Cakung, <br>
                                Kota Adm. Jakarta Timur - Indonesia <br>
                                Phone : 021-24576818 <br>
                                Fax : 021-4622748
                            </td>
                            <td style="padding-top: 16px; vertical-align: bottom;">
                                <table>
                                    <tr>
                                        <td>INVOICE NO</td>
                                        <td>:</td>
                                        <td>3100000070</td>
                                    </tr>
                                    <tr>
                                        <td>INVOICE DATE</td>
                                        <td>:</td>
                                        <td>16.07.2024</td>
                                    </tr>
                                    <tr>
                                        <td>SALES ORDER NO</td>
                                        <td>:</td>
                                        <td>2100001217</td>
                                    </tr>
                                    <tr>
                                        <td>CUSTOMER NO</td>
                                        <td>:</td>
                                        <td>72003785</td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        ';
    }

    public function getHeaderAdvanceInvoice() {
        return '
            <tr>
                <td style="border: 1px solid black">
                    <table class="header-table">
                        <tr>
                            <img src="'.$this->getLogoTriatra().'" alt="Logo" class="triatra-logo" style="padding: 10px;"/>
                            <td class="title">ADVANCE INVOICE</td>
                        </tr>
                        <tr>
                            <td style="padding-top: 28px">
                            <span class="company-title">PT TRIATRA SINERGI PRATAMA</span> <br>
                                Jl. Raya Bekasi Km. 22, Cakung Barat, Cakung, <br>
                                Kota Adm. Jakarta Timur - Indonesia <br>
                                Phone : 021-24576818 <br>
                                Fax : 021-4622748
                            </td>
                            <td style="padding-top: 32px">
                                <table>
                                    <tr>
                                        <td>PAYMENT DOC.</td>
                                        <td>:</td>
                                        <td>1400000037</td>
                                    </tr>
                                    <tr>
                                        <td>PAYMENT DATE</td>
                                        <td>:</td>
                                        <td>19.07.2024</td>
                                    </tr>
                                    <tr>
                                        <td>INVOICE NO</td>
                                        <td>:</td>
                                        <td>310000070</td>
                                    </tr>
                                    <tr>
                                        <td>INVOICE DATE</td>
                                        <td>:</td>
                                        <td>16.07.2024</td>
                                    </tr>
                                    <tr>
                                        <td>SALES ORDER NO</td>
                                        <td>:</td>
                                        <td>2100001217</td>
                                    </tr>
                                    <tr>
                                        <td>CUSTOMER NO</td>
                                        <td>:</td>
                                        <td>72003785</td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        ';
    }

    public function getShipperInformation ($dpRequest) {
        return '
            <tr>
                <td style="border-left: 1px solid black; border-right: 1px solid black; border-bottom: 1px solid black">
                    <table>
                        <tr>
                            <td style="border-right: 1px solid black; width: 50%; vertical-align: top">
                                To : <br>
                                '. $dpRequest->customer->company_name  .'

                                <div style="padding-top: 20px">
                                    '. $dpRequest->customer->province .' <br>
                                    N.P.W.P : 91..18.2.3.4.7.4.-01
                                </div>
                            </td>
                            <td style="vertical-align: top;width: 70%;">
                                Ship To : <br>
                                '. $dpRequest->customer->company_name  .'

                                <div style="padding-top: 20px">
                                    '. $dpRequest->customer->province .' <br>
                                </div>
                            </td>
                    </tr>
                    </table>
                </td>
            </tr>
        ';
    }

    public function getItemInformation ($dpRequest, $items, $number = 0) {
        return '
            <tr>
                <td style="border-left: 1px solid black; border-right: 1px solid black; border-bottom: 1px solid black">
                    <table style="height: 30%">
                        <tr>
                            <td style="border-right: 1px solid black; vertical-align: top; text-align: center; border-bottom: 1px solid black;">
                                No.
                            </td>
                            <td style="border-right: 1px solid black; vertical-align: top; text-align: center; border-bottom: 1px solid black; width: 36.4%;">
                                Material Code
                            </td>
                            <td style="border-right: 1px solid black; vertical-align: top; text-align: center; border-bottom: 1px solid black; width: 40%;">
                                Material Description
                            </td>
                            <td style="border-right: 1px solid black; vertical-align: top; text-align: center; border-bottom: 1px solid black; width: 11.86%;">
                                QTY
                            </td>
                            <td style="border-right: 1px solid black; vertical-align: top; text-align: center; border-bottom: 1px solid black; width: 8.8%;">
                                UoM
                            </td>
                            <td style="border-right: 1px solid black; vertical-align: top; text-align: center; border-bottom: 1px solid black; width: 38%;">
                                Unit Price
                            </td>
                            <td style="border-right: 1px solid black; vertical-align: top; text-align: center; border-bottom: 1px solid black; width: 43%;">
                                Price Amount
                            </td>
                            <td style="vertical-align: top; text-align: center; border-bottom: 1px solid black; width: 50%;">
                                Remarks
                            </td>
                        </tr>
                        '. $this->generateItemListHTML($items, $number) .'
                    </table>
                </td>
            </tr>
        ';
    }

    public function getDocumentInfo ($agreementNumber, $dpRequest, $termPayment) {
        return '
            <tr>
                <td style="border-left: 1px solid black; border-right: 1px solid black; border-bottom: 1px solid black">
                    <table style="table-layout: fixed;">
                        <tr>
                            <td style="border-right: 1px solid black; width: 50%; vertical-align: top; white-space: normal; word-wrap: break-word;">
                                PJB NO: <br>
                                '.$agreementNumber.'
                            </td>
                            <td style="border-right: 1px solid black; width: 60%; vertical-align: top">
                                Purchase Order No: <br>
                                '.$dpRequest->po_no.'
                            </td>
                            <td style="border-right: 1px solid black; width: 54%; vertical-align: top">
                                Purchase Order Date: <br>
                                '. str_replace(".", "-", $dpRequest->po_date) .'
                            </td>
                            <td style="border-right: 1px solid black; width: 50%; vertical-align: top">
                                Tax Invoice No: <br>
                            </td>
                            <td style="width: 50%; vertical-align: top">
                                Term of Payment: <br>
                                '.$termPayment.'
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        ';
    }

    public function getInvoiceSummary ($dpRequest, $purchaseAgreement) {
        return '
            <tr>
                <td style="border-left: 1px solid black; border-right: 1px solid black; border-bottom: 1px solid black">
                    <table>
                        <tr>
                            <td style="padding: 5px; border-bottom: 1px solid black; border-right: 1px solid black; vertical-align: top; width: 36.47%" rowspan="2">Shipping Marks:</td>
                            <td style="padding: 5px; border-right: 1px solid black; width: 25.75%;">
                                Currency: <br>
                                IDR
                            </td>
                            <td style="padding: 5px;" rowspan="3">
                                <table style="width: 100%; border-collapse: collapse;">
                                    <tr>
                                        <td style="padding: 5px;">Total</td>
                                        <td style="padding: 5px;">:</td>
                                        <td style="padding: 5px; text-align: right;">'.$this->formatRupiah($dpRequest->quote->total_extended_amount ?? 0).'</td>
                                    </tr>
                                    <tr>
                                        <td style="padding: 5px;">Down Payment</td>
                                        <td style="padding: 5px;">:</td>
                                        <td style="padding: 5px; text-align: right;">'.$this->formatRupiah($dpRequest->dp_amount_total ?? 0).'</td>
                                    </tr>
                                    <tr>
                                        <td style="padding: 5px;">PPN (V.A.T):</td>
                                        <td style="padding: 5px;">:</td>
                                        <td style="padding: 5px; text-align: right;">'.$this->formatRupiah($this->calculateVATPrice($dpRequest->dp_amount_total, $dpRequest->vat)).'</td>
                                    </tr>
                                    <tr>
                                        <td style="padding: 5px;"><strong>Grand Total</strong></td>
                                        <td style="padding: 5px;">:</td>
                                        <td style="padding: 5px; text-align: right;"><strong>'.$this->calculateTotalPrice($dpRequest->dp_amount_total, $dpRequest->vat).'</strong></td>
                                    </tr>
                                </table>
                            </td>
                        </tr>

                        <!-- Row 2 -->
                        <tr>
                            <td style="border: 1px solid black; padding: 5px; width: 25.75%;">
                                Incoterm: <br>
                                '.$purchaseAgreement->products[0]->incoterm.'
                            </td>
                        </tr>

                        <!-- Row 3 -->
                        <tr>
                            <td style="padding: 5px; vertical-align: top; width: 36.47%; border-right: 1px solid black;">Notes:</td>
                            <td style="padding: 5px; border-right: 1px solid black; width: 25.75%;">
                                Due Date: <br>
                                '.date("d.m.Y").'
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        ';
    }

    public function getDocumentFooter ($dpRequest, $currentPage = 1, $totalPage = 1) {
        return '
            <p style="margin-top: 12px;">
                The total selling price including VAT stated in the invoice is based on the purchase order. Payment using cheque / bilyet giro should be made payable to PT Triratra Sinergia Pratama. Payment is considered to be made after it is effectively received in the PT. Triratra Sinergia Pratama account. Payment by wire transfer must include the customers name.
            </p>
            <p>
                For customers who use financing facilities from finance companies or banks, the payment terms follow the payment terms in the financing agreement between the buyer and the financing company or bank.
            </p>

            <table style="padding-bottom: 40px; padding-top: 20px;">
                <tr>
                    <td>Payment using bank transfer should be via:</td>
                    <td class="text-right">Jakarta, '.date("d.m.Y").'</td>
                </tr>
            </table>

            <table class="account-table">
                <tr>
                    <td>A/C No:</td>
                </tr>
                <tr>
                    <td>A/C Currency: IDR</td>
                </tr>
            </table>

            <!-- Footer Section -->
            <table class="footer-table">
                <tr>
                    <td class="footer-line" colspan="2">
                        <hr>
                    </td>
                </tr>
                <tr>
                    <td>Print of 1</td>
                    <td class="text-right">Page '.$currentPage.' of '.$totalPage.'</td>
                </tr>
            </table>
        ';
    }

    public function generateItemListHTML($items, $globalNum = 0) {
        $heightRow = 30 / count($items);
        $html = "";
        foreach ($items as $key => $item) {
            $html .= '
                <tr>
                    <td style="border-right: 1px solid black; vertical-align: top; text-align: center; height: '.$heightRow.'%;">
                        '. $globalNum + 1 .'
                    </td>
                    <td style="border-right: 1px solid black; vertical-align: top; text-align: center; height: '.$heightRow.'%; width: 36.3%;">
                        '. $item->quoteProduct->part_number .'
                    </td>
                    <td style="border-right: 1px solid black; vertical-align: top; text-align: center; height: '.$heightRow.'%; width: 40%;">
                        '. $item->quoteProduct->product_description .'
                    </td>
                    <td style="border-right: 1px solid black; vertical-align: top; text-align: center; height: '.$heightRow.'%; width: 11.3%;">
                        '. $item->quoteProduct->quantity .'
                    </td>
                    <td style="border-right: 1px solid black; vertical-align: top; text-align: center; height: '.$heightRow.'%; width: 8.8%;">
                        '.$item->quoteProduct->uom.'
                    </td>
                    <td style="border-right: 1px solid black; vertical-align: top; text-align: center; height: '.$heightRow.'%; width: 38%;">
                        '. $this->formatRupiah($item->quoteProduct->standard_price) .'
                    </td>
                    <td style="border-right: 1px solid black; vertical-align: top; text-align: center; height: '.$heightRow.'%; width: 42.5%;">
                        '. $this->formatRupiah($item->quoteProduct->amount_sales_price) .'
                    </td>
                    <td style="vertical-align: top; text-align: center; height: '.$heightRow.'%; width: 50%;">

                    </td>
                </tr>
            ';
            $globalNum++;
        }

        return $html;
    }

    public function countExtraPages ($totalItem, $perPage) {
        $pages = ceil($totalItem / $perPage);
        return $pages;
    }

    public function generateNextPageHTML($dpRequest, $agreementNumber, $termPayment, $purchaseAgreement, $documentType = "proforma") {
        $perPage = 5;
        $totalItem = count($dpRequest->product);
        $pages = $this->countExtraPages($totalItem, $perPage);
        if ($pages === 1) {
            return "";
        }

        $startingPage = 2;
        $startingIndex = ($startingPage - 1) * $perPage;
        $extraPages = $pages - 1;
        $startingGlobalNum = 5;

        $header = $documentType === "proforma" ? $this->getHeaderProformaInvoice() : $this->getHeaderAdvanceInvoice();

        $html = '';
        for ($i=0; $i < $extraPages ; $i++) {
            if ($i != $extraPages) {
                $currentItem = $dpRequest->product->slice($startingIndex, $perPage);
                $html .= '<div class="page-break"></div>';
                $html .= '
                    <div class="container">
                        <table>
                            '.$header.'
                            '.$this->getShipperInformation($dpRequest).'
                            '.$this->getDocumentInfo($agreementNumber, $dpRequest, $termPayment).'
                            '.$this->getItemInformation($dpRequest,$currentItem, $startingGlobalNum).'
                            '.$this->getInvoiceSummary($dpRequest, $purchaseAgreement).'
                        </table>
                        '.$this->getDocumentFooter($dpRequest, $i+2, $pages).'
                    </div>
                ';

                $startingIndex *= 2;
                $startingGlobalNum *= 2;
            }
        }
        return $html;

    }

    public function calculateVATPrice ($price, $vat) {
        $vat = ($price * $vat) / 100;
        return $vat;
    }

    public function calculateTotalPrice ($price, $vat) {
        $vatValue = $this->calculateVATPrice($price, $vat);
        $total = $price + $vatValue;
        return $this->formatRupiah($total);
    }

    public function storeFromCRM (Request $request) {
        $data = $request->all();
        if ($data) {
            $quote_number_id = $data['quote_number_id'];
            $customer_crm = $data['customer'];
            $quote = Quote::with("quoteProduct")->where("quote_number_id_crm", $quote_number_id)->first();
            $customer = Customer::where("company_name", $customer_crm)->first();
            $sales = Employee::where("id", $quote->employee_id)->first();

            if (!$quote || !$customer) {
                return response()->json([
                    "message" => "Customer or Quote data is not found in customer db / quote db"
                ],500);
            }

            try {
                $dataDP = DB::transaction(function () use ($quote, $customer, $data) {
                    $down_payment = DownPayment::create([
                        "quote_id" => $quote->id,
                        "ship_to_party" => $customer->id,
                        "po_no" => $this->generatePurchaseOrderNumber($customer->company_name),
                        "po_date" => $data['po_date'],
                        "dp" => $data['dp'],
                        "vat" => $data['vat'],
                        "dp_amount_total" => $data['dp_amount_total'],
                        "cust_group" => $data['cust_group'],
                        "latest_status" => "DP Request"
                    ]);

                    foreach ($quote->quoteProduct as $key => $value) {
                        DownPaymentProduct::create([
                            "quote_product_id" => $value->id,
                            "down_payment_id" => $down_payment->id,
                            "dp_amount" => $data['product'][$key]['dp_amount']
                        ]);
                    }

                    return $down_payment;
                });
            } catch (\Exception $e) {
                return response()->json([
                    "message" => $e->getMessage(),
                    "data" => null
                ],500);
            }

            $bodyMail = "
                <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                    <strong><p>Dear Finance Dept,</p></strong>
                    <p>A new Down Payment (DP) request has been submitted. You can review the details by clicking the link below:</p>
                    <div style='margin-top: 18px; padding: 14px; border: 1px solid #ccc; border-radius: 8px;'>
                        <p style='color: #6C6C6C; font-weight: bold;'>Down Payment Detail :</p>
                        <table style='width: 100%; border-collapse: collapse;'>
                            <tr>
                                <td style='padding: 12px; color: #444; width: 30%; background: #F5F5F7;'>No PO</td>
                                <td style='padding: 12px; font-weight: bold; color: #444; background: #F5F5F7;'>".$dataDP->po_no."</td>
                            </tr>
                            <tr>
                                <td style='padding: 12px; color: #444; background: #FFFFFF;'>Order Type</td>
                                <td style='padding: 12px; font-weight: bold; color: #444; background: #FFFFFF;'>UNIT</td>
                            </tr>
                            <tr>
                                <td style='padding: 12px; color: #444; background: #F5F5F7;'>Sales Name</td>
                                <td style='padding: 12px; font-weight: bold; color: #444; background: #F5F5F7;'>".$sales->full_name."</td>
                            </tr>
                            <tr>
                                <td style='padding: 12px; color: #444; background: #FFFFFF;'>Transaction Type</td>
                                <td style='padding: 12px; font-weight: bold; color: #444; background: #FFFFFF;'>Unit</td>
                            </tr>
                            <tr>
                                <td style='padding: 12px; color: #444; background: #F5F5F7;'>Customer</td>
                                <td style='padding: 12px; font-weight: bold; color: #444; background: #F5F5F7;'>".$customer->company_name."</td>
                            </tr>
                            <tr>
                                <td style='padding: 12px; color: #444; background: #FFFFFF;'>%DP</td>
                                <td style='padding: 12px; font-weight: bold; color: #444; background: #FFFFFF;'>".$dataDP->dp."%</td>
                            </tr>
                            <tr>
                                <td style='padding: 12px; color: #444; background: #F5F5F7;'>Total Amount</td>
                                <td style='padding: 12px; font-weight: bold; color: #444; background: #F5F5F7;'>IDR ".$this->formatRupiah($dataDP->dp_amount_total)."</td>
                            </tr>
                            <tr>
                                <td style='padding: 12px; color: #444; background: #FFFFFF;'>Created Date</td>
                                <td style='padding: 12px; font-weight: bold; color: #444; background: #FFFFFF;'>".date("d F Y", strtotime($dataDP->created_at))."</td>
                            </tr>
                        </table>
                    </div>
                    <table role='presentation' width='100%' cellspacing='0' cellpadding='0' style='margin-top: 20px;'>
                        <tr>
                            <td align='center'>
                                 <a href='" . env('URL_DESKTOP') . "/#/fbd/invoice-process/dp-request?id=". $dataDP->id ."' target='_blank'
                                style='display: inline-block; padding: 12px 24px; font-size: 16px; color: white;
                                        background-color: #FB7B70; border-radius: 5px; text-decoration: none;
                                        text-align: center; font-weight: bold;'>
                                    Click here to access
                                </a>
                            </td>
                        </tr>
                    </table>

                    <!-- Footer -->
                    <p style='margin-top: 20px;'>Needs to be completed before proceeding. Thank you for your prompt attention to this matter.  Thank you!</p>
                    <p>Best regards,
                    <strong>
                        <br>Dikantor Team<br>PT Triatra Sinergia Pratama</p>
                    </strong>
                </div>
            ";

            $currentDateTime = date('Y-m-d H:i:s');

            $listFinance = $this->getListEmployeeFinanceDept();
            $payload_email = [];

            foreach ($listFinance as $value) {
                array_push($payload_email, [
                    "recipient_email" => $value->office_email,
                    "user_id_target" => $value->user_id,
                    "subject" => "New DP Request Received - ". $dataDP->po_no,
                    "email_type" => 'dikantor',
                    "email_body_custom" => $bodyMail,
                    "action_from" => 'New DP Request',
                    "status_send" => false,
                    "created_by" => $value->user_id,
                    "created_at" => $currentDateTime,
                    "updated_at" => $currentDateTime
                ]);
            }

            // send mail
            EmailQueue::insert($payload_email);

            return response()->json([
                "message" => "Success",
                "data" => $dataDP
            ],201);

        } else {
            return response()->json([
                "message" => "Data not found"
            ],500);
        }
    }

    public function listDPRequest (Request $request) {
        $type = $request->type; // proforma invoice/advance invoice
        $per_page = $request->per_page;
        $page = $request->page;
        $sort_by = $request->sort_by ?? 'created_at';
        $sort_type = $request->sort_type ?? 'desc';
        $filters = $request->filters;
        $year = $request->year;
        $month = $request->month;

        switch ($sort_by) {
            case 'no_po':
                $sort_by = 'trx_down_payments.no_po';
                break;
            case 'latest_status':
                $sort_by = 'trx_down_payments.latest_status';
                break;
            case 'dp':
                $sort_by = 'trx_down_payments.dp';
                break;
            case 'dp_amount_total':
                $sort_by = 'trx_down_payments.dp_amount_total';
                break;
            case 'sales_name' :
                $sort_by = 'ms_employees.full_name';
                break;
            case 'customer_name' :
                $sort_by = 'ms_customers.company_name';
                break;
            default:
                $sort_by = 'trx_down_payments.created_at';
                break;
        }

        $offset = ($page - 1) * $per_page;
        $paginationEmpty = [
            'currentPage' => (int) $page,
            'pageSize' => (int) $per_page,
            'totalPages' => 1,
            'totalRecord' => 0,
        ];

        $sort_type = in_array(strtolower($sort_type), ['asc', 'desc']) ? $sort_type : 'desc';

        $whereCondition = '';
        if ($filters) {
            $filterObj = json_decode($filters, true);
            $whereCondition = $this->buildCustomWhereClause($filterObj);
        }

        $countQuery = "SELECT COUNT(*) as total FROM trx_down_payments LEFT JOIN trx_quotes ON trx_down_payments.quote_id = trx_quotes.id
            LEFT JOIN `main-db`.ms_employees ON trx_quotes.employee_id = `main-db`.ms_employees.id
            LEFT JOIN `customer-db`.ms_customers ON trx_down_payments.ship_to_party = `customer-db`.ms_customers.id";

        $dataQuery = "
            SELECT trx_down_payments.id, po_no, trx_down_payments.latest_status, ms_employees.full_name, ms_customers.company_name, dp, dp_amount_total, trx_down_payments.created_at FROM trx_down_payments
            LEFT JOIN trx_quotes ON trx_down_payments.quote_id = trx_quotes.id
            LEFT JOIN `main-db`.ms_employees ON trx_quotes.employee_id = `main-db`.ms_employees.id
            LEFT JOIN `customer-db`.ms_customers ON trx_down_payments.ship_to_party = `customer-db`.ms_customers.id
        ";

        if ($type === "proforma invoice") {
            $specialWhere = "(trx_down_payments.latest_status = 'DP Request' OR trx_down_payments.latest_status = 'Waiting Cash In')";
        } else {
            $specialWhere = "(trx_down_payments.latest_status = 'Already Cash In')";
        }

        if ($whereCondition || $specialWhere) {
            $countQuery .= " WHERE ";
            $conditions = [];
            if ($whereCondition) {
                $conditions[] = $whereCondition;
            }
            if ($specialWhere) {
                $conditions[] = $specialWhere;
            }
            if ($year || $month) {
                $conditions[] = "(YEAR(trx_down_payments.created_at) = $year AND MONTH(trx_down_payments.created_at) = $month)";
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
            if ($year || $month) {
                $conditions[] = "(YEAR(trx_purchase_agreements.created_at) = $year AND MONTH(trx_purchase_agreements.created_at) = $month)";
            }
            $dataQuery .= implode(" AND ", $conditions);
        }

        $dataQuery .= " ORDER BY $sort_by $sort_type LIMIT $per_page OFFSET $offset;";
        $dpRequest = DB::connection('crm')->select($dataQuery);

        $pagination = [
            'currentPage' => $page,
            'pageSize' => $per_page,
            'totalPages' => ceil(($totalCount ? $totalCount : 1) / $per_page),
            'totalRecord' => $totalCount,
        ];

        if ($totalCount > 0) {
            return response()->json([
                'data' => $dpRequest,
                'pagination' => $pagination,
                'related' => [],
            ]);
        } else {
            return response()->json([
                'data' => null,
                'pagination' => $paginationEmpty,
                'related' => [],
            ]);
        }
    }

    public function detailDPRequest ($id) {
        $downPayment = DownPayment::with("customer","quote","product.quoteProduct")->find($id);
        if (!$downPayment) {
            return response()->json([
                "message" => "Data not found",
            ],404);
        }

        return response()->json([
            "message" => "Success",
            "data" => $downPayment
        ],200);
    }

    public function monthlyOverviewDP (Request $request) {
        $year = $request->year;
        $month = $request->month;

        // Validate input
        if (!is_numeric($year) || !is_numeric($month) || $month < 1 || $month > 12) {
            return response()->json([
                "message" => "Invalid input",
                "data" => null
            ], 400);
        }

        // Get last month and year
        $lastMonth = ($month == 1) ? 12 : $month - 1;
        $lastYear = ($month == 1) ? $year - 1 : $year;

        // Query current month total DP
        $currentMonthDP = DB::connection('crm')->selectOne("
            SELECT SUM(dp_amount_total) as total
            FROM trx_down_payments
            WHERE YEAR(created_at) = ? AND MONTH(created_at) = ?", [$year, $month]
        )->total ?? 0;

        // Query last month total DP
        $lastMonthDP = DB::connection('crm')->selectOne("
            SELECT SUM(dp_amount_total) as total
            FROM trx_down_payments
            WHERE YEAR(created_at) = ? AND MONTH(created_at) = ?", [$lastYear, $lastMonth]
        )->total ?? 0;

        // Calculate percentage difference
        $comparisonRate = ($lastMonthDP > 0) ? (($currentMonthDP - $lastMonthDP) / $lastMonthDP) * 100 : ($currentMonthDP > 0 ? 100 : 0);

        // Determine the indicator color
        if ($currentMonthDP == $lastMonthDP) {
            $indicatorColor = "grey";  // No movement
        } elseif ($comparisonRate > 0) {
            $indicatorColor = "green"; // Positive growth
        } else {
            $indicatorColor = "red";   // Negative growth
        }

        return response()->json([
            "message" => "Success",
            "data" => [
                "current_month_amount" => number_format($currentMonthDP, 0, ',', '.'),
                "comparison_rate" => number_format($comparisonRate, 1) . "%",
                "color" => $indicatorColor
            ]
        ]);
    }

    public function totalByStatus (Request $request) {
        $year = $request->year;
        $month = $request->month;

        // Validate input
        if (!is_numeric($year) || !is_numeric($month) || $month < 1 || $month > 12) {
            return response()->json([
                "message" => "Invalid input",
                "data" => null
            ], 400);
        }

        // Get last month and year
        $lastMonth = ($month == 1) ? 12 : $month - 1;
        $lastYear = ($month == 1) ? $year - 1 : $year;

        // Fetch DP amounts grouped by status for current month
        $currentMonthData = DB::connection('crm')->select("
            SELECT latest_status, SUM(dp_amount_total) as total
            FROM trx_down_payments
            WHERE YEAR(created_at) = ? AND MONTH(created_at) = ?
            GROUP BY latest_status", [$year, $month]
        );

        // Fetch DP amounts grouped by status for last month
        $lastMonthData = DB::connection('crm')->select("
            SELECT latest_status, SUM(dp_amount_total) as total
            FROM trx_down_payments
            WHERE YEAR(created_at) = ? AND MONTH(created_at) = ?
            GROUP BY latest_status", [$lastYear, $lastMonth]
        );

        // Convert results to associative arrays for easy comparison
        $currentMonthAmounts = [];
        foreach ($currentMonthData as $row) {
            $currentMonthAmounts[$row->latest_status] = $row->total ?? 0;
        }

        $lastMonthAmounts = [];
        foreach ($lastMonthData as $row) {
            $lastMonthAmounts[$row->latest_status] = $row->total ?? 0;
        }

        // List of statuses to track
        $statuses = ["DP Request", "Waiting Cash In", "Already Cash In"];

        // Prepare final response data
        $result = [];
        foreach ($statuses as $status) {
            $currentAmount = $currentMonthAmounts[$status] ?? 0;
            $lastAmount = $lastMonthAmounts[$status] ?? 0;

            // Calculate percentage change
            if ($lastAmount > 0) {
                $comparisonRate = (($currentAmount - $lastAmount) / $lastAmount) * 100;
            } else {
                $comparisonRate = $currentAmount > 0 ? 100 : 0;
            }

            // Determine the indicator color
            if ($currentAmount == $lastAmount) {
                $indicatorColor = "grey";  // No movement
            } elseif ($comparisonRate > 0) {
                $indicatorColor = "green"; // Positive growth
            } else {
                $indicatorColor = "red";   // Negative growth
            }

            $result[] = [
                "status" => $status,
                "amount" => number_format($currentAmount, 0, ',', '.'),
                "comparison_rate" => number_format($comparisonRate, 1) . "%",
                "color" => $indicatorColor
            ];
        }

        return response()->json([
            "message" => "Success",
            "data" => $result
        ]);
    }

    public function totalPercentageByStatus(Request $request)
    {
        $year = $request->year;
        $month = $request->month;

        // Validate input
        if (!is_numeric($year) || !is_numeric($month) || $month < 1 || $month > 12) {
            return response()->json([
                "message" => "Invalid input",
                "data" => []
            ], 400);
        }

        // Step 1: Get total count of DP transactions
        $queryTotalDP = "
            SELECT COUNT(*) as total
            FROM trx_down_payments
            WHERE YEAR(created_at) = ? AND MONTH(created_at) = ?
        ";

        $totalDPResult = DB::connection('crm')->select($queryTotalDP, [$year, $month]);
        $totalDP = $totalDPResult[0]->total ?? 0;

        // Step 2: Get total count of each DP status
        $queryTotalByStatus = "
            SELECT latest_status, COUNT(*) as total
            FROM trx_down_payments
            WHERE YEAR(created_at) = ? AND MONTH(created_at) = ?
            GROUP BY latest_status
        ";

        $totalByStatus = DB::connection('crm')->select($queryTotalByStatus, [$year, $month]);

        // Define all possible statuses
        $statuses = [
            "DP Request" => 0,
            "Waiting Cash In" => 0,
            "Already Cash In" => 0
        ];

        // Update status counts based on database results
        foreach ($totalByStatus as $item) {
            $statuses[$item->latest_status] = $item->total;
        }

        // Step 3: Calculate percentage and format response
        $percentageByStatus = [];
        foreach ($statuses as $status => $count) {
            $percentage = $totalDP > 0 ? ($count / $totalDP) * 100 : 0;
            $percentageByStatus[] = [
                "latest_status" => $status,
                "count" => $count,
                "percentage" => number_format($percentage, 1) . "%"
            ];
        }

        return response()->json([
            "message" => "Success",
            "data" => $percentageByStatus
        ]);
    }

    public function updateStatusDP (Request $request, $id) {
        $dpRequest = DownPayment::with("quote.employee","customer","product.quoteProduct")->find($id);
        $purchaseAgreement = PurchaseAgreement::with("products")->where("quote_id",$dpRequest->quote_id)->first();
        $agreementNumber = $purchaseAgreement ? $purchaseAgreement->agreement_number : "";
        $termPayment = $purchaseAgreement ? $purchaseAgreement->term_of_payment : "";
        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', true);

        $domPdf = new Dompdf($options);

        if (!$dpRequest) {
            return response()->json([
                "message" => "DP Request not found"
            ], 404);
        }

        if ($dpRequest->latest_status == "DP Request") {
            $dpRequest->latest_status = "Waiting Cash In";

            // generate file pdf
            $proformInvoiceHTML = '
                <!DOCTYPE html>
                <html>
                '.$this->getHeadDocument("Proforma Invoice - ".str_replace("/","_",$dpRequest->po_no)."").'
                <body>
                    <div class="container">
                        <table>
                            '.$this->getHeaderProformaInvoice().'
                            '.$this->getShipperInformation($dpRequest).'
                            '.$this->getDocumentInfo($agreementNumber, $dpRequest, $termPayment).'
                            '.$this->getItemInformation($dpRequest,$dpRequest->product->slice(0,5)).'
                            '.$this->getInvoiceSummary($dpRequest, $purchaseAgreement).'
                        </table>
                        '.$this->getDocumentFooter($dpRequest,1,$this->countExtraPages(count($dpRequest->product), 5)).'
                    </div>
                    '. $this->generateNextPageHTML($dpRequest,$agreementNumber,$termPayment, $purchaseAgreement) .'
                </body>
                </html>
            ';

            // dd($proformInvoiceHTML);

            $filename = str_replace("/","_",$dpRequest->po_no) . ".pdf";
            $folder_path = app()->basePath("public/uploads/dp_request/proforma_invoice/");
            if (!is_dir($folder_path)) {
                mkdir($folder_path, 0777, true);
            }
            $path = $folder_path."/".$filename;
            $domPdf->loadHtml($proformInvoiceHTML);
            $domPdf->setPaper("a4", 'portrait');
            $domPdf->render();
            $pdfOutput = $domPdf->output();

            $domPdf->render();
            $pdfOutput = $domPdf->output();

            file_put_contents($path, $pdfOutput);

            $filesize = filesize($path);


            // sending email
            $bodyMail = "
                <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                    <strong><p>Dear ".$dpRequest->quote->employee->full_name.",</p></strong>
                    <p>Your Down Payment (DP) request has been successfully confirmed. Please find the Proforma Invoice attached, which is ready for download.</p>
                    <div style='padding: 14px; border: 1px solid #ccc; border-radius: 8px;'>
                        <table role='presentation' width='100%' cellspacing='0' cellpadding='0'>
                            <tr>
                                <td align='center'>
                                    <a href='" . env('API2') . "/dp-request/attachment/".$dpRequest->id."?type=proforma-invoice" ."' target='_blank'
                                    style='display: inline-block; padding: 12px 24px; font-size: 16px; color: white;
                                            background-color: #FB7B70; border-radius: 5px; text-decoration: none;
                                            text-align: center; font-weight: bold;'>
                                        Download File
                                    </a>
                                </td>
                            </tr>
                        </table>
                    </div>
                    <!-- Footer -->
                    <p style='margin-top: 20px;'>To proceed, kindly continue to the next step by confirming the <span style='text-decoration: underline; font-weight: bold; color: #FB7B70;'>Waiting for Cash In</span> status to receive the Advance Invoice. Thank you!</p>
                    <p>Best regards,
                    <strong>
                        <br>Dikantor Team<br>PT Triatra Sinergia Pratama</p>
                    </strong>
                </div>
            ";

            $currentDateTime = date('Y-m-d H:i:s');

            $listFinance = $this->getListEmployeeFinanceDept();
            $cc_recepient = [];

            foreach ($listFinance as $key => $value) {
                $cc_recepient[$key] = $value->office_email;
            }

            $newMail = new EmailQueue;
            $newMail->recipient_email = $dpRequest->quote->employee->office_email;
            $newMail->user_id_target = $dpRequest->quote->employee->user_id;
            $newMail->subject = "Proforma Invoice - ". $dpRequest->po_no ;
            $newMail->email_type = 'dikantor';
            $newMail->email_body_custom = $bodyMail;
            $newMail->action_from = 'Confirm DP Request';
            $newMail->cc_email = implode(";", $cc_recepient);
            $newMail->status_send = false;
            $newMail->created_by = 4358;
            $newMail->created_at = $currentDateTime;
            $newMail->updated_at = $currentDateTime;

            $newMail->save();

            $dpRequest->file_proforma_invoice = $filename;
            $dpRequest->save();

            return response()->json([
                "message" => "Success update status to Waiting Cash In",
                "file_size" => number_format($filesize / 1024, 2),
                "file_name" => $filename,
                "data" => $dpRequest
            ]);
        } else if ($dpRequest->latest_status == "Waiting Cash In") {
            // hit SAP

            // generate pdf
            $advanceInvoiceHTML = '
                <!DOCTYPE html>
                <html>
                '.$this->getHeadDocument("Advance Invoice - ".str_replace("/","_",$dpRequest->po_no)."").'
                <body>
                    <div class="container">
                        <table>
                            '.$this->getHeaderAdvanceInvoice().'
                            '.$this->getShipperInformation($dpRequest).'
                            '.$this->getDocumentInfo($agreementNumber, $dpRequest, $termPayment).'
                            '.$this->getItemInformation($dpRequest,$dpRequest->product->slice(0,5)).'
                            '.$this->getInvoiceSummary($dpRequest, $purchaseAgreement).'
                        </table>
                        '.$this->getDocumentFooter($dpRequest).'
                    </div>

                    '. $this->generateNextPageHTML($dpRequest,$agreementNumber,$termPayment, $purchaseAgreement, "advance") .'
                </body>
                </html>
            ';

            $filename = str_replace("/","_",$dpRequest->po_no) . ".pdf";
            $folder_path = app()->basePath("public/uploads/dp_request/advance_invoice/");
            if (!is_dir($folder_path)) {
                mkdir($folder_path, 0777, true);
            }
            $path = $folder_path."/".$filename;
            $domPdf->loadHtml($advanceInvoiceHTML);
            $domPdf->setPaper("a4", 'portrait');
            $domPdf->render();
            $pdfOutput = $domPdf->output();

            $domPdf->render();
            $pdfOutput = $domPdf->output();

            file_put_contents($path, $pdfOutput);

            $filesize = filesize($path);

            // sending email
            $bodyMail = "
                <div style='margin: 20px; font-family: Arial, sans-serif; color: #333; max-width: 600px;'>
                    <strong><p>Dear ".$dpRequest->quote->employee->full_name.",</p></strong>
                    <p>Your DP-Waiting Cash In has been successfully confirmed. Please find the Advance Invoice attached, which is ready for download</p>
                    <div style='padding: 14px; border: 1px solid #ccc; border-radius: 8px;'>
                        <table role='presentation' width='100%' cellspacing='0' cellpadding='0'>
                            <tr>
                                <td align='center'>
                                     <a href='" . env('API2') . "/dp-request/attachment/".$dpRequest->id."?type=advance-invoice" ."' target='_blank'
                                    style='display: inline-block; padding: 12px 24px; font-size: 16px; color: white;
                                            background-color: #FB7B70; border-radius: 5px; text-decoration: none;
                                            text-align: center; font-weight: bold;'>
                                        Download File
                                    </a>
                                </td>
                            </tr>
                        </table>
                    </div>
                    <!-- Footer -->
                    <p style='margin-top: 20px;'>To proceed, kindly continue to the next step by confirming the <span style='text-decoration: underline; font-weight: bold; color: #FB7B70;'>Waiting for Cash In</span> status to receive the Advance Invoice. Thank you!</p>
                    <p>Best regards,
                    <strong>
                        <br>Dikantor Team<br>PT Triatra Sinergia Pratama</p>
                    </strong>
                </div>
            ";

            $currentDateTime = date('Y-m-d H:i:s');

            $listFinance = $this->getListEmployeeFinanceDept();
            $cc_recepient = [];

            foreach ($listFinance as $key => $value) {
                $cc_recepient[$key] = $value->office_email;
            }

            $newMail = new EmailQueue;
            $newMail->recipient_email = $dpRequest->quote->employee->office_email;
            $newMail->user_id_target = $dpRequest->quote->employee->user_id;
            $newMail->subject = "Advance Invoice - ". $dpRequest->po_no ;
            $newMail->email_type = 'dikantor';
            $newMail->email_body_custom = $bodyMail;
            $newMail->action_from = 'Already Cash In';
            $newMail->cc_email = implode(";", $cc_recepient);
            $newMail->status_send = false;
            $newMail->created_by = 4358;
            $newMail->created_at = $currentDateTime;
            $newMail->updated_at = $currentDateTime;

            $newMail->save();

            $dpRequest->file_advance_invoice = $filename;
            $dpRequest->latest_status = "Already Cash In";
            $dpRequest->save();

            return response()->json([
                "message" => "Success update status to Already Cash In",
                "file_size" => number_format($filesize / 1024, 2),
                "file_name" => $filename,
                "data" => $dpRequest
            ]);
        }

        return response()->json([
            "message" => "No Condition Match",
        ],404);
    }

    public function getAttachment (Request $request, $id) {
        $dpRequest = DownPayment::find($id);
        $type = $request->type;
        if (!$dpRequest) {
            return response()->json([
                "message" => "Data not found",
            ],404);
        }

        if ($type == "proforma-invoice") {
            $path = app()->basePath("public/uploads/dp_request/proforma_invoice/" . $dpRequest->file_proforma_invoice);
            $file = file_get_contents($path);
            $type = mime_content_type($path);
            return response($file)->header('Content-Type', $type);
        } else if ($type == "advance-invoice") {
            $path = app()->basePath("public/uploads/dp_request/advance_invoice/" . $dpRequest->file_advance_invoice);
            $file = file_get_contents($path);
            $type = mime_content_type($path);
            return response($file)->header('Content-Type', $type);
        }

        return response()->json([
            "message" => "No Condition Match",
            "data" => null
        ],404);
    }
}
