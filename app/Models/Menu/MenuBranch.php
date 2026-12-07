<?php

namespace App\Models\Menu;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** SRS §07.4 menu_branches. A menu without rows here is offered at every branch (ADR-0016). */
class MenuBranch extends Model
{
    use BelongsToTenant;
}
