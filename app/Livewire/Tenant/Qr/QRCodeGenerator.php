<?php

namespace App\Livewire\Tenant\Qr;

use App\Enums\Campaign\CampaignStatus;
use App\Enums\Qr\QrCodeType;
use App\Enums\Restaurant\TableStatus;
use App\Enums\Tenancy\BranchStatus;
use App\Exceptions\Billing\QuotaExceeded;
use App\Exceptions\Billing\SubscriptionRestricted;
use App\Exceptions\Qr\QrRuleViolation;
use App\Livewire\Concerns\TenantAware;
use App\Models\Campaign\Campaign;
use App\Models\Qr\QrCode;
use App\Models\Restaurant\RestaurantTable;
use App\Models\Tenancy\Branch;
use App\Services\Billing\FeatureAccessService;
use App\Services\Loyalty\LoyaltyProgramService;
use App\Services\Qr\QRCodeExportService;
use App\Services\Qr\QRCodeService;
use App\Services\Qr\QrDesign;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * SRS §10.3 QRCodeGenerator (ADR-0017, ADR-0018 §16): choose what the code opens (restaurant,
 * branch, table or offer; later types are shown as "coming later"), name and design, with a live preview of
 * the printed code. The destination of an existing code is fixed; only name and design change.
 * Every action re-checks QrCodePolicy and goes through QRCodeService.
 */
class QRCodeGenerator extends Component
{
    use TenantAware;

    #[Locked]
    public ?string $codePublicId = null;

    #[Locked]
    public string $previewToken = '';

    public string $type = 'table';

    public string $branch = '';

    public string $table = '';

    public string $campaign = '';

    public string $name = '';

    public string $foreground = '#000000';

    public bool $logo = true;

    public string $label = '';

    public bool $caption = true;

    public function mount(?QrCode $code = null): void
    {
        if ($code !== null) {
            Gate::authorize('update', $code);
            $design = QrDesign::fromStored($code->design_settings);
            $this->codePublicId = $code->public_id;
            $this->type = $code->type->value;
            $this->branch = (string) $code->branch?->public_id;
            $this->table = (string) $code->table?->public_id;
            $this->name = $code->name;
            [$this->foreground, $this->logo, $this->label, $this->caption] = [$design->foreground, $design->logo, (string) $design->label, $design->caption];

            return;
        }

        Gate::authorize('create', QrCode::class);
        $this->previewToken = QRCodeService::token();
        $this->branch = (string) $this->branches()->first()?->public_id;
        if ($this->branch === '' || ! Gate::allows('create', [QrCode::class, QrCodeType::Table, $this->selectedBranch()])) {
            $this->type = QrCodeType::Restaurant->value;
        }
    }

    public function updatedBranch(): void
    {
        $this->table = '';
    }

    public function updatedType(): void
    {
        $this->resetValidation();
    }

    public function save(QRCodeService $codes): mixed
    {
        $tenant = app(TenantContext::class)->tenantOrFail('save QR code');
        $design = ['foreground' => $this->foreground, 'logo' => $this->logo, 'label' => $this->label, 'caption' => $this->caption];

        try {
            if ($this->codePublicId !== null) {
                $code = $this->existing();
                Gate::authorize('update', $code);
                $codes->update($code, ['name' => $this->name, 'design' => $design], auth()->user());
                session()->flash('status', __('QR code saved. Printed copies keep working.'));
            } else {
                $type = QrCodeType::tryFrom($this->type);
                abort_unless($type !== null && Gate::allows('create', [QrCode::class, $type, $type->needsBranch() ? $this->selectedBranch() : null]), 403);
                $codes->generate([
                    'type' => $this->type,
                    'name' => $this->name,
                    'branch' => $type->needsBranch() ? $this->branch : null,
                    'table' => $type === QrCodeType::Table ? $this->table : null,
                    'campaign' => $type === QrCodeType::Campaign ? $this->campaign : null,
                    'design' => $design,
                ], auth()->user());
                session()->flash('status', __('QR code created. Download it to print.'));
            }
        } catch (QrRuleViolation $e) {
            $this->addError($e->field ?? 'name', $e->getMessage());

            return null;
        } catch (QuotaExceeded|SubscriptionRestricted $e) {
            $this->addError('type', $e->getMessage());

            return null;
        }

        return $this->redirectRoute('tenant.qr-codes.index', $tenant, navigate: false);
    }

