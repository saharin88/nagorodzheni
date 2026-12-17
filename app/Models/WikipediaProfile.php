<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $awardee_id
 * @property int|null $wiki_page_id
 * @property string $wiki_title
 * @property int|null $stable_rev_id
 * @property string|null $extract
 * @property string|null $thumbnail_url
 * @property string $page_url
 * @property Carbon|null $synced_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Awardee $awardee
 */
#[Fillable([
    'awardee_id',
    'wiki_page_id',
    'wiki_title',
    'stable_rev_id',
    'extract',
    'thumbnail_url',
    'page_url',
    'synced_at',
])]
class WikipediaProfile extends Model
{
    /**
     * @return BelongsTo<Awardee, $this>
     */
    public function awardee(): BelongsTo
    {
        return $this->belongsTo(Awardee::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'synced_at' => 'immutable_datetime',
        ];
    }
}
