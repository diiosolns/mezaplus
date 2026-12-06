@if (session('status') && session('status') !== 'verification-link-sent')
    <div class="alert alert-success" role="status">{{ session('status') }}</div>
@endif
