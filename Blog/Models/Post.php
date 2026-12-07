<?php

declare(strict_types=1);

namespace Plugins\Blog\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Post extends Model
{
    protected $table = 'blog_posts';

    public const STATUSES = ['draft', 'pending', 'published', 'rejected'];

    protected $fillable = [
        'user_id', 'category_id', 'slug', 'title', 'excerpt', 'body', 'cover_path', 'cover_alt', 'status', 'is_featured', 'is_pinned',
        'allow_comments', 'reading_min', 'seo_title', 'seo_desc', 'noindex', 'reject_note', 'published_at',
    ];

    protected $casts = [
        'published_at' => 'datetime', 'deleted_at' => 'datetime', 'is_featured' => 'boolean', 'is_pinned' => 'boolean',
        'allow_comments' => 'boolean', 'noindex' => 'boolean',
    ];

    /** Kamuya açık: yayında, yayın zamanı gelmiş ve çöpte değil (zamanlı yazılar vakti gelince kendiliğinden görünür). */
    public function scopeLive(Builder $q): Builder
    {
        return $q->where('status', 'published')->whereNull('deleted_at')->where('published_at', '<=', date('Y-m-d H:i:s'));
    }

    public function getIsScheduledAttribute(): bool
    {
        return $this->status === 'published' && $this->published_at !== null && $this->published_at->isFuture();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'blog_post_tag', 'post_id', 'tag_id');
    }
}
