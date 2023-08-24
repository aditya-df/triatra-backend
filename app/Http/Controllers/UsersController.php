<?php

namespace App\Http\Controllers;

use SAPNWRFC\Connection as SapConnection;
use SAPNWRFC\Exception as SapException;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class UsersController extends Controller
{
    public function index()
    {
        $users = User::where('email', '10117085')->first();
        // return "Success"; exit;


        return response()->json([
            'success' => true,
            'message' =>'List Semua Post',
            'data'    => $users
        ], 200);
    }
}