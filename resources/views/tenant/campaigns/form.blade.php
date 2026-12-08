@extends('layouts.tenant')
@section('title', $campaign ? $campaign->name : __('New campaign'))
@section('content')
<livewire:tenant.campaign.campaign-builder :campaign="$campaign" />
@endsection
