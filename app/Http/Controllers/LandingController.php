<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Laravel\Lumen\Routing\Controller as BaseController;

class LandingController extends BaseController
{
    public function index()
    {
        // Access the main database connection
        $mainConnection = DB::connection('main');

        // Access the job database connection
        $jobConnection = DB::connection('job');

        // Access the trial database connection
        $trialConnection = DB::connection('trial');

        // Access the article database connection
        $articleConnection = DB::connection('article');

        // Access the ess database connection
        $essConnection = DB::connection('ess');

        return "Welcome to API 2 TRIATRA by SandiSinbi";
    }

    public function getImage($filename)
    {
        $path = public_path('images/' . $filename);

        print_r('cek');

        if (file_exists($path)) {
            $file = file_get_contents($path);
            $type = mime_content_type($path);

            return response($file)->header('Content-Type', $type);
        } else {
            // Handle cases where the image does not exist
            abort(404);
        }
    }
}
