@extends('layouts.crm')

@section('pageTitle', $lead->full_name ?: __('Lead'))

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <a href="{{ url()->previous() }}" class="text-decoration-none small">&larr; {{ __('Back') }}</a>
            <h1 class="h3 mb-1 mt-2">{{ $lead->full_name ?: __('Unnamed lead') }}</h1>
            <div class="text-muted">{{ $lead->company ?: __('No company') }}</div>
        </div>
        <a href="{{ route('leads.edit', $lead) }}" class="btn btn-primary"><i class="bi bi-pencil me-1"></i>{{ __('Edit lead') }}</a>
    </div>

    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body">
                    <h2 class="h5 mb-3">{{ __('Lead overview') }}</h2>
                    <div class="row g-3">
                        <div class="col-md-6"><div class="text-muted small">{{ __('Email') }}</div><a href="mailto:{{ $lead->email }}">{{ $lead->email ?: '—' }}</a></div>
                        <div class="col-md-6"><div class="text-muted small">{{ __('Phone') }}</div><a href="tel:{{ $lead->phone }}">{{ $lead->phone ?: '—' }}</a></div>
                        <div class="col-md-4"><div class="text-muted small">{{ __('Status') }}</div><strong>{{ $statusLabels[$lead->status] ?? ucfirst((string) $lead->status) }}</strong></div>
                        <div class="col-md-4"><div class="text-muted small">{{ __('Priority') }}</div><strong>{{ ucfirst((string) $lead->priority) }}</strong></div>
                        <div class="col-md-4"><div class="text-muted small">{{ __('Expected value') }}</div><strong>{{ $lead->expected_value !== null ? number_format((float) $lead->expected_value, 2) : '—' }}</strong></div>
                    </div>
                </div>
            </div>
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <h2 class="h5">{{ __('Notes') }}</h2>
                    <p class="mb-0" style="white-space: pre-wrap">{{ $lead->notes ?: __('No notes yet.') }}</p>
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <h2 class="h5 mb-3">{{ __('Next action') }}</h2>
                    <div class="mb-3"><div class="text-muted small">{{ __('Follow-up') }}</div><strong>{{ $lead->formatted_follow_up ?: __('Not scheduled') }}</strong></div>
                    <div class="mb-3"><div class="text-muted small">{{ __('Owner') }}</div><strong>{{ $lead->owner?->name ?: __('Unassigned') }}</strong></div>
                    <div><div class="text-muted small">{{ __('Source') }}</div><strong>{{ $lead->source ?: '—' }}</strong></div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
