<?php

namespace App\Services\Access;

enum Role: string
{
    case Owner = 'owner';
    case Administrator = 'admin';
    case Editor = 'editor';
    case Analyst = 'analyst';

    /**
     * Resolve a stored role, falling back to the least privileged role for unknown values.
     */
    public static function fromStored(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::Analyst;
    }

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Administrator => 'Administrator',
            self::Editor => 'Editor',
            self::Analyst => 'Analyst',
        };
    }

    public function summary(): string
    {
        return match ($this) {
            self::Owner => 'Full access, including workspace settings and assigning Administrators.',
            self::Administrator => 'Manages projects, tracking, reports, and Editors and Analysts.',
            self::Editor => 'Creates and edits assigned projects, keywords, competitors, AI prompts, and reports.',
            self::Analyst => 'Views assigned projects and downloads reports and exports.',
        };
    }

    /**
     * Whether this role always sees every project in the workspace.
     */
    public function seesAllProjects(): bool
    {
        return $this === self::Owner || $this === self::Administrator;
    }

    /**
     * Roles this role may invite, edit, or remove, and may assign to others.
     *
     * @return list<self>
     */
    public function manageableRoles(): array
    {
        return match ($this) {
            self::Owner => [self::Owner, self::Administrator, self::Editor, self::Analyst],
            self::Administrator => [self::Editor, self::Analyst],
            default => [],
        };
    }

    public function canManage(self $other): bool
    {
        return in_array($other, $this->manageableRoles(), true);
    }
}
