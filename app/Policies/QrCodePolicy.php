<?php

namespace App\Policies;

use App\Enums\Qr\QrCodeType;
use App\Models\Qr\QrCode;
use App\Models\Tenancy\Branch;
use App\Models\User;
use App\Services\Access\TenantAccessService;
use App\Support\TenantContext;

/**
 * QR codes (SRS §08 qr_codes.*, ADR-0017 §6). A code for a branch or table needs the
 * permission for that branch; a whole-restaurant code needs all-branch scope. Members
 * limited to some branches therefore only see and manage their branches' codes.
 */
class QrCodePolicy
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantAccessService $access,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->access->can($user, 'qr_codes.view');
    }

    public function view(User $user, QrCode $code): bool
    {
        return $this->allowed($user, 'qr_codes.view', $code->branch);
    }

    /** $branch is the destination branch (null for a whole-restaurant code). */
    public function create(User $user, ?QrCodeType $type = null, ?Branch $branch = null): bool
    {
        if ($type === null) {
            return $this->access->can($user, 'qr_codes.create');
        }

        return $this->allowed($user, 'qr_codes.create', $type->needsBranch() ? $branch : null);
    }

    public function update(User $user, QrCode $code): bool
    {
        return $this->allowed($user, 'qr_codes.update', $code->branch);
    }

    public function download(User $user, QrCode $code): bool
    {
        return $this->allowed($user, 'qr_codes.download', $code->branch);
    }

    public function deactivate(User $user, QrCode $code): bool
    {
        return $this->allowed($user, 'qr_codes.deactivate', $code->branch);
    }

    public function downloadBranch(User $user, Branch $branch): bool
    {
        return $this->access->can($user, 'qr_codes.download', branch: $branch);
    }

    /**
     * Branch ids the member may see (null = every branch).
     *
     * @return list<int>|null
     */
    public function visibleBranchIds(User $user): ?array
    {
        $tenant = $this->context->tenant();
        $membership = $tenant !== null ? $this->access->membershipFor($user, $tenant) : null;

        return $membership === null ? [] : $this->access->branchIds($membership);
    }

    private function allowed(User $user, string $permission, ?Branch $branch): bool
    {
        if ($branch !== null) {
            return $this->access->can($user, $permission, branch: $branch);
        }

        return $this->access->can($user, $permission) && $this->visibleBranchIds($user) === null;
    }
}
