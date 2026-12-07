<?php

declare(strict_types=1);

namespace Plugins\Blog\Models;

use Illuminate\Database\Eloquent\Model;

class Tag extends Model
{
    protected $table = 'blog_tags';
    public $timestamps = false;
    protected $fillable = ['slug', 'name', 'post_count'];
}
