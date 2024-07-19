<?php

namespace App\Http\Controllers\mtc;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Laravel\Lumen\Routing\Controller as BaseController;
use Illuminate\Http\Request;
use App\Http\Models\MtcTechnicalBackdate;
use Illuminate\Support\Str;
use App\Http\Controllers\GlobalController;
use App\Http\Middleware\VerifyTokenMiddleware;

class MtcTechnicalBackdatesController extends BaseController
{
    public $globalController;

    public function __construct(GlobalController $globalController) {
        $this->globalController = $globalController;
    }

    public function getAll()
    {
        $records = MtcTechnicalBackdate::select('*');
        $records = $records->get()->toArray();

        if (!$records) {
            return response()->json([
                'status' => 404,
                'message' => 'Data not found'
            ], 404);
        }

        return response()->json(['status' => 200, 'values' => $records, 'message' => 'Successfully processed!']);

    }

    public function showBackdate($id)
    {
        $record = MtcTechnicalBackdate::find($id);
        if (!$record) {
            return response()->json([
                'status' => 404,
                'message' => 'Data not found'
            ], 404);
        }
        return response()->json([
            'status' => 200,
            'values' => $record,
            'message' => 'Successfully processed!'
        ], 200);
    }


    private function generateToken()
    {
        $randomString = strtoupper(Str::random(16));

        $randomString = preg_replace('/[0-9]/', '', $randomString);

        $length = 16; 
        if (strlen($randomString) < $length) {
            $randomString = str_pad($randomString, $length, 'A'); 
        }

        return implode('-', str_split($randomString, 4));
    }

    public function createBackdate(Request $request)
    {
        $userId = $request->attributes->get('userAuth');
        // $userId = 6;    

        try{
        $this->validate($request, [
            'work_location_id' => 'required|integer',
            'start_date' => 'required|date',
            'finish_date' => 'required|date',
        ]);

        $data = $request->only(['work_location_id', 'start_date', 'finish_date']);
        $data['created_by'] = $userId; 
        $data['_token'] = $this->generateToken(15);
        $data['status'] = 'active';
        $data['created_at'] = date('Y-m-d H:i:s');
        $data['updated_at'] = date('Y-m-d H:i:s');

        $record = MtcTechnicalBackdate::create($data);

        return response()->json([
            'status' => 200,
            'values' => $record,
            'message' => 'Data created successfully'
        ], 200);
    } catch (\Exception $e) {
        return response()->json([
            'status' => 500,
            'values' => $e->getMessage(),
            'message' => 'Something went wrong!',
        ], 500);
    }
    }
    
    public function updateBackdate(Request $request, $id)
    {
        $record = MtcTechnicalBackdate::find($id);
        if (!$record) {
            return response()->json([
                'status' => 404,
                'message' => 'Data not found'
            ], 404);
        }

        $this->validate($request, [
            'work_location_id' => 'sometimes|integer',
            'start_date' => 'sometimes|date',
            'finish_date' => 'sometimes|date',
            'status' => 'sometimes|in:active,non-active',
        ]);

        $record->fill($request->all());
        $record->save();

        return response()->json([
            'status' => 200,
            'values' => $record,
            'message' => 'Data updated successfully'
        ], 200);
    }

    public function deleteBackdate($id)
    {
        $record = MtcTechnicalBackdate::find($id);
        if (!$record) {
            return response()->json([
                'status' => 404,
                'message' => 'Data not found'
            ], 404);
        }

        $record->delete();

        return response()->json([
            'status' => 200,
            'message' => 'Data deleted successfully'
        ], 200);
    }

}
