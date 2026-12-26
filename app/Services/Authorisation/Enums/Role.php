<?php

namespace App\Services\Authorisation\Enums;

use App\Enums\Traits\HasLabels;

enum Role: string
{
    use HasLabels;

    case SuperAdmin = 'super-admin';
    case Admin = 'admin';
    case Editor = 'editor';
    case Viewer = 'viewer';

    /**
     * How senior the role is: the higher, the more senior
     */
    public function level(): int
    {
        return match ($this) {
            self::SuperAdmin => 4,
            self::Admin => 3,
            self::Editor => 2,
            self::Viewer => 1,
        };
    }

    /**
     * Whether someone with this role can manage people with the other role (null for no role), and
     * give it to them. Only roles below their own, except that Super Admins can manage each other.
     */
    public function canManage(?self $other): bool
    {
        return $this === self::SuperAdmin || $this->level() > ($other?->level() ?? 0);
    }
}
