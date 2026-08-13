@extends('layouts.crm')

@php
    $roleLabels = [
        'admin' => __('מנהל'),
        'editor' => __('עורך'),
        'viewer' => __('צופה'),
    ];
@endphp

@section('pageTitle', __('משתמשי המערכת'))
@section('pageSubtitle', __('יצירה, עדכון ומחיקה של משתמשי EasyCRM'))

@section('pageActions')
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createUserModal">{{ __('הוספת משתמש') }}</button>
@endsection

@section('content')
    <div class="card shadow-sm border-0">
        <div class="card-body">
            <div class="table-responsive d-none d-lg-block">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>{{ __('שם') }}</th>
                            <th>{{ __('דוא"ל') }}</th>
                            <th>{{ __('field.role') }}</th>
                            <th>{{ __('לידים') }}</th>
                            <th>{{ __('לקוחות') }}</th>
                            <th class="text-end">{{ __('פעולות') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($users as $userModel)
                            <tr>
                                <td>{{ $userModel->id }}</td>
                                <td>{{ $userModel->name }}</td>
                                <td>{{ $userModel->email }}</td>
                                <td><span class="badge text-bg-secondary">{{ $roleLabels[$userModel->role] ?? $userModel->role }}</span></td>
                                <td>{{ $userModel->owned_leads_count }}</td>
                                <td>{{ $userModel->customers_count }}</td>
                                <td class="text-end">
                                    <div class="icon-action-group">
                                        <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editUserModal{{ $userModel->id }}" title="{{ __('עריכה') }}" aria-label="{{ __('עריכה') }}"><i class="bi bi-pencil-square icon-action-icon" aria-hidden="true"></i><span class="visually-hidden">{{ __('עריכה') }}</span></button>
                                        @if (! auth()->user()->is($userModel))
                                            <form method="POST" action="{{ route('admin.users.destroy', $userModel) }}" onsubmit="return confirm(@json(__('למחוק את המשתמש הזה?')));">
                                                @csrf
                                                @method('DELETE')
                                                <button class="btn btn-sm btn-outline-danger" type="submit" title="{{ __('מחיקה') }}" aria-label="{{ __('מחיקה') }}"><i class="bi bi-trash3 icon-action-icon" aria-hidden="true"></i><span class="visually-hidden">{{ __('מחיקה') }}</span></button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">{{ __('לא נמצאו משתמשים.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="d-grid gap-3 d-lg-none">
                @forelse ($users as $userModel)
                    <div class="card mobile-record-card">
                        <div class="card-body d-grid gap-3">
                            <div class="d-flex justify-content-between align-items-start gap-3">
                                <div>
                                    <div class="fw-semibold">{{ $userModel->name }}</div>
                                    <div class="mobile-record-meta">{{ $userModel->email }}</div>
                                </div>
                                <span class="badge text-bg-secondary">{{ $roleLabels[$userModel->role] ?? $userModel->role }}</span>
                            </div>

                            <div class="row g-3">
                                <div class="col-6">
                                    <div class="small text-muted mb-1">{{ __('לידים') }}</div>
                                    <div class="fw-semibold">{{ $userModel->owned_leads_count }}</div>
                                </div>
                                <div class="col-6">
                                    <div class="small text-muted mb-1">{{ __('לקוחות') }}</div>
                                    <div class="fw-semibold">{{ $userModel->customers_count }}</div>
                                </div>
                            </div>

                            <div class="icon-action-group table-action-group--mobile">
                                <button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editUserModal{{ $userModel->id }}" title="{{ __('עריכה') }}" aria-label="{{ __('עריכה') }}"><i class="bi bi-pencil-square icon-action-icon" aria-hidden="true"></i><span class="visually-hidden">{{ __('עריכה') }}</span></button>
                                @if (! auth()->user()->is($userModel))
                                    <form method="POST" action="{{ route('admin.users.destroy', $userModel) }}" onsubmit="return confirm(@json(__('למחוק את המשתמש הזה?')));">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-outline-danger w-100" type="submit" title="{{ __('מחיקה') }}" aria-label="{{ __('מחיקה') }}"><i class="bi bi-trash3 icon-action-icon" aria-hidden="true"></i><span class="visually-hidden">{{ __('מחיקה') }}</span></button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="card border-0 shadow-sm">
                        <div class="card-body text-center text-muted py-4">{{ __('לא נמצאו משתמשים.') }}</div>
                    </div>
                @endforelse
            </div>
        </div>
    </div>

    @foreach ($users as $userModel)
        <div class="modal fade" id="editUserModal{{ $userModel->id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form method="POST" action="{{ route('admin.users.update', $userModel) }}">
                        @csrf
                        @method('PUT')
                        <div class="modal-header">
                            <h5 class="modal-title">{{ __('עריכת משתמש') }}</h5>
                            <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            @include('partials.user-form-fields', ['userModel' => $userModel, 'prefix' => 'edit_user_' . $userModel->id])
                        </div>
                        <div class="modal-footer">
                            <button class="btn btn-secondary" type="button" data-bs-dismiss="modal">{{ __('ביטול') }}</button>
                            <button class="btn btn-primary" type="submit">{{ __('שמירת שינויים') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endforeach

    <div class="modal fade" id="createUserModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="{{ route('admin.users.store') }}">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">{{ __('הוספת משתמש') }}</h5>
                        <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        @include('partials.user-form-fields', ['userModel' => null, 'prefix' => 'create_user'])
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-secondary" type="button" data-bs-dismiss="modal">{{ __('ביטול') }}</button>
                        <button class="btn btn-primary" type="submit">{{ __('יצירת משתמש') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
