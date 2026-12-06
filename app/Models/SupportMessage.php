<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class SupportMessage extends Model
{
    use HasUuids;

    public const SUBJECTS = [
        'General question', 'Credits and payments', 'Song quality',
        'Account and login', 'Something is broken', 'Other',
    ];

    public const STATUSES = ['new' => 'New', 'answered' => 'Answered', 'closed' => 'Closed'];

    protected $fillable = [
        'user_id', 'name', 'email', 'email_hash', 'ip_hash', 'user_agent',
        'subject', 'message', 'song_link', 'account_context', 'status', 'admin_note',
    ];

    protected $casts = ['account_context' => 'array'];

    protected $hidden = ['email_hash', 'ip_hash', 'user_agent'];
}
