<?php

declare(strict_types=1);

namespace Plugins\Showcase\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Item extends Model
{
    protected $table = 'showcase_items';

    public const TYPES = ['core' => 'fa-gear', 'theme' => 'fa-palette', 'plugin' => 'fa-puzzle-piece'];
    public const GATES = ['none', 'login', 'react', 'comment', 'react_or_comment', 'purchase'];
    public const CURRENCIES = ['POINTS' => 'puan', 'TRY' => '₺', 'USD' => '$', 'EUR' => '€'];

    protected $fillable = [
        'user_id', 'category_id', 'type', 'slug', 'title', 'summary', 'description', 'description_html', 'docs', 'docs_html',
        'license', 'cover_path', 'status', 'reject_reason', 'latest_version_id', 'demo_url', 'support_url', 'gate',
        'price_cents', 'currency', 'purchase_mode', 'external_url', 'seller_note', 'is_featured', 'published_at', 'approved_by',
    ];

    protected $casts = ['published_at' => 'datetime', 'deleted_at' => 'datetime', 'is_featured' => 'boolean'];

    /** Kamuya açık: yayında ve silinmemiş. */
    public function scopePublished(Builder $q): Builder
    {
        return $q->where('status', 'published')->whereNull('deleted_at');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(Version::class, 'item_id')->orderByDesc('id');
    }

    public function latestVersion(): BelongsTo
    {
        return $this->belongsTo(Version::class, 'latest_version_id');
    }

    public function screenshots(): HasMany
    {
        return $this->hasMany(Screenshot::class, 'item_id')->orderBy('sort_order')->orderBy('id');
    }

    public function isPaid(): bool
    {
        return (int) $this->price_cents > 0;
    }

    /** Eloquent erişimcisi: Twig'de item.rating (düz metot adı ilişki sanılırdı). */
    public function getRatingAttribute(): float
    {
        return (int) $this->review_count > 0 ? round((int) $this->rating_sum / (int) $this->review_count, 1) : 0.0;
    }

    /** Görünen fiyat: "49 puan" / "₺49,90". Ücretsizse boş. Twig: item.priceLabel */
    public function getPriceLabelAttribute(): string
    {
        if (!$this->isPaid()) {
            return '';
        }
        $cur = (string) $this->currency;
        if ($cur === 'POINTS') {
            return (int) $this->price_cents . ' ' . self::CURRENCIES['POINTS'];
        }

        return (self::CURRENCIES[$cur] ?? $cur) . number_format((int) $this->price_cents / 100, 2, ',', '.');
    }
}
