<?php

declare(strict_types=1);

namespace Plugins\Blog\Models;

use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    protected $table = 'blog_categories';
    public $timestamps = false;
    protected $fillable = ['slug', 'name', 'description', 'color', 'seo_title', 'seo_desc', 'sort_order', 'is_active', 'post_count'];
    protected $casts = ['is_active' => 'boolean'];
}
