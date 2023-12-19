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

    $router->get('/users', 'UsersController@index');
    
    $router->post('/operationsuggestions', 'OperationSuggestionsController@index');
    
    $router->post('/pricelists', 'PriceListsController@index');
    
    $router->post('/costprices', 'CostPricesController@index');
    
    $router->post('/serviceorders/create', 'ServiceOrdersController@create');
    
    $router->post('/salesorders', 'SalesOrdersController@index');
    
    $router->get('/billinglists', 'BillingListsController@index');
    
    $router->get('/ordernumberdatas', 'OrderNumbersController@index');
    
    $router->get('/timesheetapprovals', 'TimesheetsController@approval');

    $router->get('/landing', 'LandingsController@index');

    $router->get('/images/{filename}', 'LandingsController@getImage');

    // start presence code api
    $router->post('/presence-code/tableAll', [
        'middleware' => 'access:PRESENCE CODES - INDEX', // Replace 'your_access_name' with the actual access name
        'uses' => 'PresenceCodesController@showAllTable',
    ]);
    $router->post('/presence-code/create', [
        'middleware' => 'access:PRESENCE CODES - CREATE', // Replace 'your_access_name' with the actual access name
        'uses' => 'PresenceCodesController@createCode',
    ]);
    $router->get('/presence-code/detail/{id}', 'PresenceCodesController@findOne');
    $router->delete('/presence-code/delete/{id}', 'PresenceCodesController@deleteCode');

    // end presence code api

    // start empolyee time card api
    $router->post('/time-cards/tableAll', 'PresencesController@showAllTable');
    $router->post('/time-cards/show', [
        'middleware' => 'access:EMPLOYEE TIME CARDS - INDEX', // Replace 'your_access_name' with the actual access name
        'uses' => 'PresencesController@timeCard',
    ]);
    $router->post('/time-cards/presence', [
        'middleware' => 'access:EMPLOYEE TIME CARDS - CREATE', // Replace 'your_access_name' with the actual access name
        'uses' => 'PresencesController@checkLog',
    ]);
    $router->post('/time-cards/mobile-presence', [
        'middleware' => 'access:EMPLOYEE TIME CARDS - CREATE', // Replace 'your_access_name' with the actual access name
        'uses' => 'PresencesController@mobileCheckLog',
    ]);
    $router->post('/time-cards/backdate', [
        'middleware' => 'access:EMPLOYEE TIME CARDS - CREATE', // Replace 'your_access_name' with the actual access name
        'uses' => 'PresencesController@backdateValidation',
    ]);
    $router->post('/time-cards/check-date', [
        'middleware' => 'access:EMPLOYEE TIME CARDS - CREATE', // Replace 'your_access_name' with the actual access name
        'uses' => 'PresencesController@checkLogDate',
    ]);
    $router->post('/time-cards/validate-spv', [
        'middleware' => 'access:EMPLOYEE TIME CARDS - VALIDATE', // Replace 'your_access_name' with the actual access name
        'uses' => 'PresencesController@pendingToSPV',
    ]);
    $router->post('/time-cards/sub-ordinate', [
        'middleware' => 'access:EMPLOYEE TIME CARDS - VALIDATE', // Replace 'your_access_name' with the actual access name
        'uses' => 'PresencesController@getSubOrdinate',
    ]);
    $router->post('/time-cards/data-presences', 'PresencesController@dataPresences');
    $router->post('/time-cards/data-detail-presences', 'PresencesController@dataDetailPresences');
    $router->post('/time-cards/export-data-presences', 'PresencesController@exportDataPresences');
    // end empolyee time card api

    // end presence backdate permit
    $router->post('/presence-backdate-permit/table-all', [
        'middleware' => 'access:PRESENCE BACKDATE PERMIT - INDEX', // Replace 'your_access_name' with the actual access name
        'uses' => 'BackdatesController@showAllTable',
    ]);
    $router->post('/presence-backdate-permit/create-batch', [
        'middleware' => 'access:PRESENCE BACKDATE PERMIT - CREATE', // Replace 'your_access_name' with the actual access name
        'uses' => 'BackdatesController@createBackdate',
    ]);
    $router->get('/presence-backdate-permit/detail/{id}', [
        'middleware' => 'access:PRESENCE BACKDATE PERMIT - UPDATE', // Replace 'your_access_name' with the actual access name
        'uses' => 'BackdatesController@findOne',
    ]);
    $router->post('/presence-backdate-permit/update', [
        'middleware' => 'access:PRESENCE BACKDATE PERMIT - UPDATE', // Replace 'your_access_name' with the actual access name
        'uses' => 'BackdatesController@updateBackdate',
    ]);
    $router->delete('/presence-backdate-permit/delete/{id}', [
        'middleware' => 'access:PRESENCE BACKDATE PERMIT - DELETE', // Replace 'your_access_name' with the actual access name
        'uses' => 'BackdatesController@deleteBackdate',
    ]);
    $router->get('/presence-backdate-permit/download-template/{nrpx}', 'BackdatesController@downloadTemplate');
    $router->post('/presence-backdate-permit/export-data', [
        'middleware' => 'access:PRESENCE BACKDATE PERMIT - INDEX', // Replace 'your_access_name' with the actual access name
        'uses' => 'BackdatesController@exportData',
    ]);
    $router->post('/presence-backdate-permit/import-data', [
        'middleware' => 'access:PRESENCE BACKDATE PERMIT - UPLOAD', // Replace 'your_access_name' with the actual access name
        'uses' => 'BackdatesController@uploadFile',
    ]);
    // start presence backdate permit

    // start employee worktime
    $router->post('/employee-worktime/table-all', [
        'middleware' => 'access:EMPLOYEE WORK TIME - INDEX', // Replace 'your_access_name' with the actual access name
        'uses' => 'EmployeeWorktimesController@showAllTable',
    ]);
    $router->post('/employee-worktime/create-batch', [
        'middleware' => 'access:EMPLOYEE WORK TIME - CREATE', // Replace 'your_access_name' with the actual access name
        'uses' => 'EmployeeWorktimesController@createWorkTime',
    ]);
    $router->get('/employee-worktime/detail/{id}', [
        'middleware' => 'access:EMPLOYEE WORK TIME - UPDATE', // Replace 'your_access_name' with the actual access name
        'uses' => 'EmployeeWorktimesController@findOne',
    ]);
    $router->post('/employee-worktime/update', [
        'middleware' => 'access:EMPLOYEE WORK TIME - UPDATE', // Replace 'your_access_name' with the actual access name
        'uses' => 'EmployeeWorktimesController@updateWorkTime',
    ]);
    $router->delete('/employee-worktime/delete/{id}', [
        'middleware' => 'access:EMPLOYEE WORK TIME - DELETE', // Replace 'your_access_name' with the actual access name
        'uses' => 'EmployeeWorktimesController@deleteWorkTime',
    ]);
    $router->get('/employee-worktime/download-template/{nrpx}', 'EmployeeWorktimesController@downloadTemplate');
    $router->post('/employee-worktime/export-data', [
        'middleware' => 'access:EMPLOYEE WORK TIME - INDEX', // Replace 'your_access_name' with the actual access name
        'uses' => 'EmployeeWorktimesController@exportData',
    ]);
    $router->post('/employee-worktime/import-data', [
        'middleware' => 'access:EMPLOYEE WORK TIME - UPLOAD', // Replace 'your_access_name' with the actual access name
        'uses' => 'EmployeeWorktimesController@uploadFile',
    ]);
    // end employee worktime

    // start approval
    $router->get('/approval/outstanding', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX', // Replace 'your_access_name' with the actual access name
        'uses' => 'ApprovalsController@countTotalAllApproval',
    ]);
    $router->post('/approval/presence-approval', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX', // Replace 'your_access_name' with the actual access name
        'uses' => 'ApprovalsController@showAllTablePresence',
    ]);
    $router->get('/approval/detail-presence-approval/{id}', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX', // Replace 'your_access_name' with the actual access name
        'uses' => 'ApprovalsController@detailApprovalPresence',
    ]);
    $router->post('/approval/approve', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX', // Replace 'your_access_name' with the actual access name
        'uses' => 'ApprovalsController@AcceptApproval',
    ]);
    $router->post('/approval/workflow-process', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX', // Replace 'your_access_name' with the actual access name
        'uses' => 'ApprovalsController@WorkflowProcess',
    ]);
    $router->post('/approval/reject', [
        'middleware' => 'access:APPROVAL MONITORING - INDEX', // Replace 'your_access_name' with the actual access name
        'uses' => 'ApprovalsController@RejectApproval',
    ]);
    // end approval
});