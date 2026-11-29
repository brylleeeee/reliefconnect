<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One entry in the audit trail (see App\Http\Middleware\LogActivity). */
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id', 'user_name', 'role', 'barangay_id', 'action', 'description',
        'subject_type', 'subject_id', 'ip_address',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function barangay()
    {
        return $this->belongsTo(Barangay::class);
    }
}
