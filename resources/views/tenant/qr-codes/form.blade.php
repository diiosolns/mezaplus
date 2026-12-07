@extends('layouts.tenant')
@section('title', $code ? $code->name : __('New QR code'))
@section('content')
<livewire:tenant.qr.qr-code-generator :code="$code" />
@endsection
