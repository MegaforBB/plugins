<?php

declare(strict_types=1);

namespace Plugins\Showcase\Models;

use Illuminate\Database\Eloquent\Model;

class Reaction extends Model
{
    protected $table = 'showcase_reactions';
    public const UPDATED_AT = null;
    protected $fillable = ['item_id', 'user_id', 'type'];

    /** type => FontAwesome ikonu */
    public const TYPES = [
        'like' => 'fa-thumbs-up',
        'love' => 'fa-heart',
        'useful' => 'fa-lightbulb',
        'fire' => 'fa-fire',
        'thanks' => 'fa-hands-clapping',
    ];
}
