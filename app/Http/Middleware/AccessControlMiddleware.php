<?php

namespace App\Http\Middleware;

use Closure;
use App\Http\Middleware\VerifyTokenMiddleware;
use App\Http\Models\UserRole;
use Illuminate\Support\Facades\DB;

class AccessControlMiddleware
{
    public function handle($request, Closure $next)
    {
        $middleware = app()->make(VerifyTokenMiddleware::class);
        return $middleware->handle($request, function ($request) use ($next) {
            if (count($request->route()[1]['middleware']) == 1) {
                $routes = $request->route()[1]['middleware'][0];
                $accessName = explode(':', $routes)[1];
                $userId = $request->attributes->get('userAuth'); // Get the user ID using your authentication method
                if (!$this->checkAccess($userId, $accessName)) {
                    // User doesn't have access, return a response or redirect as needed
                    return response()->json(['status' => 503, 'values' => 'Access denied']);
                }
            } else {
                $routes = $request->route()[1]['middleware'];

                $accessNames = array_filter($routes, function ($route) {
                    return str_contains($route, 'access:');
                });

                foreach ($accessNames as $access) {
                    $accessName = explode(':', $access)[1];
                    $userId = $request->attributes->get('userAuth');

                    if (!$this->checkAccess($userId, $accessName)) {
                        return response()->json(['status' => 503, 'values' => 'Access denied']);
                    }
                }
            }

            return $next($request);
        });
    }

    function checkAccess($userId, $accessName)
    {
        try {
            // Retrieve user roles
            $mainConnection = DB::connection('main');
            $roles = UserRole::where('user_id', $userId)->get();

            $concatenatedResults = [];

            foreach ($roles as $role) {
                $data = DB::connection('main')->select("SELECT
                    ms_permissions.sname as permission_name, ms_menus.sname as menu_name
                    FROM
                    trx_role_details
                    LEFT JOIN
                    trx_accesses ON trx_role_details.access_id = trx_accesses.id
                    LEFT JOIN
                    ms_permissions ON trx_accesses.permission_id = ms_permissions.id
                    LEFT JOIN
                    ms_menus ON trx_accesses.menu_id = ms_menus.id
                    WHERE trx_role_details.role_id = {$role->role_id}");

                $concatenatedAccess = array_map(function ($item) {
                    return $item->menu_name . ' - ' . $item->permission_name;
                }, $data);

                $concatenatedResults[] = [
                    'id' => $role->id,
                    'sname' => $role->sname,
                    'arrRes' => $data,
                    'concatenatedAccess' => $concatenatedAccess,
                ];
            }

            // Check if accessName exists in concatenatedResults
            $hasAccess = false;
            foreach ($concatenatedResults as $roleData) {
                if (in_array($accessName, $roleData['concatenatedAccess'])) {
                    $hasAccess = true;
                    break;
                }
            }

            return $hasAccess;
        } catch (\Exception $e) {
            // Handle the error or log it
            return false;
        }
    }
}

