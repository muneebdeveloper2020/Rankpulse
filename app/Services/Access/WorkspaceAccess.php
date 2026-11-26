<?php

namespace App\Services\Access;

use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The signed-in user's workspace, role, and the projects that role may reach.
 *
 * It is resolved from the database on every request, so role changes and removals apply immediately.
 */
class WorkspaceAccess
{
    public const ManageWorkspace = 'workspace.manage';

    public const ManageTeam = 'team.manage';

    public const CreateProjects = 'projects.create';

    public const EditTracking = 'tracking.edit';

    public const ViewResults = 'results.view';

    /** @var array<string, list<Role>> */
    private const Abilities = [
        self::ManageWorkspace => [Role::Owner],
        self::ManageTeam => [Role::Owner, Role::Administrator],
        self::CreateProjects => [Role::Owner, Role::Administrator, Role::Editor],
        self::EditTracking => [Role::Owner, Role::Administrator, Role::Editor],
        self::ViewResults => [Role::Owner, Role::Administrator, Role::Editor, Role::Analyst],
    ];

    /**
     * @param  list<int>|null  $siteIds  Accessible project ids, or null when every project is accessible.
     */
    public function __construct(
        public readonly object $org,
        public readonly int $membershipId,
        public readonly int $userId,
        public readonly Role $role,
        private readonly ?array $siteIds,
    ) {}

    public static function forUser(int $userId): ?self
    {
        $membership = DB::table('memberships')->where('user_id', $userId)->orderBy('id')->first();
        if (! $membership) {
            return null;
        }
        $org = DB::table('organizations')->where('id', $membership->organization_id)->first();
        if (! $org) {
            return null;
        }
        $role = Role::fromStored($membership->role);
        $siteIds = null;
        if (! $role->seesAllProjects() && $membership->project_access !== 'all') {
            $siteIds = DB::table('membership_sites')->join('sites', 'sites.id', '=', 'membership_sites.site_id')
                ->where('membership_sites.membership_id', $membership->id)->where('sites.organization_id', $org->id)
                ->pluck('sites.id')->map(fn ($id) => (int) $id)->all();
        }

        return new self($org, (int) $membership->id, $userId, $role, $siteIds);
    }

    public function can(string $ability): bool
    {
        return in_array($this->role, self::Abilities[$ability] ?? [], true);
    }

    /**
     * Whether access is limited to selected projects.
     */
    public function isRestricted(): bool
    {
        return $this->siteIds !== null;
    }

    /**
     * A query for the projects this member may reach.
     */
    public function sites(): Builder
    {
        return DB::table('sites')->tap($this->scopeSites());
    }

    /**
     * A constraint limiting a query to this workspace and to the member's accessible projects.
     *
     * @return Closure(Builder): void
     */
    public function scopeSites(string $siteColumn = 'sites.id', string $organizationColumn = 'sites.organization_id'): Closure
    {
        return function (Builder $query) use ($siteColumn, $organizationColumn): void {
            $query->where($organizationColumn, $this->org->id);
            if ($this->siteIds !== null) {
                $query->whereIn($siteColumn, $this->siteIds);
            }
        };
    }

    /**
     * Let a member with selected-project access reach a project they just created.
     */
    public function grantSite(int $siteId): void
    {
        if ($this->siteIds !== null) {
            DB::table('membership_sites')->insertOrIgnore(['membership_id' => $this->membershipId, 'site_id' => $siteId, 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
