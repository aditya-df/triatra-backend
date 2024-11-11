<?php
namespace App\Http\Models;

use Illuminate\database\Eloquent\Model;

class EmailQueue extends Model
{
    // Define your model properties and relationships here.

    protected $table = 'email_queue'; // Set the table name if it's different.

    protected $fillable = [
        'created_by',
        'created_at',
        'updated_by',
        'updated_at',
        'recipient_email',
        'subject',
        'user_id_target',
        'email_body_custom',
        'action_from',
        'status_send',
        'cc_email',
        'bcc_email',
        'email_from',
        'attachment_path',
        'file_name',
    ];

    protected $connection = 'job';

    // // assosiation
    // public function user()
    // {
    //     return $this->belongsTo(User::class, 'user_id');
    // }
}
