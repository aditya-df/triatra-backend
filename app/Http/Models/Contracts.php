<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;
use App\Http\Models\Crm\Quote;

class Contracts extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'trx_contracts'; // Set the table name if it's different.

    protected $fillable = [
        'id',
        'created_by',
        'business_type',
        'updated_by',
        'created_at',
        'updated_at',
        'quote_id',
        'contract_number_header_crm_id',
        'legal_contract_number',
        'legal_contract_document',
        'contract_name',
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
        'attachment_draft_contract',
        'integration_status',
        'approval_process_contract'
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

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'id');
    }

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
