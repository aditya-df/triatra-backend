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
        'spk_header_id_crm',
        'spk_number_crm',
        'work_reference',
        'attachment_spk',
        'total_cogs',
        'total_standard_price',
        'total_sales_price',
        'total_tax',
        'total_extended_amount',
        'gp_margin_standard_price',
        'gp_margin_sales_price',
        'spk_description',
        'sro_number_sap',
        'sro_status_sap',
        'latest_status',
        'integration_status',
        'approval_id'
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
