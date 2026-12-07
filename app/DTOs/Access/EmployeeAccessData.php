<?php

namespace App\DTOs\Access;

use App\Enums\Access\BranchScope;

/** Roles and branch scope to give a membership (validated input; re-checked by AccessAuthority). */
final readonly class EmployeeAccessData
{
    /**
     * @param  list<int>  $roleIds
     * @param  list<int>  $branchIds
     */
    public function __construct(
        public array $roleIds,
        public BranchScope $branchScope,
        public array $branchIds,
    ) {}

    /** @param  array<string, mixed>  $input  validated input with role_ids, branch_scope, branch_ids */
    public static function fromInput(array $input): self
    {
        $scope = BranchScope::from((string) $input['branch_scope']);

        return new self(
            roleIds: array_values(array_unique(array_map('intval', (array) ($input['role_ids'] ?? [])))),
            branchScope: $scope,
            branchIds: $scope === BranchScope::All ? [] : array_values(array_unique(array_map('intval', (array) ($input['branch_ids'] ?? [])))),
        );
    }
}
