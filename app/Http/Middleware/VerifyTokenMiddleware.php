<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\DB;
use App\Http\Models\Hit;
use Illuminate\Http\Request;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Log;

class VerifyTokenMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        $bearerHeader = $request->header('Authorization');
        $deviceId = $request->header('DeviceId');
        $site = $request->header('Site') ? $request->header('Site') : 'desktop-site';

        // Log::info('Request received', ['bearerHeader' => $bearerHeader, 'deviceId' => $deviceId, 'site' => $site]);

        if (empty($bearerHeader)) {
            // Log::warning('No Token provided in the request.');
            return response()->json(['status' => 403, 'values' => 'NO Token send!']);
        }

        $token = str_replace('Bearer ', '', $bearerHeader);

        try {
            $authData = JWT::decode($token, config('envconfig.jwt_secret'), ['HS256']);
            // $authData = JWT::decode($token, new Key(config('envconfig.jwt_secret'), 'HS256'));
            // Log::info('JWT token decoded successfully', ['userId' => $authData->userId]);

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
                    // Log::info('Hit found for user', ['user_id' => $theUser, 'hit_id' => $hits->id]);

                    if ($hits->browser_id == $deviceId) {
                        // Log::info('DeviceId matched, request will proceed.');
                        $request->attributes->add(['userAuth' => $authData->userId]);
                        return $next($request);
                    } else {
                        // Log::warning('DeviceId mismatch', ['expected' => $hits->browser_id, 'received' => $deviceId]);
                        return response()->json(['status' => 403, 'values' => '1 Forbidden!']);
                    }
                } else {
                    // Log::warning('No hit found for user', ['user_id' => $theUser]);
                    return response()->json(['status' => 403, 'values' => '2 Forbidden!']);
                }
            } else {
                // Log::info('Non-desktop site request, proceeding without hit check.');
                $request->attributes->add(['userAuth' => $authData->userId]);
                return $next($request);
            }
        } catch (\Exception $e) {
            // Log::error('Error occurred during token decoding or request handling', ['error' => $e->getMessage()]);
            return response()->json(['status' => 403, 'values' => '3 Forbidden!', 'message' => $e->getMessage()]);
        }
    }
}
