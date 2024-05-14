<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Laravel\Lumen\Routing\Controller as BaseController;

class LandingsController extends BaseController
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

        // Access the core on dikantor database connection
        $coreDikantorConnection = DB::connection('core-master');

        // Access the core on core database connection
        $coreConnection = DB::connection('core-slave');

        // Access the main on core database connection
        $mainCoreConnection = DB::connection('main-slave');

        return "Welcome to API 2 TRIATRA";
    }

    public function getImage($filename)
    {
        $path = app()->basePath('public/uploads/etc') . '/' . $filename;

        if (file_exists($path)) {
            $file = file_get_contents($path);
            $type = mime_content_type($path);

            return response($file)->header('Content-Type', $type);
        } else {
            // Handle cases where the image does not exist
            abort(404);
        }
    }

    public function getImageHm($filename)
    {
        $path = app()->basePath('public/uploads/hm') . '/' . $filename;

        if (file_exists($path)) {
            $file = file_get_contents($path);
            $type = mime_content_type($path);

            return response($file)->header('Content-Type', $type);
        } else {
            // Handle cases where the image does not exist
            abort(404);
        }
    }

    public function getImagePeriodical($filename)
    {
        $path = app()->basePath('public/uploads/periodical') . '/' . $filename;

        if (file_exists($path)) {
            $file = file_get_contents($path);
            $type = mime_content_type($path);

            return response($file)->header('Content-Type', $type);
        } else {
            // Handle cases where the image does not exist
            abort(404);
        }
    }

    public function getPdfTechnicalDesicion($filename)
    {
        $path = app()->basePath('public/uploads/technical_desicion') . '/' . $filename;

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