    public function render(QRCodeExportService $exports): View
    {
        $branches = $this->branches();
        $selected = $this->selectedBranch();
        $tables = $selected !== null
            ? RestaurantTable::query()->where('branch_id', $selected->id)->where('status', TableStatus::Active->value)->orderBy('table_number')->get()
            : new Collection;

        return view('livewire.tenant.qr.qr-code-generator', [
            'types' => QrCodeType::cases(),
            'campaigns' => $this->campaigns(),
            'loyaltyAllowed' => app(LoyaltyProgramService::class)->planAllows(app(TenantContext::class)->tenantOrFail('QR loyalty')),
            'branches' => $branches,
            'tables' => $tables,
            'existing' => $this->codePublicId !== null ? $this->existing() : null,
            'preview' => $this->preview($exports, $selected, $tables),
        ]);
    }

    /** Inline SVG of the code as it will print; invalid design input shows the error instead. */
    private function preview(QRCodeExportService $exports, ?Branch $branch, Collection $tables): ?string
    {
        $this->resetErrorBag('design.foreground');
        $this->resetErrorBag('design.label');

        try {
            $design = QrDesign::fromInput(['foreground' => $this->foreground, 'logo' => $this->logo, 'label' => $this->label, 'caption' => $this->caption]);
        } catch (QrRuleViolation $e) {
            $this->addError((string) $e->field, $e->getMessage());

            return null;
        }

        $code = $this->codePublicId !== null ? $this->existing() : new QrCode;
        if ($this->codePublicId === null) {
            $type = QrCodeType::tryFrom($this->type) ?? QrCodeType::Restaurant;
            $code->forceFill(['public_token' => $this->previewToken, 'type' => $type, 'name' => $this->name ?: __('Preview')]);
            $code->setRelation('branch', $type->needsBranch() ? $branch : null);
            $code->setRelation('table', $type === QrCodeType::Table ? $tables->firstWhere('public_id', $this->table) : null);
        }
        $code->design_settings = $design->toArray();

        return preg_replace('/^<\?xml[^>]*>\s*/', '', $exports->svg($code));
    }

    /**
     * Offers a code can open (ADR-0018 §16): not ended or archived, plan includes campaigns,
     * and the member manages the whole restaurant (an offer may run at several branches).
     *
     * @return Collection<int, Campaign>
     */
    private function campaigns(): Collection
    {
        $tenant = app(TenantContext::class)->tenantOrFail('QR campaigns');
        if (! app(FeatureAccessService::class)->enabled($tenant, 'campaigns.enabled') || ! Gate::allows('create', [QrCode::class, QrCodeType::Campaign, null])) {
            return new Collection;
        }

        return Campaign::query()->whereIn('status', [CampaignStatus::Draft->value, ...CampaignStatus::countedValues()])->orderBy('name')->get();
    }

    private function existing(): QrCode
    {
        return QrCode::query()->with(['branch', 'table', 'campaign'])->where('public_id', (string) $this->codePublicId)->firstOrFail();
    }

    /**
     * Active branches the member may create codes for.
     *
     * @return Collection<int, Branch>
     */
    /** @return Collection<int, Branch> */
    private function branches(): Collection
    {
        $ids = Gate::getPolicyFor(QrCode::class)->visibleBranchIds(auth()->user());

        return Branch::query()->where('status', BranchStatus::Active->value)
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids ?: [0]))->orderBy('name')->get();
    }

    private function selectedBranch(): ?Branch
    {
        return $this->branch === '' ? null : $this->branches()->firstWhere('public_id', $this->branch);
    }
}
