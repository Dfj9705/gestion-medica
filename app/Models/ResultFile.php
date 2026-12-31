<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ResultFile extends Model
{
    use OrganizationRecord;

    protected $hidden = ['pdf', 'content', 'payload', 'signer', 'details', 'recipient', 'token'];

    protected function casts(): array
    {
        return ['content' => 'encrypted'];
    }
}
