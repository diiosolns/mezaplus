{{-- Privacy notice summary (ADR-0019 §7–8). The version is recorded with each consent. --}}
<details class="mt-4" id="privacy">
    <summary class="fw-medium">{{ __('Privacy notice') }} <span class="small text-secondary">({{ __('version :version', ['version' => config('customers.policy_version')]) }})</span></summary>
    <div class="small text-secondary mt-2">
        <p>{{ __(':restaurant uses MezaPlus to run its menu, offers and visits. If you create an account, the restaurant keeps:', ['restaurant' => $tenant->name]) }}</p>
        <ul>
            <li>{{ __('your phone number or email address, to send you sign-in codes and recognise you (stored encrypted);') }}</li>
            <li>{{ __('your name and birthday (month and day) if you give them;') }}</li>
            <li>{{ __('the visits staff record with your receipt number and amount, and the vouchers you claim;') }}</li>
            <li>{{ __('your choices about personal offers, with the date and the version of this notice.') }}</li>
        </ul>
        <p>{{ __('We do not ask for ID numbers and we do not sell your data. Only this restaurant can see your account; other restaurants on MezaPlus cannot.') }}</p>
        <p>{{ __('Personal offers (welcome, birthday and offers for returning customers) are optional and you can turn them off at any time. You can download your data or delete your account in My account. Accounts not used for :months months are deleted automatically.', ['months' => (int) (config('customers.retention.inactive_months') ?: 24)]) }}</p>
        <p class="mb-0">{{ __('Browsing the menu never needs an account.') }}</p>
    </div>
</details>
