<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;
use App\Http\Models\Crm\Quote;

class WorkOrderLetter extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_spks'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'quote_id',
        'created_by',
        'updated_by',
        'created_at',
        'updated_at',
        'spk_header_crm_id',
        'spk_number',
        'status',
        'SRO_Number',
        'SRO_Status',
        'integration_status'
    ];

    protected $connection = 'crm';

    public function quote()
    {
        return $this->belongsTo(Quote::class, 'quote_id', 'id');
    }

    public function approval()
    {
        return $this->belongsTo(Approval::class, 'approval_id', 'id');
    }

    public function products()
    {
        return $this->hasMany(WorkOrderLetterProduct::class, 'spk_id');
    }

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
