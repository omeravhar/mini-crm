@extends('layouts.crm')

@section('pageTitle', 'Lead Pipeline')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <div class="text-uppercase text-primary small fw-bold">Sales workspace</div>
            <h1 class="h2 mb-1">Lead Pipeline</h1>
            <p class="text-muted mb-0">Move opportunities forward and see ownership and follow-ups at a glance.</p>
        </div>
        @if (auth()->user()->isAdmin())
            <a href="{{ route('admin.leads.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>New lead</a>
        @endif
    </div>

    <div class="kanban-board">
        @foreach ($statuses as $status)
            @php $columnLeads = $leadsByStatus->get($status->slug, collect()); @endphp
            <section class="kanban-column">
                <div class="kanban-column__header">
                    <div><span class="kanban-dot {{ $status->badge_class ?? '' }}"></span><strong>{{ $statusLabels[$status->slug] ?? $status->name }}</strong></div>
                    <span class="badge rounded-pill text-bg-light border">{{ $columnLeads->count() }}</span>
                </div>
                <div class="kanban-dropzone" data-status="{{ $status->slug }}">
                    @forelse ($columnLeads as $lead)
                        <article class="kanban-card" draggable="true" data-lead-id="{{ $lead->id }}" data-current-status="{{ $lead->status }}">
                            <div class="d-flex justify-content-between gap-2">
                                <a href="{{ route('leads.show', $lead) }}" class="fw-semibold text-decoration-none text-dark">{{ $lead->full_name ?: 'Unnamed lead' }}</a>
                                <span class="badge rounded-pill {{ $lead->priority === 'high' ? 'text-bg-danger' : ($lead->priority === 'low' ? 'text-bg-light border' : 'text-bg-warning') }}">{{ ucfirst($lead->priority) }}</span>
                            </div>
                            <div class="small text-muted mt-1">{{ $lead->company ?: ($lead->email ?: 'No company') }}</div>
                            <div class="kanban-card__footer mt-3">
                                <span><i class="bi bi-person me-1"></i>{{ $lead->owner?->name ?: 'Unassigned' }}</span>
                                <span>{{ $lead->formatted_follow_up ?: 'No follow-up' }}</span>
                            </div>
                        </article>
                    @empty
                        <div class="kanban-empty">Drop leads here</div>
                    @endforelse
                </div>
            </section>
        @endforeach
    </div>
</div>

<style>
    .kanban-board { display:flex; gap:1rem; overflow-x:auto; align-items:flex-start; padding-bottom:1rem; }
    .kanban-column { flex:0 0 min(21rem, 86vw); background:#eef2f7; border-radius:1rem; padding:.75rem; min-height:32rem; }
    .kanban-column__header { display:flex; justify-content:space-between; align-items:center; padding:.5rem .35rem .8rem; }
    .kanban-dot { display:inline-block; width:.65rem; height:.65rem; border-radius:50%; margin-inline-end:.45rem; background:#94a3b8; vertical-align:middle; }
    .kanban-dot.text-bg-primary { background:#0d6efd; }.kanban-dot.text-bg-info { background:#0dcaf0; }.kanban-dot.text-bg-warning { background:#ffc107; }.kanban-dot.text-bg-success { background:#198754; }.kanban-dot.text-bg-danger { background:#dc3545; }
    .kanban-dropzone { min-height:27rem; display:grid; gap:.7rem; align-content:start; padding:.15rem; border-radius:.75rem; transition:background .15s; }
    .kanban-dropzone.is-over { background:rgba(13,110,253,.1); outline:2px dashed #86b7fe; }
    .kanban-card { background:#fff; border:1px solid #e2e8f0; border-radius:.8rem; padding:.9rem; box-shadow:0 5px 15px rgba(15,23,42,.06); cursor:grab; }
    .kanban-card:active { cursor:grabbing; }.kanban-card.is-dragging { opacity:.45; }.kanban-card__footer { display:flex; justify-content:space-between; gap:.5rem; color:#64748b; font-size:.72rem; }
    .kanban-empty { border:1px dashed #cbd5e1; border-radius:.7rem; color:#94a3b8; text-align:center; padding:2rem .5rem; font-size:.85rem; }
</style>
<script>
document.querySelectorAll('[data-lead-id]').forEach(card => card.addEventListener('dragstart', event => {
    event.dataTransfer.setData('text/plain', card.dataset.leadId); card.classList.add('is-dragging');
}));
document.querySelectorAll('[data-lead-id]').forEach(card => card.addEventListener('dragend', () => card.classList.remove('is-dragging')));
document.querySelectorAll('[data-status]').forEach(zone => {
    zone.addEventListener('dragover', event => { event.preventDefault(); zone.classList.add('is-over'); });
    zone.addEventListener('dragleave', () => zone.classList.remove('is-over'));
    zone.addEventListener('drop', async event => {
        event.preventDefault(); zone.classList.remove('is-over');
        const leadId = event.dataTransfer.getData('text/plain');
        const card = document.querySelector(`[data-lead-id="${leadId}"]`);
        if (!card || card.dataset.currentStatus === zone.dataset.status) return;
        const body = new URLSearchParams({ _token: document.querySelector('meta[name="csrf-token"]').content, status: zone.dataset.status });
        const response = await fetch(`/leads/${leadId}/quick-update`, { method:'POST', headers:{'Accept':'application/json','Content-Type':'application/x-www-form-urlencoded'}, body });
        if (response.ok) window.location.reload(); else alert('Could not update the lead status.');
    });
});
</script>
@endsection
