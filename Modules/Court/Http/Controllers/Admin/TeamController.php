<?php

namespace Modules\Court\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Court\Application\Services\WorkUnit\CourtWorkUnitService;
use Modules\Court\Domain\Models\CourtStaffMember as User;
use Modules\Court\Domain\Models\Team;
use Modules\Court\Http\Controllers\Controller;

/**
 * The court's teams. A team is formed from the staff of the court's work unit
 * (ADR 0049) and from nobody else: the people offered, and accepted, as leader
 * or member are the employees assigned a position in that unit. A team is a
 * group of those people, not a work unit of its own: teams have no hierarchy.
 */
class TeamController extends Controller
{
    /** @var array<int, string>|null court_staff.id => position, resolved once a request */
    private ?array $staff = null;

    public function __construct(private readonly CourtWorkUnitService $workUnit) {}

    /** @return array<int, string> */
    private function staff(): array
    {
        return $this->staff ??= $this->workUnit->staffPositions();
    }

    public function index()
    {
        $teams = Team::with(['users', 'leader'])->orderBy('name')->get();

        // The register (React, Court/Teams/Index).
        return Inertia::render('Court/Teams/Index', [
            'teams' => $teams->map(fn (Team $team): array => [
                'id' => (int) $team->id,
                'name' => (string) $team->name,
                'description' => $team->description,
                'members_count' => $team->users->count(),
                'leader_name' => $team->leader?->name,
                'leader_email' => $team->leader?->email,
            ])->values()->all(),
            // How many of the court work unit's staff there are to form teams from.
            'staff_count' => count($this->staff()),
        ]);
    }

    public function create()
    {
        // The create form (React, Court/Teams/Create): the people free to lead.
        return Inertia::render('Court/Teams/Create', [
            'users' => $this->userOptions($this->availableUsers()),
        ]);
    }

    public function show(Team $team)
    {
        $team->load(['users', 'leader']);

        // The team page (React, Court/Teams/Show) with its members.
        return Inertia::render('Court/Teams/Show', [
            'team' => [
                'id' => (int) $team->id,
                'name' => (string) $team->name,
                'description' => $team->description,
                'leader_name' => $team->leader?->name,
                'members' => $this->userOptions($team->users),
            ],
        ]);
    }

    public function edit(Team $team)
    {
        $team->load('users');

        // The edit form (React, Court/Teams/Edit): details on one side, membership on the other.
        // The people offered are those in no other team, so the current members stay listed.
        return Inertia::render('Court/Teams/Edit', [
            'team' => [
                'id' => (int) $team->id,
                'name' => (string) $team->name,
                'description' => $team->description,
                'team_leader_id' => $team->team_leader_id !== null ? (int) $team->team_leader_id : null,
                'user_ids' => $team->users->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            ],
            'users' => $this->userOptions($this->availableUsers($team)),
        ]);
    }

    /** People as select options and member rows. */
    private function userOptions($users): array
    {
        return collect($users)
            ->map(fn (User $user): array => [
                'id' => (int) $user->id, 'name' => (string) $user->name, 'email' => (string) $user->email,
                // The person's position in the court's work unit; null for a member who is no longer its staff.
                'position' => $this->staff()[(int) $user->id] ?? null,
            ])
            ->values()
            ->all();
    }

    /** A leader is one of the court work unit's staff; a team keeps the leader it already has. */
    private function assertStaffLeader(mixed $leaderId, ?Team $team = null): void
    {
        if (empty($leaderId) || isset($this->staff()[(int) $leaderId]) || ($team !== null && (int) $team->team_leader_id === (int) $leaderId)) {
            return;
        }

        throw ValidationException::withMessages(['team_leader_id' => __('court::teams.errors.not_work_unit_staff')]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'team_leader_id' => ['nullable', 'exists:court_staff,id'],
        ]);
        $this->assertStaffLeader($data['team_leader_id'] ?? null);

        $team = Team::create($data);

        if (! empty($data['team_leader_id'])) {
            $this->ensureSingleTeamForUser($data['team_leader_id'], $team->id);
            $team->users()->syncWithoutDetaching([$data['team_leader_id']]);
        }

        return redirect()->route('court.teams.index')->with('success', [
            'key' => 'court::messages.success.created',
            'replace' => ['resource' => __('court::messages.resources.team')],
        ]);
    }

    public function update(Request $request, Team $team)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'team_leader_id' => ['nullable', 'exists:court_staff,id'],
        ]);
        $this->assertStaffLeader($data['team_leader_id'] ?? null, $team);

        $team->update($data);

        if (! empty($data['team_leader_id'])) {
            $this->ensureSingleTeamForUser($data['team_leader_id'], $team->id);
            $team->users()->syncWithoutDetaching([$data['team_leader_id']]);
        }

        return redirect()->route('court.teams.index')->with('success', [
            'key' => 'court::messages.success.updated',
            'replace' => ['resource' => __('court::messages.resources.team')],
        ]);
    }

    public function destroy(Team $team)
    {
        if ($team->users()->exists()) {
            return redirect()->route('court.teams.index')->with('error', 'court::messages.error.team_has_members');
        }

        $team->delete();

        return redirect()->route('court.teams.index')->with('success', [
            'key' => 'court::messages.success.deleted',
            'replace' => ['resource' => __('court::messages.resources.team')],
        ]);
    }

    public function updateUsers(Request $request, Team $team)
    {
        $userIds = collect($request->input('users', []))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        // New members come from the court work unit's staff only; those already in the team stay.
        $current = $team->users()->pluck('court_staff.id')->map(fn ($id): int => (int) $id)->all();
        $outsiders = array_diff($userIds, $current, array_keys($this->staff()));
        if ($outsiders !== []) {
            throw ValidationException::withMessages(['users' => __('court::teams.errors.not_work_unit_staff')]);
        }

        $leaderAdded = false;
        if ($team->team_leader_id && ! in_array($team->team_leader_id, $userIds, true)) {
            $userIds[] = $team->team_leader_id;
            $leaderAdded = true;
        }

        DB::transaction(function () use ($team, $userIds) {
            if (! empty($userIds)) {
                DB::table('court_team_user')
                    ->whereIn('user_id', $userIds)
                    ->where('team_id', '!=', $team->id)
                    ->delete();
            }
            $team->users()->sync($userIds);
        });

        $message = $leaderAdded
            ? [
                'key' => 'court::messages.success.team_membership_updated_leader',
                'replace' => ['leader' => $team->leader?->name ?? __('court::messages.resources.user')],
            ]
            : 'court::messages.success.team_membership_updated';

        return redirect()->route('court.teams.edit', $team)->with('success', $message);
    }

    private function ensureSingleTeamForUser(int $userId, ?int $currentTeamId = null): void
    {
        $query = DB::table('court_team_user')->where('user_id', $userId);
        if ($currentTeamId !== null) {
            $query->where('team_id', '!=', $currentTeamId);
        }
        $query->delete();
    }

    private function availableUsers(?Team $team = null)
    {
        $assigned = DB::table('court_team_user')
            ->when($team, fn ($q) => $q->where('team_id', '!=', $team->id))
            ->pluck('user_id');

        // The court work unit's staff who are in no other team, and the team's own members.
        $offered = array_keys($this->staff());
        if ($team !== null) {
            $offered = [...$offered, ...$team->users()->pluck('court_staff.id')->all()];
        }

        return User::whereIn('id', $offered)
            ->whereNotIn('id', $assigned)
            ->orderBy('name')
            ->get();
    }
}
