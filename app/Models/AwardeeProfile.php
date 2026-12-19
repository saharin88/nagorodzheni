<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The link of one award record to the biographical profile of the person.
 *
 * The awardee record is one award conferred by one decree, so it references at most
 * one profile, and its awardee_id is the primary key of the link: the pivot holds a
 * single row per record while the profile itself is shared between the award records
 * of the same person.
 *
 * @property int $awardee_id
 * @property int $profile_id
 * @property-read Awardee $awardee
 * @property-read Profile $profile
 */
#[Fillable(['awardee_id', 'profile_id'])]
class AwardeeProfile extends Model
{
    protected $table = 'awardee_profile';

    protected $primaryKey = 'awardee_id';

    public $incrementing = false;

    public $timestamps = false;

    /**
     * @return BelongsTo<Awardee, $this>
     */
    public function awardee(): BelongsTo
    {
        return $this->belongsTo(Awardee::class, 'awardee_id');
    }

    /**
     * @return BelongsTo<Profile, $this>
     */
    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'profile_id');
    }
}
