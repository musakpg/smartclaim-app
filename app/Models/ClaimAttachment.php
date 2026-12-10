<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClaimAttachment extends Model
{
    protected $table = 'claim_attachments';
    protected $primaryKey = 'attachment_id';

    protected $fillable = [
        'path',
        'mime_type',
        'original_name',
        'file_size',
        'content_base64',
    ];
}
