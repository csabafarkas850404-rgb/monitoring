@if ($entries->isEmpty())
    <p class="mb-0 text-muted">{{ __('admin.audit_logs.no_entries') }}</p>
@else
    <div class="table-responsive">
        <table class="table align-middle">
            <thead>
                <tr>
                    <th scope="col">{{ __('admin.audit_logs.date') }}</th>
                    @if($typeLabels ?? null)
                        <th scope="col">{{ __('admin.audit_logs.type') }}</th>
                    @endif
                    @if($showRecordId ?? false)
                        <th scope="col">{{ __('admin.audit_logs.record_id') }}</th>
                    @endif
                    <th scope="col">{{ __('admin.audit_logs.event') }}</th>
                    <th scope="col">{{ __('admin.audit_logs.user_id') }}</th>
                    <th scope="col">{{ __('admin.audit_logs.ip') }}</th>
                    <th scope="col">{{ __('admin.audit_logs.source') }}</th>
                    <th scope="col">{{ __('admin.audit_logs.old_values') }}</th>
                    <th scope="col">{{ __('admin.audit_logs.new_values') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($entries as $entry)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($entry->created_at)->format('Y.m.d. H:i:s.v') }}</td>
                        @if($typeLabels ?? null)
                            <td>{{ $typeLabels[$entry->auditable_type] ?? $entry->auditable_type }}</td>
                        @endif
                        @if($showRecordId ?? false)
                            <td>{{ $entry->auditable_id }}</td>
                        @endif
                        <td>{{ $entry->event }}</td>
                        <td>
                            {{ $entry->user_id ?? '-' }}
                            @if ($entry->impersonator_id)
                                <div class="small text-danger">{{ __('admin.audit_logs.impersonated_by', ['id' => $entry->impersonator_id]) }}</div>
                            @endif
                        </td>
                        <td>
                            {{ $entry->ip_address ?? '-' }}
                            @if ($entry->user_agent)
                                <div class="small text-muted text-break" title="{{ $entry->user_agent }}">{{ \Illuminate\Support\Str::limit($entry->user_agent, 60) }}</div>
                            @endif
                        </td>
                        <td>
                            <span class="text-break">{{ $entry->source ?? '-' }}</span>
                            @if ($entry->trace_id)
                                <div class="small text-muted">{{ __('admin.audit_logs.trace_id') }}: <code class="small">{{ $entry->trace_id }}</code></div>
                            @endif
                        </td>
                        <td><code class="small">{{ json_encode($entry->old_values, JSON_UNESCAPED_UNICODE) }}</code></td>
                        <td><code class="small">{{ json_encode($entry->new_values, JSON_UNESCAPED_UNICODE) }}</code></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if ($entries->hasPages())
        {{ $entries->onEachSide(1)->links('pagination::bootstrap-5') }}
    @endif
@endif
