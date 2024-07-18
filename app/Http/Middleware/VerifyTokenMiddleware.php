<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\DB;
use App\Http\Models\Hit;
use Illuminate\Http\Request;
use Firebase\JWT\JWT;

class VerifyTokenMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        $bearerHeader = $request->header('Authorization');
        $deviceId = $request->header('DeviceId');
        $site = $request->header('Site') ? $request->header('Site') : 'desktop-site';

        if (empty($bearerHeader)) {
            return response()->json(['status' => 403, 'values' => 'NO Token send!']);
        }

        $token = str_replace('Bearer ', '', $bearerHeader);

        try {
            $authData = JWT::decode($token, config('envconfig.jwt_secret'), ['HS256']);

            $theUser = $authData->userId;

            // Check hits available
            $mainConnection = DB::connection('main');
            if ($site == 'desktop-site') {
                $hits = Hit::where([
                    'user_id' => $theUser,
                    'site' => $site,
                    'browser_id' => $deviceId,
                    'current_status' => true,
                ])->orderBy('id', 'desc')->first();

                if ($hits) {
                    if ($hits->browser_id == $deviceId) {
                        $request->attributes->add(['userAuth' => $authData->userId]);
                        return $next($request);
                    } else {
                        return response()->json(['status' => 403, 'values' => '1 Forbidden!']);
                    }
                } else {
                    return response()->json(['status' => 403, 'values' => '2 Forbidden!']);
                }
            } else {
                $request->attributes->add(['userAuth' => $authData->userId]);
                return $next($request);
            }
        } catch (\Exception $e) {
            return response()->json(['status' => 403, 'values' => '3 Forbidden!', 'message' => $e ]);
        }
    }
}
