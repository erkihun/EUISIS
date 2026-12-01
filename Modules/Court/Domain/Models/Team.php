<?php

namespace Modules\Court\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Modules\Court\Domain\Models\CourtStaffMember as User;

/**
 * A court team: a group of the court work unit's staff with a leader (ADR 0049).
 * It is not a work unit of its own, so teams have no hierarchy: the `parent_id`
 * column court-ms used is left in the table, unread and unwritten.
 */
class Team extends Model
{
    protected $table = 'court_teams';

    protected $fillable = ['name', 'description', 'team_leader_id'];

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'court_team_user')->withTimestamps();
    }

    public function leader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'team_leader_id');
    }
}
