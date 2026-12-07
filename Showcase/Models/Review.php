<?php

declare(strict_types=1);

namespace Plugins\Showcase\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Review extends Model
{
    protected $table = 'showcase_reviews';
    protected $fillable = ['item_id', 'user_id', 'parent_id', 'rating', 'body', 'status', 'edited_at', 'deleted_at'];
    protected $casts = ['edited_at' => 'datetime', 'deleted_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->whereNull('deleted_at')->where('status', 'visible')->orderBy('id');
    }
}
