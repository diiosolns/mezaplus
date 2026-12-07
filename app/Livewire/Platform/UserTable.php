<?php

namespace App\Livewire\Platform;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Platform user list (SRS §03 platform operations: users). Authorized on every request. */
class UserTable extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: false)]
    public bool $staffOnly = false;

    public function boot(): void
    {
        $this->authorize('viewAny', User::class);
    }

    public function updated(): void
    {
        $this->validate([
            'search' => ['string', 'max:100'],
            'status' => ['nullable', Rule::enum(UserStatus::class)],
        ]);
        $this->resetPage();
    }

    public function render(): View
    {
        $status = UserStatus::tryFrom($this->status);
        $search = trim(mb_substr($this->search, 0, 100));

        $users = User::query()
            ->with('platformRoles:id,code,name')
            ->withCount('memberships')
            ->when($status, fn (Builder $q) => $q->where('status', $status->value))
            ->when($this->staffOnly, fn (Builder $q) => $q->whereHas('platformRoles'))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn (Builder $w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like));
            })
            ->latest('created_at')->latest('id')
            ->paginate(20);

        return view('livewire.platform.user-table', ['users' => $users, 'statuses' => UserStatus::cases()]);
    }
}
