<?php

namespace App\Livewire\Tenant;

use App\Enums\Restaurant\BrandFont;
use App\Enums\Restaurant\BrandLayout;
use App\Enums\Restaurant\BrandTheme;
use App\Exceptions\Restaurant\RestaurantRuleViolation;
use App\Livewire\Concerns\TenantAware;
use App\Models\Restaurant\RestaurantBranding;
use App\Services\Restaurant\BrandingService;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;

/**
 * SRS §10.3 BrandingEditor: colours, theme, layout and font with a live mobile preview
 * (ADR-0015). Every action re-checks branding.manage and the tenant (TenantAware); values
 * are validated against the allowlists before they reach the preview or the database.
 * Advanced fields are read-only without branding.advanced.
 */
class BrandingEditor extends Component
{
    use TenantAware;

    public string $primary_color = '';

    public string $secondary_color = '';

    public string $theme = '';

    public string $layout = '';

    public string $font = '';

    public function mount(BrandingService $branding): void
    {
        $this->authorize('branding.manage');
        $this->fillFrom($branding->branding());
    }

    /** @return array<string, list<mixed>> */
    protected function rules(): array
    {
        return [
            'primary_color' => ['required', 'string', 'regex:/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'],
            'secondary_color' => ['nullable', 'string', 'regex:/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'],
            'theme' => ['required', Rule::enum(BrandTheme::class)],
            'layout' => ['required', Rule::enum(BrandLayout::class)],
            'font' => ['required', Rule::enum(BrandFont::class)],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'primary_color.regex' => __('Enter a colour as #RRGGBB.'),
            'secondary_color.regex' => __('Enter a colour as #RRGGBB.'),
        ];
    }

    public function updated(string $property): void
    {
        $this->authorize('branding.manage');
        $this->validateOnly($property);
    }

    public function save(BrandingService $branding): void
    {
        $this->authorize('branding.manage');
        $data = $this->validate();

        try {
            $saved = $branding->update($data, auth()->user());
        } catch (RestaurantRuleViolation $e) {
            $this->addError($e->field ?? 'primary_color', $e->getMessage());

            return;
        }

        $this->fillFrom($saved);
        session()->flash('status', __('Branding saved.'));
        $this->dispatch('branding-saved');
    }

    public function resetToSaved(BrandingService $branding): void
    {
        $this->authorize('branding.manage');
        $this->resetValidation();
        $this->fillFrom($branding->branding());
    }

    public function render(BrandingService $branding): View
    {
        $advanced = $branding->advancedEnabled();
        $saved = $branding->branding();
        $draft = (new RestaurantBranding)->forceFill([
            'primary_color' => $this->safeColor($this->primary_color) ?? $saved->primary_color,
            'secondary_color' => $this->safeColor($this->secondary_color),
            'theme' => BrandTheme::tryFrom($this->theme) ?? $saved->theme,
            'layout' => BrandLayout::tryFrom($this->layout) ?? $saved->layout,
            'font' => BrandFont::tryFrom($this->font) ?? $saved->font,
        ]);
        $preview = $branding->build($draft, $advanced);

        return view('livewire.tenant.branding-editor', [
            'preview' => $preview,
            'tenant' => $this->tenant(),
            'advanced' => $advanced,
            'contrast' => BrandingService::contrast($preview->primaryColor, $preview->onPrimaryColor),
            'themes' => BrandTheme::cases(),
            'layouts' => BrandLayout::cases(),
            'fonts' => BrandFont::cases(),
        ]);
    }

    private function fillFrom(RestaurantBranding $branding): void
    {
        $this->primary_color = $branding->primary_color;
        $this->secondary_color = (string) $branding->secondary_color;
        $this->theme = $branding->theme->value;
        $this->layout = $branding->layout->value;
        $this->font = $branding->font->value;
    }

    private function safeColor(string $value): ?string
    {
        try {
            return trim($value) === '' ? null : BrandingService::color($value, 'color');
        } catch (RestaurantRuleViolation) {
            return null;
        }
    }
}
