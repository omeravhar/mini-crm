<div class="nav nav-pills flex-column gap-2">
    <a class="nav-link @if(request()->routeIs('dashboard')) active @endif" href="{{ route('dashboard') }}">
        <i class="bi bi-house-door me-2"></i>{{ __('לוח בקרה') }}
    </a>
    <a class="nav-link @if(request()->routeIs('leads.my')) active @endif" href="{{ route('leads.my') }}">
        <i class="bi bi-tags me-2"></i>{{ __('הלידים שלי') }}
    </a>
    <a class="nav-link @if(request()->routeIs('leads.kanban')) active @endif" href="{{ route('leads.kanban') }}">
        <i class="bi bi-kanban me-2"></i>Pipeline
    </a>
    <a class="nav-link @if(request()->routeIs('customers.*')) active @endif" href="{{ route('customers.index') }}">
        <i class="bi bi-people me-2"></i>{{ __('לקוחות') }}
    </a>
    <a class="nav-link @if(request()->routeIs('leads.archive') || request()->routeIs('admin.leads.archive')) active @endif" href="{{ route('leads.archive') }}">
        <i class="bi bi-archive me-2"></i>{{ __('ארכיון לידים') }}
    </a>

    @if (auth()->user()->isAdmin())
        <hr>
        <div class="text-muted small fw-semibold mb-1">{{ __('ניהול') }}</div>
        <a class="nav-link @if(request()->routeIs('admin.leads.create')) active @endif" href="{{ route('admin.leads.create') }}">
            <i class="bi bi-plus-square me-2"></i>{{ __('ליד חדש') }}
        </a>
        <a class="nav-link @if(request()->routeIs('admin.leads.index')) active @endif" href="{{ route('admin.leads.index') }}">
            <i class="bi bi-list-ul me-2"></i>{{ __('כל הלידים') }}
        </a>
        <a class="nav-link @if(request()->routeIs('admin.lead-statuses.*')) active @endif" href="{{ route('admin.lead-statuses.index') }}">
            <i class="bi bi-ui-checks-grid me-2"></i>{{ __('סטטוסים') }}
        </a>
        <a class="nav-link @if(request()->routeIs('admin.analytics.*')) active @endif" href="{{ route('admin.analytics.index') }}">
            <i class="bi bi-graph-up-arrow me-2"></i>{{ __('אנליטיקה ניהולית') }}
        </a>
        <a class="nav-link @if(request()->routeIs('admin.auth-activity.*')) active @endif" href="{{ route('admin.auth-activity.index') }}">
            <i class="bi bi-shield-check me-2"></i>{{ __('לוגי התחברות') }}
        </a>
        <a class="nav-link @if(request()->routeIs('admin.integrations.*')) active @endif" href="{{ route('admin.integrations.index') }}">
            <i class="bi bi-plug me-2"></i>{{ __('אינטגרציות ולוגים') }}
        </a>
        <a class="nav-link @if(request()->routeIs('admin.users.*')) active @endif" href="{{ route('admin.users.index') }}">
            <i class="bi bi-person-gear me-2"></i>{{ __('משתמשי המערכת') }}
        </a>
    @endif
</div>
