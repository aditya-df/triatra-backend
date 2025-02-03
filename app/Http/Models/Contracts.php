<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;
use App\Http\Models\Crm\Quote;

class PriceCalculationRequest extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_contracts'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'created_by',
        'updated_by',
        'created_at',
        'updated_at',
        'quote_id',
        'contract_number_header_crm_id',
        'Legal_contract_number',
        'Legal_contract_document',
        'contract_name',
        'bussiness_type',
        'transaction_type',
        'transaction_sub_type',
        'service_category',
        'currency',
        'site_triatra',
        'start_date',
        'expired_date',
        'contract_period',
        'last_billing_period',
        'contract_target',
        'employee_id',
        'latest_status',
        'approval_id',
        'contract_status',
        'pcr_contract_id',
        'attachment_darft_contract'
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
        return $this->hasMany(ContractProduct::class, 'contract_id');
    }

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
