@extends('layouts.tenant')
@section('title', $program ? $program->name : __('New loyalty programme'))
@section('content')
<livewire:tenant.loyalty.loyalty-program-builder :program="$program" />
@endsection
