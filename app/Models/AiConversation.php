<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiConversation extends Model
{
    protected $fillable = [
        'user_id',
        'title',
        'language',
        'provider_key',
        'model_name',
        'message_count',
        'total_tokens',
        'last_message_at',
    ];

    protected $casts = [
        'message_count' => 'integer',
        'total_tokens' => 'integer',
        'last_message_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function messages()
    {
        return $this->hasMany(AiMessage::class)->orderBy('id');
    }
}
