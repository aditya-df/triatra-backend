<?php

/** @var \Laravel\Lumen\Routing\Router $router */

/*
|--------------------------------------------------------------------------
| Application Routes
|--------------------------------------------------------------------------
|
| Here is where you can register all of the routes for an application.
| It is a breeze. Simply tell Lumen the URIs it should respond to
| and give it the Closure to call when that URI is requested.
|
*/
$router->group(['prefix' => 'api2'], function () use ($router) {
    $router->get('/', function () use ($router) {
        return $router->app->version();
    });

    //test-email
    $router->post('/send-email-website', 'MailController@sendEmailForWebTriatra');

    // PJB Endpoint
    $router->post('/purchase-agreement/crm', 'crm\PurchaseAgreementController@insertFromCrm');
    $router->put('/purchase-agreement/request/{id}', 'crm\PurchaseAgreementController@requestPurchaseAgreement');
    $router->get('/purchase-agreement/dashboard', 'crm\PurchaseAgreementController@purchaseAgreement');
    $router->get("/purchase-agreement", 'crm\PurchaseAgreementController@purchaseAgreementList');
    $router->get("/purchase-agreement/{id}", 'crm\PurchaseAgreementController@purchaseAgreementDetail');
    $router->put("/purchase-agreement/edit/{id}", 'crm\PurchaseAgreementController@editPurchaseAgreement');
    $router->get('/purchase-agreement/attachment/download/{id}', 'crm\PurchaseAgreementController@getAttachment');
    $router->post("/purchase-agreement/attachment/upload/{id}", 'crm\PurchaseAgreementController@uploadAttachment');
    $router->get("purchase-agreement/attachment/preview/{id}", 'crm\PurchaseAgreementController@previewAttachment');
    $router->get('/purchase-agreement/system-config/seller', 'crm\PurchaseAgreementController@getSeller');
    $router->post('/purchase-agreement/approve', 'crm\PurchaseAgreementController@AcceptApproval');
    $router->post('/purchase-agreement/reject', 'crm\PurchaseAgreementController@RejectApproval');
    $router->get('/purchase-agreement/approval/approval-monitoring', 'crm\PurchaseAgreementController@approvalMonitoring');
    $router->get('/purchase-agreement/approval/list-approval-monitoring', 'crm\PurchaseAgreementController@listApprovalMonitoring');
    $router->get('/purchase-agreement/approval/list-need-approval', 'crm\PurchaseAgreementController@listNeedApproval');
    $router->get('/purchase-agreement/approval/approval-summary', 'crm\PurchaseAgreementController@approvalSummary');
    $router->get('/purchase-agreement/approval/list-approver/{id}', 'crm\PurchaseAgreementController@getApproverList');
    $router->get("/purchase-agreement/pdf/generate-pdf/{id}", 'crm\PurchaseAgreementController@generatePdf');
    $router->put("/purchase-agreement/status/update/{id}", 'crm\PurchaseAgreementController@updateStatus');
    $router->get("/purchase-agreement/list-addendum/{id}", 'crm\PurchaseAgreementController@getListOfAddendum');

    //PJB / Addendum System Config
    $router->get("/purchase-agreement/system-config/terms-conditions", 'crm\PurchaseAgreementController@getTermsConditions');
    $router->get("purchase-agreement/system-config/get-file-size/{id}", 'crm\PurchaseAgreementController@getFileSize');
    $router->get("purchase-agreement/system-config/get-holiday", 'crm\PurchaseAgreementController@getHoliday');
    $router->get("purchase-agreement/system-config/get-warranty", 'crm\PurchaseAgreementController@getWarranty');
    $router->get("purchase-agreement/count/bc/all", 'crm\PurchaseAgreementController@countPurchaseAgreementAndAddendumList');
    $router->get("purchase-agreement/count/approval-monitoring/all", 'crm\PurchaseAgreementController@countAllApprovalMonitoring');
    $router->get("purchase-agreement/count/list-need-approval/all", 'crm\PurchaseAgreementController@countListNeedApproval');

    $router->get("crm/purchase-agreement/getdatapjbexcel", 'crm\PurchaseAgreementController@getDataPJBExcel');
    $router->get("crm/purchase-agreement/getsubmitterpjb", 'crm\PurchaseAgreementController@getSubmitterPJB');

    $router->get("crm/purchase-agreement/getallproducts", 'crm\PurchaseAgreementController@getAllProducts');
    $router->get("crm/purchase-agreement/getallcompanies", 'crm\PurchaseAgreementController@getAllCompany');


    //PJB Addendum
    $router->get('/addendum', 'crm\AddendumController@addendumList');
    $router->get('/addendum/{id}', 'crm\AddendumController@addendumDetail');
    $router->put('/addendum/request/{id}', 'crm\AddendumController@requestAddendum');
    $router->put('/addendum/edit/{id}', 'crm\AddendumController@editAddendum');
    $router->get('/addendum/approval/approval-monitoring', 'crm\AddendumController@approvalMonitoringSummary');
    $router->get('/addendum/approval/dashboard', 'crm\AddendumController@DashboardAddendum');
    $router->get('/addendum/approval/approval-summary', 'crm\AddendumController@approvalSummary');
    $router->get('/addendum/approval/list-approval-monitoring', 'crm\AddendumController@listApprovalMonitoring');
    $router->get('/addendum/approval/list-need-approval', 'crm\AddendumController@listNeedApproval');
    $router->get('/addendum/attachment/download/{id}', 'crm\AddendumController@getAttachment');
    $router->post("/addendum/attachment/upload/{id}", 'crm\AddendumController@uploadAttachment');
    $router->get("/addendum/attachment/preview/{id}", 'crm\AddendumController@previewAttachment');
    $router->put("/addendum/status/update/{id}", 'crm\AddendumController@updateStatus');
    $router->get("/addendum/check/status/{id}", 'crm\AddendumController@checkStatusAddendum');
    $router->get("/addendum/approval/list-approver/{id}", 'crm\AddendumController@getApproverList');

    // DP Request
    $router->group(['prefix' => 'dp-request'], function () use ($router) {
        $router->post('/create', 'crm\DPRequestController@storeFromCRM');
        $router->get('/list', 'crm\DPRequestController@listDPRequest');
        $router->get('/{id}', 'crm\DPRequestController@detailDPRequest');
        $router->put('/update/{id}', 'crm\DPRequestController@updateStatusDP');
        $router->get("/attachment/{id}", 'crm\DPRequestController@getAttachment');
        $router->group(['prefix' => 'dashboard'], function () use ($router) {
            $router->get('/monthly-overview', 'crm\DPRequestController@monthlyOverviewDP');
            $router->get('/total-by-status', 'crm\DPRequestController@totalByStatus');
            $router->get('/total-percentage-by-status', 'crm\DPRequestController@totalPercentageByStatus');
        });
    });

    // VHS - mobile
    $router->post('/vhs/index-mobile', 'VendorHeldStocksController@getTotalTransaction');
    $router->post('/vhs/get-recent-wr', 'VendorHeldStocksController@getRecentWR');
    $router->post('/vhs/customer', 'VendorHeldStocksController@getCustomers');
    $router->post('/vhs/create-wr', 'VendorHeldStocksController@createWR');
    $router->post('/vhs/detail-wr/{id}', 'VendorHeldStocksController@getWRDetailById');

    // VHS - desktop

    // Test BAPI //
    $router->post("/testbapi", 'TestBapiSapsController@create');
    //////////////
    // Billing Management
    $router->post('/vhs/billing-management/index', [
        'middleware' => 'access:BILLING MANAGEMENT - INDEX',
        'uses' => 'VendorHeldStocksController@billingManagementIndex',
    ]);
    $router->put('/vhs/outstanding-release/detail/edit/{id}', [
        'middleware' => 'access:BILLING MANAGEMENT - UPDATE',
        'uses' => 'VendorHeldStocksController@editWRDetail',
    ]);
    $router->delete('/vhs/outstanding-release/detail/delete/{id}', [
        'middleware' => 'access:BILLING MANAGEMENT - DELETE',
        'uses' => 'VendorHeldStocksController@deleteWRDetail',
    ]);
    $router->post('/vhs/outstanding-release/employees', [
        'middleware' => 'access:BILLING MANAGEMENT - UPDATE',
        'uses' => 'VendorHeldStocksController@getEmployees',
    ]);
    $router->get('/vhs/outstanding-release/employee/{nrp}', [
        'middleware' => 'access:BILLING MANAGEMENT - UPDATE',
        'uses' => 'VendorHeldStocksController@getEmployeeByNRP',
    ]);
    $router->get('/vhs/outstanding-release/release-data/{id}', [
        'middleware' => 'access:BILLING MANAGEMENT - UPDATE',
        'uses' => 'VendorHeldStocksController@getReleaseData',
    ]);
    $router->post('/vhs/outstanding-release/release/{id}', [
        'middleware' => 'access:BILLING MANAGEMENT - UPDATE',
        'uses' => 'VendorHeldStocksController@release',
    ]);
    $router->post('/vhs/outstanding-release/bulk-release', [
        'middleware' => 'access:BILLING MANAGEMENT - UPDATE',
        'uses' => 'VendorHeldStocksController@bulkRelease',
    ]);
    $router->get('/vhs/outstanding-release/release-step/{id}', [
        'middleware' => 'access:BILLING MANAGEMENT - UPDATE',
        'uses' => 'VendorHeldStocksController@getCurrentReleaseStep',
    ]);
    $router->post('/vhs/outstanding-release/upload-attachment/{id}', [
        'middleware' => 'access:BILLING MANAGEMENT - UPLOAD',
        'uses' => 'VendorHeldStocksController@uploadAttachment',
    ]);
    $router->delete('/vhs/outstanding-release/delete-attachment/{id}', [
        'middleware' => 'access:BILLING MANAGEMENT - DELETE',
        'uses' => 'VendorHeldStocksController@deleteAttachment',
    ]);
    $router->get('/vhs/outstanding-release/refresh/{id}', [
        'middleware' => 'access:BILLING MANAGEMENT - INDEX',
        'uses' => 'VendorHeldStocksController@refreshAvailableStatus',
    ]);
    $router->get('/vhs/unbilled/attachment/{id}', [
        'middleware' => 'access:BILLING MANAGEMENT - INDEX',
        'uses' => 'VendorHeldStocksController@getAttachment',
    ]);
    $router->get('/vhs/unbilled/attachment', [
        'middleware' => 'access:BILLING MANAGEMENT - INDEX',
        'uses' => 'VendorHeldStocksController@getAttachmentByName',
    ]);
    $router->post('/vhs/unbilled/reconsile', [
        'middleware' => 'access:BILLING MANAGEMENT - UPDATE',
        'uses' => 'VendorHeldStocksController@reconsile',
    ]);
    $router->post('/vhs/reconsilled/ba-receipt', [
        'middleware' => 'access:BILLING MANAGEMENT - UPDATE',
        'uses' => 'VendorHeldStocksController@BAReceipt',
    ]);

    // Billing Monitoring
    $router->post('/vhs/billing-monitoring/index', [
        'middleware' => 'access:BILLING MONITORING - INDEX',
        'uses' => 'VendorHeldStocksController@billingMonitoringIndex',
    ]);
    $router->post('/vhs/billing-monitoring/summary', [
        'middleware' => 'access:BILLING MONITORING - INDEX',
        'uses' => 'VendorHeldStocksController@billingMonitoringSummary',
    ]);
    $router->post('/vhs/billing-monitoring/refresh-status', [
        'middleware' => 'access:BILLING MONITORING - INDEX',
        'uses' => 'VendorHeldStocksController@refreshStatus',
    ]);

    // Customer storage
    $router->post('/customer-storage/index', [
        'middleware' => 'access:CUSTOMER STORAGE - INDEX',
        'uses' => 'CustomerStoragesController@index',
    ]);
    $router->post('/customer-storage/customer', [
        'middleware' => 'access:CUSTOMER STORAGE - CREATE',
        'uses' => 'CustomerStoragesController@getCustomerByCode',
    ]);
    $router->post('/customer-storage/site', [
        'middleware' => 'access:CUSTOMER STORAGE - CREATE',
        'uses' => 'CustomerStoragesController@getSiteByName',
    ]);
    $router->post('/customer-storage/create', [
        'middleware' => 'access:CUSTOMER STORAGE - CREATE',
        'uses' => 'CustomerStoragesController@create',
    ]);
    $router->put('/customer-storage/update/{id}', [
        'middleware' => 'access:CUSTOMER STORAGE - UPDATE',
        'uses' => 'CustomerStoragesController@update',
    ]);
    $router->delete('/customer-storage/delete/{id}', [
        'middleware' => 'access:CUSTOMER STORAGE - DELETE',
        'uses' => 'CustomerStoragesController@delete',
    ]);
    $router->post('/customer-storage/export-data', [
        'middleware' => 'access:CUSTOMER STORAGE - INDEX',
        'uses' => 'CustomerStoragesController@exportData',
    ]);
    $router->get('/customer-storage/download-template', 'CustomerStoragesController@downloadTemplate', );
    $router->post('/customer-storage/import-data', [
        'middleware' => 'access:CUSTOMER STORAGE - UPLOAD',
        'uses' => 'CustomerStoragesController@uploadFile',
    ]);

    // Gross Profit Margins
    $router->post('/gp-margin/index', [
        'middleware' => 'access:GROSS PROFIT STANDARD PRICE - INDEX',
        'uses' => 'GrossProfitStandardPricesController@index',
    ]);
    $router->post('/gp-margin/transaction-type', [
        'middleware' => 'access:GROSS PROFIT STANDARD PRICE - CREATE',
        'uses' => 'GrossProfitStandardPricesController@getTransactionTypes',
    ]);
    $router->post('/gp-margin/site', [
        'middleware' => 'access:GROSS PROFIT STANDARD PRICE - CREATE',
        'uses' => 'GrossProfitStandardPricesController@getSiteByName',
    ]);
    $router->post('/gp-margin/create', [
        'middleware' => 'access:GROSS PROFIT STANDARD PRICE - CREATE',
        'uses' => 'GrossProfitStandardPricesController@create',
    ]);
    $router->put('/gp-margin/update/{id}', [
        'middleware' => 'access:GROSS PROFIT STANDARD PRICE - UPDATE',
        'uses' => 'GrossProfitStandardPricesController@update',
    ]);
    $router->delete('/gp-margin/delete/{id}', [
        'middleware' => 'access:GROSS PROFIT STANDARD PRICE - DELETE',
        'uses' => 'GrossProfitStandardPricesController@delete',
    ]);
    $router->post('/gp-margin/export-data', [
        'middleware' => 'access:GROSS PROFIT STANDARD PRICE - INDEX',
        'uses' => 'GrossProfitStandardPricesController@exportData',
    ]);
    $router->get('/gp-margin/download-template', 'GrossProfitStandardPricesController@downloadTemplate', );
    $router->post('/gp-margin/import-data', [
        'middleware' => 'access:GROSS PROFIT STANDARD PRICE - UPLOAD',
        'uses' => 'GrossProfitStandardPricesController@uploadFile',
    ]);

    // PCR
    $router->get('/pcr/list-type-pcr', [
        'uses' => 'PriceCalculationRequestsController@listTypePCR',
    ]);
    $router->post('/pcr/index', [
        'uses' => 'PriceCalculationRequestsController@index',
    ]);
    $router->post('/pcr/save-approval', [
        'uses' => 'PriceCalculationRequestsController@saveApproval',
    ]);
    $router->get('/pcr/detail-approval/{id}', [
        'uses' => 'PriceCalculationRequestsController@getByIdApproval',
    ]);
    $router->get('/pcr/detail-price-calculation/{id}', [
        'uses' => 'PriceCalculationRequestsController@getByIdPriceCalculation',
    ]);
    $router->get('/pcr/product/{id}', [
        'uses' => 'PriceCalculationRequestsController@getProductById',
    ]);
    $router->get('/pcr/matrix', [
        'uses' => 'PriceCalculationRequestsController@getMatrixData',
    ]);
    $router->post('/pcr/submit-product/{id}', [
        'middleware' => [
            'access:PRICE CALCULATION GENERAL OVERHAUL - UPDATE',
            'access:PRICE CALCULATION JOB ORDER - UPDATE',
            'access:PRICE CALCULATION ORDINARY - UPDATE'
        ],
        'uses' => 'PriceCalculationRequestsController@submitPCRProduct',
    ]);
    $router->post('/pcr/upload-attachment/{id}', [
        'middleware' => [
            'access:PRICE CALCULATION GENERAL OVERHAUL - UPDATE',
            'access:PRICE CALCULATION JOB ORDER - UPDATE',
            'access:PRICE CALCULATION ORDINARY - UPDATE'
        ],
        'uses' => 'PriceCalculationRequestsController@uploadAttachment',
    ]);
    $router->post('/pcr/delete-attachment/{id}', [
        'middleware' => [
            'access:PRICE CALCULATION GENERAL OVERHAUL - UPDATE',
            'access:PRICE CALCULATION JOB ORDER - UPDATE',
            'access:PRICE CALCULATION ORDINARY - UPDATE'
        ],
        'uses' => 'PriceCalculationRequestsController@deleteAttachment',
    ]);
    $router->post('/pcr/attachment/{id}', [
        'uses' => 'PriceCalculationRequestsController@getAttachment',
    ]);
    $router->get('/pcr/attachment/{attachment}', [
        'uses' => 'PriceCalculationRequestsController@getAttachmentExternal',
    ]);
    $router->patch('/pcr/save-draft/{id}', [
        'middleware' => [
            'access:PRICE CALCULATION GENERAL OVERHAUL - UPDATE',
            'access:PRICE CALCULATION JOB ORDER - UPDATE',
            'access:PRICE CALCULATION ORDINARY - UPDATE'
        ],
        'uses' => 'PriceCalculationRequestsController@savePCR',
    ]);
    $router->post('/pcr/submit/{id}', [
        'middleware' => [
            'access:PRICE CALCULATION GENERAL OVERHAUL - UPDATE',
            'access:PRICE CALCULATION JOB ORDER - UPDATE',
            'access:PRICE CALCULATION ORDINARY - UPDATE'
        ],
        'uses' => 'PriceCalculationRequestsController@submitPCR',
    ]);
    $router->post('/pcr/export-data', [
        'uses' => 'PriceCalculationRequestsController@exportData',
    ]);


    // Contract - Contract Part and Service
    $router->post('/contracts/index', [
        'uses' => 'PriceCalculationRequestsController@getListContractTransaction',
    ]);

    $router->post('/contracts/history-contract', [
        'uses' => 'PriceCalculationRequestsController@historyContract',
    ]);

    $router->get('/contracts/detail-contract-product/{id}', [
        'uses' => 'PriceCalculationRequestsController@detailContractProduct',
    ]);

    $router->get('/contracts/list-type-transaction', [
        'uses' => 'PriceCalculationRequestsController@listCategoryTransaction',
    ]);

    $router->get('/contracts/detail-contract-service/{id}', [
        'uses' => 'PriceCalculationRequestsController@getDetailContract',
    ]);

    $router->post('/contracts/reject-approval', [
        'middleware' => [
            'access:PRICE CALCULATION GENERAL OVERHAUL - UPDATE',
            'access:PRICE CALCULATION JOB ORDER - UPDATE',
            'access:PRICE CALCULATION ORDINARY - UPDATE',
            'access:APPROVAL MONITORING - INDEX'
        ],
        'uses' => 'ApprovalsController@RejectForContract',
    ]);

    $router->post('/contracts/approve-approval', [
        'middleware' => [
            'access:PRICE CALCULATION GENERAL OVERHAUL - UPDATE',
            'access:PRICE CALCULATION JOB ORDER - UPDATE',
            'access:PRICE CALCULATION ORDINARY - UPDATE',
            'access:APPROVAL MONITORING - INDEX'
        ],
        'uses' => 'ApprovalsController@AcceptApprovalForContracts',
    ]);

    // Contract - Monitoring
    $router->post('/contracts/index-contract-monitoring', [
        'uses' => 'PriceCalculationRequestsController@contractMonitoring',
    ]);

    $router->post('/contracts/export-data', [
        'uses' => 'PriceCalculationRequestsController@exportDataContract',
    ]);

    $router->patch('/contracts/save-draft/{id}', [
        'uses' => 'PriceCalculationRequestsController@saveContracts',
    ]);

    $router->get('/contracts/detail-contract-monitoring/{id}', [
        'uses' => 'PriceCalculationRequestsController@getDetailMonitoring',
    ]);

    $router->post('/contracts/submit/{id}', [
        'middleware' => [
            'access:PRICE CALCULATION GENERAL OVERHAUL - UPDATE',
            'access:PRICE CALCULATION JOB ORDER - UPDATE',
            'access:PRICE CALCULATION ORDINARY - UPDATE'
        ],
        'uses' => 'PriceCalculationRequestsController@submitContracts',
    ]);

    // SPK
    $router->get('/spk/list-type-spk', [
        'uses' => 'WorkOrderLettersController@listTypeSPK',
    ]);
    $router->post('/spk/index', [
        'uses' => 'WorkOrderLettersController@index',
    ]);
    $router->post('/spk/save-approval', [
        'uses' => 'WorkOrderLettersController@saveApproval',
    ]);
    $router->get('/spk/{id}', [
        'uses' => 'WorkOrderLettersController@getById',
    ]);
    $router->get('/spk/product/{id}', [
        'uses' => 'WorkOrderLettersController@getProductById',
    ]);
    $router->post('/spk/export-data', [
        'uses' => 'WorkOrderLettersController@exportData',
    ]);

    //not yet used
    $router->post('/operationsuggestions', 'OperationSuggestionsController@index');
    $router->get('/billinglists', 'BillingListsController@index');
    $router->get('/ordernumberdatas', 'OrderNumbersController@index');
    $router->get('/timesheetapprovals', 'TimesheetsController@approval');
    //not yet used

    $router->post('/pricelists', 'PriceListsController@index'); //for get price list from sap
    $router->post('/costprices', 'CostPricesController@index'); //for get map from sap
    $router->post('/serviceorders/create', 'ServiceOrdersController@create'); //for create sro
    $router->post('/serviceorders/teco', 'ServiceOrdersController@teco'); //for teco sro
    $router->post('/salesorders', 'SalesOrdersController@index'); //to create so


    $router->get('/landing', 'LandingsController@index');
    $router->get('/images/{filename}', 'LandingsController@getImage');
    $router->get('/image-hm/{filename}', 'LandingsController@getImageHm');
    $router->get('/pdf-periodical/{filename}', 'LandingsController@getImagePeriodical');
    $router->get('/etr-technical/{filename}', 'LandingsController@getPdfTechnicalDesicion');

    // Start presence code api
    $router->post('/presence-code/tableAll', [
        'middleware' => 'access:PRESENCE CODES - INDEX',
        'uses' => 'PresenceCodesController@showAllTable',
    ]);
    $router->post('/presence-code/create', [
        'middleware' => 'access:PRESENCE CODES - CREATE',
        'uses' => 'PresenceCodesController@createCode',
    ]);
    $router->get('/presence-code/detail/{id}', 'PresenceCodesController@findOne');
    $router->delete('/presence-code/delete/{id}', 'PresenceCodesController@deleteCode');

    // End presence code api

    // Start empolyee time card api
    $router->post('/time-cards/tableAll', 'PresencesController@showAllTable');
    $router->post('/time-cards/show', [
        'middleware' => 'access:EMPLOYEE TIME CARDS - INDEX',
        'uses' => 'PresencesController@timeCard',
    ]);
    $router->post('/time-cards/presence', [ //realtime (desktop & mobile)
        'middleware' => 'access:EMPLOYEE TIME CARDS - CREATE',
        'uses' => 'PresencesController@checkLog',
    ]);
    $router->post('/time-cards/mobile-presence', [ //qr code (mobile)
        'middleware' => 'access:EMPLOYEE TIME CARDS - CREATE',
        'uses' => 'PresencesController@mobileCheckLog',
    ]);
    $router->post('/time-cards/backdate', [
        'middleware' => 'access:EMPLOYEE TIME CARDS - CREATE',
        'uses' => 'PresencesController@backdateValidation',
    ]);
    $router->post('/time-cards/check-date', [
        'middleware' => 'access:EMPLOYEE TIME CARDS - CREATE',
        'uses' => 'PresencesController@checkLogDate',
    ]);
    $router->post('/time-cards/validate-spv', [
        'middleware' => 'access:EMPLOYEE TIME CARDS - VALIDATE',
        'uses' => 'PresencesController@pendingToSPV',
    ]);

    $router->post('/time-cards/check-location-presence', [
        'middleware' => 'access:EMPLOYEE TIME CARDS - INDEX',
        'uses' => 'PresencesController@checkLocationPresence',
    ]);

    $router->post('/time-cards/save_to_webster', [
        'middleware' => 'access:EMPLOYEE TIME CARDS - CREATE',
        'uses' => 'PresencesController@save_to_webster',
    ]);

    // End empolyee time card api

    // Start presence backdate permit
    $router->post('/presence-backdate-permit/table-all', [
        'middleware' => 'access:PRESENCE BACKDATE PERMIT - INDEX',
        'uses' => 'BackdatesController@showAllTable',
    ]);
    $router->post('/presence-backdate-permit/create-batch', [
        'middleware' => 'access:PRESENCE BACKDATE PERMIT - CREATE',
        'uses' => 'BackdatesController@createBackdate',
    ]);
    $router->get('/presence-backdate-permit/detail/{id}', [
        'middleware' => 'access:PRESENCE BACKDATE PERMIT - UPDATE',
        'uses' => 'BackdatesController@findOne',
    ]);
    $router->post('/presence-backdate-permit/update', [
        'middleware' => 'access:PRESENCE BACKDATE PERMIT - UPDATE',
        'uses' => 'BackdatesController@updateBackdate',
    ]);
    $router->delete('/presence-backdate-permit/delete/{id}', [
        'middleware' => 'access:PRESENCE BACKDATE PERMIT - DELETE',
        'uses' => 'BackdatesController@deleteBackdate',
    ]);
    $router->get('/presence-backdate-permit/download-template/{nrpx}', 'BackdatesController@downloadTemplate');
    $router->post('/presence-backdate-permit/export-data', [
        'middleware' => 'access:PRESENCE BACKDATE PERMIT - INDEX',
        'uses' => 'BackdatesController@exportData',
    ]);
    $router->post('/presence-backdate-permit/import-data', [
        'middleware' => 'access:PRESENCE BACKDATE PERMIT - UPLOAD',
        'uses' => 'BackdatesController@uploadFile',
    ]);
    // End presence backdate permit

    // Start employee worktime
    $router->post('/employee-worktime/table-all', [
        'middleware' => 'access:EMPLOYEE WORK TIME - INDEX',
        'uses' => 'EmployeeWorktimesController@showAllTable',
    ]);
    $router->post('/employee-worktime/create-batch', [
        'middleware' => 'access:EMPLOYEE WORK TIME - CREATE',
        'uses' => 'EmployeeWorktimesController@createWorkTime',
    ]);
    $router->get('/employee-worktime/detail/{id}', [
        'middleware' => 'access:EMPLOYEE WORK TIME - UPDATE',
        'uses' => 'EmployeeWorktimesController@findOne',
    ]);
    $router->post('/employee-worktime/update', [
        'middleware' => 'access:EMPLOYEE WORK TIME - UPDATE',
        'uses' => 'EmployeeWorktimesController@updateWorkTime',
    ]);
    $router->delete('/employee-worktime/delete/{id}', [
        'middleware' => 'access:EMPLOYEE WORK TIME - DELETE',
        'uses' => 'EmployeeWorktimesController@deleteWorkTime',
    ]);
    $router->get('/employee-worktime/download-template/{nrpx}', 'EmployeeWorktimesController@downloadTemplate');
    $router->post('/employee-worktime/export-data', [
        'middleware' => 'access:EMPLOYEE WORK TIME - INDEX',
        'uses' => 'EmployeeWorktimesController@exportData',
    ]);
    $router->post('/employee-worktime/import-data', [
        'middleware' => 'access:EMPLOYEE WORK TIME - UPLOAD',
        'uses' => 'EmployeeWorktimesController@uploadFile',
    ]);

    $router->post('/employee-worktime/data-month', [
        'middleware' => 'access:EMPLOYEE TIME CARDS - INDEX',
        'uses' => 'EmployeeWorktimesController@dataEmpWrtMonth',
    ]);

    $router->get('/approval/latest-approval', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX',
        'uses' => 'ApprovalsController@latestApproval',
    ]);

    // $router->post('/employee-worktime/data-month', 'EmployeeWorktimesController@dataEmpWrtMonth');
    // End employee worktime

    // Start approval
    $router->get('/approval/outstanding/{month}/{year}', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX',
        'uses' => 'ApprovalsController@countTotalAllApproval',
    ]);
    $router->post('/approval/presence-approval', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX',
        'uses' => 'ApprovalsController@showAllTablePresence',
    ]);

    $router->get('/approval/detail-presence-approval/{id}', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX',
        'uses' => 'ApprovalsController@detailApprovalPresence',
    ]);
    $router->post('/approval/approve', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX',
        'uses' => 'ApprovalsController@AcceptApproval',
    ]);
    $router->post('/approval/workflow-process', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX',
        'uses' => 'ApprovalsController@WorkflowProcess',
    ]);
    $router->post('/approval/reject', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX',
        'uses' => 'ApprovalsController@RejectApproval',
    ]);

    $router->post('/approval/espb-approval', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX',
        'uses' => 'ApprovalsController@showAllTableESpb',
    ]);

    $router->post('/approval/recent-approval', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX',
        'uses' => 'ApprovalsController@showRecentTable',
    ]);

    $router->post('/approval/mtc-technical-approval', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX',
        'uses' => 'ApprovalsController@showAllTableMtcTechical',
    ]);

    $router->post('/approval/mtc-technical-approval-detail', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX',
        'uses' => 'ApprovalsController@showDetailMtcTechical',
    ]);

    $router->get('/approval/latest-approval', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX',
        'uses' => 'ApprovalsController@latestApproval',
    ]);

    $router->get('/approval/list-pending-ordno', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX',
        'uses' => 'ApprovalsController@listPendingOrderNumber',
    ]);

    $router->post('/approval/list-pending-approval-mtc', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX',
        'uses' => 'ApprovalsController@listPendingApvMtc',
    ]);

    $router->post('/approval/list-summary-approval-mtc', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX',
        'uses' => 'ApprovalsController@listSummaryApprovalMtc',
    ]);

    $router->post('/approval/list-summary-activity-mtc', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX',
        'uses' => 'ApprovalsController@listSummaryActivityMtc',
    ]);

    $router->post('/approval/approve-mtc-technical', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX',
        'uses' => 'ApprovalsController@approveMtcTechnical',
    ]);

    $router->post('/approval/reject-mtc-technical', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX',
        'uses' => 'ApprovalsController@rejectMtcTechnical',
    ]);

    $router->post('/approval/cancel-mtc-technical', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX',
        'uses' => 'ApprovalsController@cancelMtcTechnical',
    ]);

    $router->post('/approval/reject-cancel-mtc-technical', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX',
        'uses' => 'ApprovalsController@rejectCancelMtcTechnical',
    ]);

    $router->post('/approval/list-pending-approval-sales-price', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX',
        'uses' => 'ApprovalsController@listPendingApvSalesPrice',
    ]);

    $router->post('/approval/approve-sales-price', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX',
        'uses' => 'ApprovalsController@approveSalesPrice',
    ]);

    $router->post('/approval/reject-sales-price', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX',
        'uses' => 'ApprovalsController@rejectSalesPrice',
    ]);



    $router->get('/approval/filter-list-mtc_tech', 'ApprovalsController@filterListMtcTech');
    $router->post('/approval/summary-mtc-tech-desktop-approvals', 'ApprovalsController@summaryMtcTechDesktopApproval');



    // $router->post('/approval/recent-approval', 'ApprovalsController@showRecentTable');
    // End approval

    // Start warranty
    $router->post('/warranty/table-all', [
        'middleware' => 'access:WARRANTY - INDEX',
        'uses' => 'customerPortal\WarrantiesController@showAllTable',
    ]);
    $router->post('/warranty/create', [
        'middleware' => 'access:WARRANTY - CREATE',
        'uses' => 'customerPortal\WarrantiesController@createWarranty',
    ]);
    $router->get('/warranty/detail/{id}', [
        'middleware' => 'access:WARRANTY - INDEX',
        'uses' => 'customerPortal\WarrantiesController@findOne',
    ]);
    $router->post('/warranty/update', [
        'middleware' => 'access:WARRANTY - UPDATE',
        'uses' => 'customerPortal\WarrantiesController@updateWarranty',
    ]);
    $router->delete('/warranty/delete/{id}', [
        'middleware' => 'access:WARRANTY - DELETE',
        'uses' => 'customerPortal\WarrantiesController@deleteWarranty',
    ]);
    $router->get('/warranty/download-template', 'customerPortal\WarrantiesController@downloadTemplate');
    $router->post('/warranty/export-data', [
        'middleware' => 'access:WARRANTY - INDEX',
        'uses' => 'customerPortal\WarrantiesController@exportData',
    ]);
    $router->post('/warranty/import-data', [
        'middleware' => 'access:WARRANTY - UPLOAD',
        'uses' => 'customerPortal\WarrantiesController@uploadFile',
    ]);
    // End warranty

    // Start UT site
    $router->post('/ut-site/table-all', [
        'middleware' => 'access:UT SITES - INDEX',
        'uses' => 'customerPortal\UTSiteController@showAllTable',
    ]);
    $router->post('/ut-site/create', [
        'middleware' => 'access:UT SITES - CREATE',
        'uses' => 'customerPortal\UTSiteController@createUTSite',
    ]);
    $router->get('/ut-site/detail/{id}', [
        'middleware' => 'access:UT SITES - INDEX',
        'uses' => 'customerPortal\UTSiteController@findOne',
    ]);
    $router->post('/ut-site/update', [
        'middleware' => 'access:UT SITES - UPDATE',
        'uses' => 'customerPortal\UTSiteController@updateUTSite',
    ]);
    $router->delete('/ut-site/delete/{id}', [
        'middleware' => 'access:UT SITES - DELETE',
        'uses' => 'customerPortal\UTSiteController@deleteUTSite',
    ]);
    $router->get('/ut-site/download-template', 'customerPortal\UTSiteController@downloadTemplate');
    $router->post('/ut-site/export-data', [
        'middleware' => 'access:UT SITES - INDEX',
        'uses' => 'customerPortal\UTSiteController@exportData',
    ]);
    $router->post('/ut-site/import-data', [
        'middleware' => 'access:UT SITES - UPLOAD',
        'uses' => 'customerPortal\UTSiteController@uploadFile',
    ]);
    // End UT site

    // Start MONITORING SERIAL NUMBER
    // $router->post('/delivery-goods/show-unit', 'customerPortal\DeliveryGoodsController@showUnit');
    $router->post('/delivery-goods/table-all', [
        'middleware' => 'access:MONITORING SERIAL NUMBER - INDEX',
        'uses' => 'customerPortal\DeliveryGoodsController@showAllTable',
    ]);
    $router->post('/delivery-goods/show-unit', [
        'middleware' => 'access:MONITORING SERIAL NUMBER - INDEX',
        'uses' => 'customerPortal\DeliveryGoodsController@showUnit',
    ]);
    $router->post('/delivery-goods/show-parts', [
        'middleware' => 'access:MONITORING SERIAL NUMBER - INDEX',
        'uses' => 'customerPortal\DeliveryGoodsController@showParts',
    ]);
    $router->post('/delivery-goods/show-reman', [
        'middleware' => 'access:MONITORING SERIAL NUMBER - INDEX',
        'uses' => 'customerPortal\DeliveryGoodsController@showReman',
    ]);
    $router->post('/delivery-goods/show-backup', [
        'middleware' => 'access:MONITORING SERIAL NUMBER - INDEX',
        'uses' => 'customerPortal\DeliveryGoodsController@showBackup',
    ]);
    $router->post('/delivery-goods/show-service', [
        'middleware' => 'access:MONITORING SERIAL NUMBER - INDEX',
        'uses' => 'customerPortal\DeliveryGoodsController@showService',
    ]);
    $router->post('/delivery-goods/input-periodical', [
        'middleware' => 'access:MONITORING SERIAL NUMBER - CREATE',
        'uses' => 'customerPortal\DeliveryGoodsController@periodicalCheckInput',
    ]);
    $router->post('/delivery-goods/input-hm', [
        'middleware' => 'access:MONITORING SERIAL NUMBER - CREATE',
        'uses' => 'customerPortal\DeliveryGoodsController@recordHM',
    ]);
    $router->get('/delivery-goods/detail/{id}', [
        'middleware' => 'access:MONITORING SERIAL NUMBER - INDEX',
        'uses' => 'customerPortal\DeliveryGoodsController@findOne',
    ]);
    $router->delete('/delivery-goods/delete/{id}', [
        'middleware' => 'access:MONITORING SERIAL NUMBER - DELETE',
        'uses' => 'customerPortal\DeliveryGoodsController@deleteUTSite',
    ]);
    $router->post('/delivery-goods/export-data', [
        'middleware' => 'access:MONITORING SERIAL NUMBER - INDEX',
        'uses' => 'customerPortal\DeliveryGoodsController@exportData',
    ]);
    $router->get('/delivery-goods/download-template', 'customerPortal\DeliveryGoodsController@downloadTemplate');
    $router->post('/delivery-goods/import-data', [
        'middleware' => 'access:MONITORING SERIAL NUMBER - UPLOAD',
        'uses' => 'customerPortal\DeliveryGoodsController@uploadFile',
    ]);
    // End UT site

    // STart ETR
    // $router->post('/etr/show-units', 'customerPortal\EmergencyTroubleReportsController@showUnits');
    $router->post('/etr/table-all', [
        'middleware' => 'access:TROUBLE REPORT - INDEX',
        'uses' => 'customerPortal\EmergencyTroubleReportsController@showAllTable',
    ]);
    $router->post('/etr/show-units', [
        'middleware' => 'access:TROUBLE REPORT - INDEX',
        'uses' => 'customerPortal\EmergencyTroubleReportsController@showUnits',
    ]);
    $router->post('/etr/show-parts', [
        'middleware' => 'access:TROUBLE REPORT - INDEX',
        'uses' => 'customerPortal\EmergencyTroubleReportsController@showParts',
    ]);
    $router->post('/etr/show-reman', [
        'middleware' => 'access:TROUBLE REPORT - INDEX',
        'uses' => 'customerPortal\EmergencyTroubleReportsController@showReman',
    ]);
    $router->post('/etr/show-backup', [
        'middleware' => 'access:TROUBLE REPORT - INDEX',
        'uses' => 'customerPortal\EmergencyTroubleReportsController@showBackup',
    ]);
    $router->post('/etr/show-service', [
        'middleware' => 'access:TROUBLE REPORT - INDEX',
        'uses' => 'customerPortal\EmergencyTroubleReportsController@showService',
    ]);
    $router->post('/etr/export-data', [
        'middleware' => 'access:TROUBLE REPORT - INDEX',
        'uses' => 'customerPortal\EmergencyTroubleReportsController@exportData',
    ]);
    $router->get('/etr/detail/{id}', [
        'middleware' => 'access:TROUBLE REPORT - INDEX',
        'uses' => 'customerPortal\EmergencyTroubleReportsController@findOne',
    ]);
    $router->post('/etr/validation', [
        'middleware' => 'access:TROUBLE REPORT - CREATE',
        'uses' => 'customerPortal\EmergencyTroubleReportsController@etrValidation',
    ]);
    $router->post('/etr/submit-resolution', [
        'middleware' => 'access:TROUBLE REPORT - CREATE',
        'uses' => 'customerPortal\EmergencyTroubleReportsController@submitResolution',
    ]);
    $router->post('/etr/update-resolution-progress', [
        'middleware' => 'access:TROUBLE REPORT - CREATE',
        'uses' => 'customerPortal\EmergencyTroubleReportsController@submitProgressResolution',
    ]);
    $router->post('/etr/submit-technical-decision', [
        'middleware' => 'access:TROUBLE REPORT - CREATE',
        'uses' => 'customerPortal\EmergencyTroubleReportsController@submitTechnicalDecision',
    ]);
    $router->post('/etr/submit-final-decision', [
        'middleware' => 'access:TROUBLE REPORT - CREATE',
        'uses' => 'customerPortal\EmergencyTroubleReportsController@submitFinalDecision',
    ]);
    $router->post('/etr/close-data', [
        'middleware' => 'access:TROUBLE REPORT - UPDATE',
        'uses' => 'customerPortal\EmergencyTroubleReportsController@closeETR',
    ]);
    $router->post('/etr/generate-new-sn', [
        'middleware' => 'access:TROUBLE REPORT - UPDATE',
        'uses' => 'customerPortal\EmergencyTroubleReportsController@genrateNewSN',
    ]);
    // End ETR

    // Start UT site
    $router->post('/sla-warranty/table-all', [
        'middleware' => 'access:SERVICE LEVEL AGREEMENT - INDEX',
        'uses' => 'customerPortal\SLAWarrantiesController@showAllTable',
    ]);
    $router->post('/sla-warranty/create', [
        'middleware' => 'access:SERVICE LEVEL AGREEMENT - CREATE',
        'uses' => 'customerPortal\SLAWarrantiesController@createSlaWarranty',
    ]);
    $router->get('/sla-warranty/detail/{id}', [
        'middleware' => 'access:SERVICE LEVEL AGREEMENT - INDEX',
        'uses' => 'customerPortal\SLAWarrantiesController@findOne',
    ]);
    $router->post('/sla-warranty/update', [
        'middleware' => 'access:SERVICE LEVEL AGREEMENT - UPDATE',
        'uses' => 'customerPortal\SLAWarrantiesController@updateSlaWarranty',
    ]);
    $router->delete('/sla-warranty/delete/{id}', [
        'middleware' => 'access:SERVICE LEVEL AGREEMENT - DELETE',
        'uses' => 'customerPortal\SLAWarrantiesController@deleteSlaWarranty',
    ]);
    $router->get('/sla-warranty/download-template', 'customerPortal\SLAWarrantiesController@downloadTemplate');
    $router->post('/sla-warranty/export-data', [
        'middleware' => 'access:SERVICE LEVEL AGREEMENT - INDEX',
        'uses' => 'customerPortal\SLAWarrantiesController@exportData',
    ]);
    $router->post('/sla-warranty/import-data', [
        'middleware' => 'access:SERVICE LEVEL AGREEMENT - UPLOAD',
        'uses' => 'customerPortal\SLAWarrantiesController@uploadFile',
    ]);
    // End UT site

    // Start Delivery Stage
    $router->post('/delivery-stage/table-all', [
        'middleware' => 'access:DELIVERY STAGES - INDEX',
        'uses' => 'DeliveryStagesController@showAllTable',
    ]);
    $router->post('/delivery-stage/create', [
        'middleware' => 'access:DELIVERY STAGES - CREATE',
        'uses' => 'DeliveryStagesController@createNew',
    ]);
    $router->get('/delivery-stage/detail/{id}', [
        'middleware' => 'access:TROUBLE REPORT - INDEX',
        'uses' => 'DeliveryStagesController@findOne',
    ]);
    $router->post('/delivery-stage/update', [
        'middleware' => 'access:DELIVERY STAGES - UPDATE',
        'uses' => 'DeliveryStagesController@updateBackdate',
    ]);
    $router->delete('/delivery-stage/delete/{id}', [
        'middleware' => 'access:DELIVERY STAGES - DELETE',
        'uses' => 'DeliveryStagesController@deleteBackdate',
    ]);
    $router->post('/delivery-stage/export-data', [
        'middleware' => 'access:DELIVERY STAGES - INDEX',
        'uses' => 'DeliveryStagesController@exportData',
    ]);
    $router->get('/delivery-stage/download-template', 'DeliveryStagesController@downloadTemplate');
    $router->post('/delivery-stage/import-data', [
        'middleware' => 'access:DELIVERY STAGES - UPLOAD',
        'uses' => 'DeliveryStagesController@uploadFile',
    ]);
    // End Delivery Stage

    // Start Fowarder
    $router->post('/forwarders/table-all', [
        'middleware' => 'access:FORWARDERS - INDEX',
        'uses' => 'FowardersController@showAllTable',
    ]);
    $router->post('/forwarders/create', [
        'middleware' => 'access:FORWARDERS - CREATE',
        'uses' => 'FowardersController@createNew',
    ]);
    $router->get('/forwarders/detail/{id}', [
        'middleware' => 'access:FORWARDERS - INDEX',
        'uses' => 'FowardersController@findOne',
    ]);
    $router->post('/forwarders/update', [
        'middleware' => 'access:FORWARDERS - UPDATE',
        'uses' => 'FowardersController@updateData',
    ]);
    $router->delete('/forwarders/delete/{id}', [
        'middleware' => 'access:FORWARDERS - DELETE',
        'uses' => 'FowardersController@deleteData',
    ]);
    $router->post('/forwarders/export-data', [
        'middleware' => 'access:FORWARDERS - INDEX',
        'uses' => 'FowardersController@exportData',
    ]);

    $router->get('/forwarders/get-fowarder-spb', 'FowardersController@get_fowarder_spb');
    $router->get('/forwarders/get-fowarder-service-spb', 'FowardersController@get_fowarder_service_spb');
    $router->get('/forwarders/get-uom-service-spb/{id}', 'FowardersController@get_uom_service_spb');

    // $router->get('/forwarders/download-template', 'DeliveryStagesController@downloadTemplate');
    // $router->post('/delivery-goods/import-data', [
    //     'middleware' => 'access:DELIVERY STAGES - UPLOAD',
    //     'uses' => 'DeliveryStagesController@uploadFile',
    // ]);
    // End Fowarder

    // Start PO GR History

    $router->post('/pogrhistories/search_po', [
        'middleware' => 'access:PURCHASE ORDER RECEIPT - INDEX',
        'uses' => 'PoGrHistorisController@search_po',
    ]);
    // $router->post('/pogrhistories/search_po', 'PoGrHistorisController@search_po');


    $router->post('/pogrhistories/gr_po', [
        'middleware' => 'access:PURCHASE ORDER RECEIPT - CREATE',
        'uses' => 'PoGrHistorisController@gr_po',
    ]);

    $router->post('/pogrhistories/gr_detail', 'PoGrHistorisController@get_detail_po');
    $router->post('/pogrhistories/get_po_to_spb', 'PoGrHistorisController@get_po_to_spb');
    $router->post('/pogrhistories/getDataEkbe', 'PoGrHistorisController@getDataEkbe');



    // End PO GR History

    // Start Spb
    $router->post('/goodsdeliveryletters/table-all', [
        'middleware' => 'access:GOODS DELIVERY LETTER - INDEX',
        'uses' => 'GoodsDeliveryLettersController@showAllTableESpb',
    ]);

    // $router->post('/goodsdeliveryletters/table-all', 'GoodsDeliveryLettersController@showAllTableESpb');

    $router->post('/goodsdeliveryletters/save_spb', [
        'middleware' => 'access:GOODS DELIVERY LETTER - CREATE',
        'uses' => 'GoodsDeliveryLettersController@save_spb',
    ]);

    $router->delete('/goodsdeliveryletters/delete/{id}', [
        'middleware' => 'access:GOODS DELIVERY LETTER - DELETE',
        'uses' => 'GoodsDeliveryLettersController@deleteData',
    ]);

    $router->post('/goodsdeliveryletters/gr_spb', [
        'middleware' => 'access:GOODS DELIVERY LETTER - CREATE',
        'uses' => 'GoodsDeliveryLettersController@gr_spb',
    ]);

    // $router->post('/goodsdeliveryletters/gr_spb', 'GoodsDeliveryLettersController@gr_spb');

    $router->get('/goodsdeliveryletters/get-detail/{id}', 'GoodsDeliveryLettersController@getDetail');
    $router->get('/goodsdeliveryletters/print-spb/{id}', 'GoodsDeliveryLettersController@printSpb');
    $router->post('/goodsdeliveryletters/search-no-spb', 'GoodsDeliveryLettersController@searchNoSpb');
    $router->get('/goodsdeliveryletters/get-list-data-spb/{id}', 'GoodsDeliveryLettersController@getListDataSpb');
    $router->post('/goodsdeliveryletters/export-data', 'GoodsDeliveryLettersController@exportData');
    $router->post('/goodsdeliveryletters/stage-update', 'GoodsDeliveryLettersController@stageUpdate');
    //  Start Spb

    // Start Work Location
    $router->get('/worklocations/get-all', 'WorkLocationsController@getAll');
    $router->get('/worklocations/get-depo', 'WorkLocationsController@getDepo');
    // End Work Location

    // Start HR Reports - Time Report
    $router->post('/hr-reports/time-report/get-report-list', [
        'middleware' => 'access:TIME REPORT - INDEX',
        'uses' => 'hrReport\TimeReportsController@getReportList',
    ]);

    $router->get('/hr-reports/time-report/get-sub-ordinate', [
        'middleware' => 'access:TIME REPORT - INDEX',
        'uses' => 'hrReport\TimeReportsController@getSubOrdinate',
    ]);

    $router->post('/hr-reports/time-report/export-data-presences', [
        'middleware' => 'access:TIME REPORT - PRESENCE REPORTS',
        'uses' => 'hrReport\TimeReportsController@exportDataPresences',
    ]);

    $router->post('/hr-reports/time-report/export-data-sunfish', [
        'middleware' => 'access:TIME REPORT - SUNFISH REPORTS',
        'uses' => 'hrReport\TimeReportsController@exportDataSunfish',
    ]);

    $router->get('/hr-reports/time-report/get-location-sunfish', [
        'middleware' => 'access:TIME REPORT - SUNFISH REPORTS',
        'uses' => 'hrReport\TimeReportsController@getLocationSunfish',
    ]);


    $router->post('/hr-reports/time-report/data-presences', 'hrReport\TimeReportsController@dataPresences');
    $router->post('/hr-reports/time-report/data-detail-presences', 'hrReport\TimeReportsController@dataDetailPresences');
    // End HR Reports - Time Report

    // Start IT Reports - Helpdesk Report
    $router->post('/it-reports/helpdesk-report/get-report-list', [
        'middleware' => 'access:HELPDESK REPORT - INDEX',
        'uses' => 'itReport\HelpdeskReportsController@getReportList',
    ]);

    $router->post('/it-reports/helpdesk-report/download-report', [
        'middleware' => 'access:HELPDESK REPORT - DUE OVERDUE ISERVE',
        'uses' => 'itReport\HelpdeskReportsController@downloadReport',
    ]);

    // $router->post('/it-reports/iserve-report', 'itReport\HelpdeskReportsController@downloadReport');

    $router->get('/it-reports/helpdesk-report/get-list-dept', 'itReport\HelpdeskReportsController@getListDept');

    // End IT Reports - Helpdesk Report

    // Start API CRM

    $router->get('/crm/opportunities-report/get-report/{month}/{year}', 'crm\OpportunitiesController@getReport');
    $router->get('/crm/cases-report/get-report', 'crm\CasesController@getReport');
    $router->post('/crm/quotes/save-approval', 'crm\QuotesController@saveApprovalQuote');

    $router->get('/crm/quotes/data-serial-number', 'crm\QuotesController@dataSerialNumber');

    // End API CRM

    // Start MTC TECHNICAL

    $router->post('/mtc/mtc-technicals/get-mtc-data', [
        'middleware' => 'access:EMPLOYEE TIME CARDS - INDEX',
        'uses' => 'mtc\MtcTechnicalsController@getMtcData',
    ]);

    $router->post('/mtc/mtc-technicals/get-work-hour', [
        'middleware' => 'access:EMPLOYEE TIME CARDS - INDEX',
        'uses' => 'mtc\MtcTechnicalsController@getWorkHour',
    ]);

    $router->post('/mtc/mtc-technicals/get-detail-mtc', [
        'middleware' => 'access:EMPLOYEE TIME CARDS - INDEX',
        'uses' => 'mtc\MtcTechnicalsController@getDetailMtc',
    ]);

    $router->get('/mtc/mtc-technicals/delete-mtc/{id}', [
        'middleware' => 'access:EMPLOYEE TIME CARDS - INDEX',
        'uses' => 'mtc\MtcTechnicalsController@deleteMtc',
    ]);

    $router->post('/mtc/mtc-technicals/submit-mtc-tech', [
        'middleware' => 'access:EMPLOYEE TIME CARDS - INDEX',
        'uses' => 'mtc\MtcTechnicalsController@submitMtcTech',
    ]);

    $router->post('/mtc/mtc-technicals/request-cancel-mtc-tech', [
        'middleware' => 'access:EMPLOYEE TIME CARDS - INDEX',
        'uses' => 'mtc\MtcTechnicalsController@cancelMtcTech',
    ]);

    $router->get('/mtc/mtc-technicals/count-pending-mtc_tech', [
        'middleware' => 'access:EMPLOYEE TIME CARDS - INDEX',
        'uses' => 'mtc\MtcTechnicalsController@countPendingMtcTech',
    ]);

    $router->post('/mtc/mtc-technicals/download-mtc-tech', [
        'middleware' => 'access:EMPLOYEE TIME CARDS - INDEX',
        'uses' => 'mtc\MtcTechnicalsController@downloadMtcTechnical',
    ]);

    $router->post('/mtc/mtc-technicals/get-sro-list', [
        'middleware' => 'access:EMPLOYEE TIME CARDS - INDEX',
        'uses' => 'mtc\MtcTechnicalsController@getSroList',
    ]);

    $router->get('/mtc/mtc-technicals/get-token-upload-mtc-tech', [
        'middleware' => 'access:HISTORY MTC - INDEX',
        'uses' => 'mtc\MtcTechnicalsController@getTokenUploadMtcTech',
    ]);

    $router->post('/mtc/mtc-technicals/get-data-table', [
        'middleware' => 'access:HISTORY MTC - INDEX',
        'uses' => 'mtc\MtcTechnicalsController@getDataTable',
    ]);

    $router->post('/mtc/mtc-technicals/import-data', [
        'middleware' => 'access:HISTORY MTC - UPLOAD',
        'uses' => 'mtc\MtcTechnicalsController@uploadFile',
    ]);

    $router->get('/mtc/mtc-technicals/temp-data-upload', [
        'middleware' => 'access:HISTORY MTC - INDEX',
        'uses' => 'mtc\MtcTechnicalsController@tempDataUpload',
    ]);

    $router->post('/mtc/mtc-history/export-data', [
        'middleware' => 'access:HISTORY MTC - INDEX',
        'uses' => 'mtc\MtcTechnicalsController@exportDataExcel',
    ]);

    $router->get('/mtc/mtc-technicals/temp-data-error-approval', [
        'middleware' => 'access:HISTORY MTC - INDEX',
        'uses' => 'mtc\MtcTechnicalsController@tempDataErrorApproval',
    ]);


    $router->post('/mtc/mtc-technicals/get-activity-list', 'mtc\MtcTechnicalsController@getActivityMtc');
    $router->get('/mtc/mtc-technicals/download-template', 'mtc\MtcTechnicalsController@downloadTemplate', );
    $router->get('/mtc/mtc-technicals/check-status-to-cancel', 'mtc\MtcTechnicalsController@checkStatusToCancel', );
    $router->get('/mtc/mtc-technicals/temp-data-error-upload', 'mtc\MtcTechnicalsController@tempDataErrorUpload', );
    $router->post('/mtc/mtc-technicals/temp-data-error-reprocess', 'mtc\MtcTechnicalsController@tempDataReprocess', );
    // $router->post('/mtc/mtc-technicals/get-mtc-data', 'mtc\MtcTechnicalsController@getMtcData');
    // $router->post('/mtc/mtc-technicals/get-work-hour', 'mtc\MtcTechnicalsController@getWorkHour');

    // End MTC TECHNICAL

    // Start Vendor Invoice
    $router->post('/vin/vendor-invoice/get-vendorinvoice-data', [
        'middleware' => 'access:VENDOR INVOICE - INDEX',
        'uses' => 'vin\VendorInvoiceController@showAllTable',
    ]);

    $router->post('/vin/vendor-invoice/get-vendorinvoice-lines', [
        'middleware' => 'access:VENDOR INVOICE - INDEX',
        'uses' => 'vin\VendorInvoiceController@getVinLines',
    ]);

    $router->post('/vin/vendor-invoice/get-count-invoicedata', [
        'middleware' => 'access:VENDOR INVOICE - INDEX',
        'uses' => 'vin\VendorInvoiceController@countVendorInvoice',
    ]);

    $router->post('/vin/vendor-invoice/submit-vendorinvoice', [
        'middleware' => 'access:VENDOR INVOICE - CREATE',
        'uses' => 'vin\VendorInvoiceController@submitVin',
    ]);

    $router->post('/vin/vendor-invoice/update-vendorinvoice-lines', [
        'middleware' => 'access:VENDOR INVOICE - UPDATE',
        'uses' => 'vin\VendorInvoiceController@updateVendorInvoice',
    ]);

    $router->get('/vin/vendor-invoice/get-tabledatavin', [
        'middleware' => 'access:VENDOR INVOICE - INDEX',
        'uses' => 'vin\VendorInvoiceController@tableDataVin',
    ]);
    // End Vendor Invoice


    // Start Integrated Good Receipt
    $router->post('/igr/good-receipts/table-all', [
        'middleware' => 'access:PURCHASE ORDER RECEIPT - INDEX',
        'uses' => 'igr\GoodReceiptsController@showAllTable',
    ]);
    $router->post('/igr/good-receipts/get-work-location', [
        'middleware' => 'access:PURCHASE ORDER RECEIPT - INDEX',
        'uses' => 'igr\GoodReceiptsController@getWorkLocation',
    ]);

    $router->post('/igr/good-receipts/get-gr-data', [
        'middleware' => 'access:PURCHASE ORDER RECEIPT - INDEX',
        'uses' => 'igr\GoodReceiptsController@getGRData',
    ]);

    $router->post('/igr/good-receipts/incoming-new-data', 'igr\GoodReceiptsController@incomingNewData');

    $router->post('/igr/good-receipts/edit-po-number', [
        'middleware' => 'access:PURCHASE ORDER RECEIPT - UPDATE',
        'uses' => 'igr\GoodReceiptsController@editPoNumber',
    ]);

    $router->post('/igr/good-receipts/get-gr-data-histories', [
        'middleware' => 'access:PURCHASE ORDER RECEIPT - INDEX',
        'uses' => 'igr\GoodReceiptsController@getGRHistories',
    ]);

    $router->post('/igr/good-receipts/delete-gr-data', [
        'middleware' => 'access:PURCHASE ORDER RECEIPT - DELETE',
        'uses' => 'igr\GoodReceiptsController@deleteGR',
    ]);

    $router->post('/igr/good-receipts/export-data', [
        'middleware' => 'access:PURCHASE ORDER RECEIPT - INDEX',
        'uses' => 'igr\GoodReceiptsController@exportData',
    ]);

    $router->post('/igr/good-receipts/submit-gr', [
        'middleware' => 'access:PURCHASE ORDER RECEIPT - CREATE',
        'uses' => 'igr\GoodReceiptsController@submitGR',
    ]);

    $router->post('/igr/good-receipts/save-attachment-file', 'igr\GoodReceiptsController@saveAttachmentFile');
    $router->get('/igr/good-receipts/attachments/{filename}', 'igr\GoodReceiptsController@getAttachments');
    // End Integrated Good Receipt


    // Start Back Date MTC Technical

    $router->get('/mtc/mtc-technicals/getAll-backdates', 'mtc\MtcTechnicalBackdatesController@getAll');

    $router->post('/mtc/mtc-technicals/getAll-pagination-backdates', [
        'middleware' => 'access:MTC TECHNICAL BACK DATE ALLOWANCE - INDEX',
        'uses' => 'mtc\MtcTechnicalBackdatesController@getAll',
    ]);

    $router->post('/mtc/mtc-technicals/create-backdates', [
        'middleware' => 'access:MTC TECHNICAL BACK DATE ALLOWANCE - CREATE',
        'uses' => 'mtc\MtcTechnicalBackdatesController@createBackdate',
    ]);

    // End Back Date MTC Technical

    // Start Quote

    $router->get('/crm/quotes/list-type-sales-price', [
        'middleware' => 'access:EMPLOYEE TIME CARDS - INDEX',
        'uses' => 'crm\QuotesController@listTypeSalesPrice',
    ]);

    // $router->get('/crm/quotes/list-type-sales-price', 'crm\QuotesController@listTypeSalesPrice');


    $router->post('/crm/quotes/detail-sales-price', 'crm\QuotesController@detailSalesPrice');
    $router->post('/crm/quotes/detail-product-sales-price', 'crm\QuotesController@detailProductSalesPrice');

    // End Quote

    // Email
    $router->post('/send-mail-notification', 'MailController@sendEmailForWebTriatra');

    $router->post('/send-mail-forgot', 'MailController@SendForgotPassword');

    $router->post('/reset-password', 'MailController@ResetPassword');
    // END Email

    // Start Contracts
    $router->post('/add-contracts', 'ApprovalsController@addContracts');

});
