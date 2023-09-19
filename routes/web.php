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

    $router->post('/serialnumbers', 'SerialNumbersController@index');
    $router->post('/sn_processes', 'SnProcessesController@index');
    $router->post('/sn_details', 'SnDetailsController@index');
    $router->post('/sn_descriptions', 'SnDescriptionsController@index');

    $router->post('/serviceorders/create', 'ServiceOrdersController@create');
    $router->post('/serviceorders/check_status', 'ServiceOrdersController@check_status');

});