<?php

declare(strict_types=1);

namespace Plugins\Blog\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Comment extends Model
{
    protected $table = 'blog_comments';
    protected $fillable = ['post_id', 'user_id', 'parent_id', 'body', 'status'];

    public function getBodyHtmlAttribute(): string
    {
        return \Plugins\Blog\Services\BlogService::commentHtml((string) $this->body);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'post_id');
    }
}
