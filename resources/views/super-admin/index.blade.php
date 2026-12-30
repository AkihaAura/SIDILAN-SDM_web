<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Super Admin - SIDILAN-SDM</title>
</head>
<body>
    <h1>Panel Super Admin — SIDILAN-SDM</h1>
    <p>
        Login sebagai: <strong>{{ auth()->user()->name }}</strong>
        (Email: {{ auth()->user()->email ?? '-' }} | Role: {{ auth()->user()->role }})
    </p>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit">Logout</button>
    </form>

    <hr>

    @if (session('status'))
        <p><strong>INFO:</strong> {{ session('status') }}</p>
    @endif

    @if ($errors->any())
        <div role="alert">
            <strong>ERROR:</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <h2>Tambah Layanan Baru</h2>
    <form method="POST" action="{{ route('super_admin.services.store') }}">
        @csrf
        <input type="text" name="code" placeholder="Kode (mis. MUTASI_ASN)" required>
        <input type="text" name="name" placeholder="Nama Layanan" required>
        <input type="text" name="description" placeholder="Deskripsi (opsional)">
        <select name="status">
            <option value="draft">draft</option>
            <option value="active">active</option>
            <option value="inactive">inactive</option>
        </select>
        <button type="submit">Tambah Layanan</button>
    </form>

    <hr>

    <h2>Daftar Layanan, Pos Alur &amp; Rule Assignments</h2>
    @foreach ($services as $service)
        <fieldset>
            <legend>
                <strong>{{ $service->name }}</strong>
                (<code>{{ $service->code }}</code> | v{{ $service->version }} | status: <strong>{{ $service->status }}</strong> |
                tiket: {{ $service->submissions_count }} |
                {{ $service->is_locked_after_use ? 'TERKUNCI (sudah dipakai tiket)' : 'Editable' }})
            </legend>

            <form method="POST" action="{{ route('super_admin.services.update', $service) }}">
                @csrf
                @method('PUT')
                <input type="text" name="name" value="{{ $service->name }}" required>
                <input type="text" name="description" value="{{ $service->description }}">
                <select name="status">
                    <option value="draft" {{ $service->status === 'draft' ? 'selected' : '' }}>draft</option>
                    <option value="active" {{ $service->status === 'active' ? 'selected' : '' }}>active</option>
                    <option value="inactive" {{ $service->status === 'inactive' ? 'selected' : '' }}>inactive</option>
                </select>
                <button type="submit">Update Metadata</button>
            </form>

            <form method="POST" action="{{ route('super_admin.services.new_version', $service) }}" style="display:inline;">
                @csrf
                <button type="submit">Buat Versi Baru (Draft)</button>
            </form>

            @if (!$service->is_locked_after_use && $service->submissions_count === 0)
                <form method="POST" action="{{ route('super_admin.services.destroy', $service) }}" style="display:inline;">
                    @csrf
                    @method('DELETE')
                    <button type="submit">Hapus Layanan</button>
                </form>
            @endif

            <h3>Pos Alur (`service_steps`)</h3>
            <table border="1" cellpadding="4" cellspacing="0">
                <thead>
                    <tr>
                        <th>Urutan</th>
                        <th>Nama Pos</th>
                        <th>Divisi</th>
                        <th>Template</th>
                        <th>Instruksi</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($service->steps as $step)
                        <tr>
                            <td>{{ $step->step_order }}</td>
                            <td>{{ $step->name }}</td>
                            <td>{{ $step->division?->name ?? '-' }}</td>
                            <td>{{ $step->postTemplate?->code ?? '-' }}</td>
                            <td>{{ $step->instruction_text ?? '-' }}</td>
                            <td>
                                @if (!$service->is_locked_after_use)
                                    <form method="POST" action="{{ route('super_admin.steps.destroy', [$service, $step]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit">Hapus</button>
                                    </form>
                                @else
                                    <em>Terkunci</em>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6">Belum ada pos.</td></tr>
                    @endforelse
                </tbody>
            </table>

            @if (!$service->is_locked_after_use)
                <form method="POST" action="{{ route('super_admin.steps.store', $service) }}">
                    @csrf
                    <input type="number" name="step_order" min="1" placeholder="Urutan" style="width:70px;" required>
                    <input type="text" name="name" placeholder="Nama Pos" required>
                    <select name="division_id" required>
                        @foreach ($divisions as $division)
                            <option value="{{ $division->id }}">{{ $division->name }}</option>
                        @endforeach
                    </select>
                    <select name="post_template_id">
                        <option value="">-- Template (opsional) --</option>
                        @foreach ($postTemplates as $tpl)
                            <option value="{{ $tpl->id }}">{{ $tpl->code }} - {{ $tpl->name }}</option>
                        @endforeach
                    </select>
                    <input type="text" name="instruction_text" placeholder="Instruksi pos">
                    <button type="submit">Tambah Pos</button>
                </form>
            @endif

            <h3>Rule Assignments (`service_rule_assignments`)</h3>
            <table border="1" cellpadding="4" cellspacing="0">
                <thead>
                    <tr>
                        <th>Rule</th>
                        <th>Target Pos</th>
                        <th>Wajib?</th>
                        <th>Override JSON</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($service->ruleAssignments as $assignment)
                        <tr>
                            <td><code>{{ $assignment->rule?->code }}</code> — {{ $assignment->rule?->name }}</td>
                            <td>{{ $assignment->step ? "Pos {$assignment->step->step_order}: {$assignment->step->name}" : 'Global Layanan' }}</td>
                            <td>{{ $assignment->is_required ? 'Ya' : 'Tidak' }}</td>
                            <td><code>{{ json_encode($assignment->config_override_json) }}</code></td>
                            <td>
                                @if (!$service->is_locked_after_use)
                                    <form method="POST" action="{{ route('super_admin.rules.destroy', [$service, $assignment]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit">Hapus</button>
                                    </form>
                                @else
                                    <em>Terkunci</em>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5">Belum ada rule assignment.</td></tr>
                    @endforelse
                </tbody>
            </table>

            @if (!$service->is_locked_after_use)
                <form method="POST" action="{{ route('super_admin.rules.store', $service) }}">
                    @csrf
                    <select name="service_rule_id" required>
                        @foreach ($rules as $rule)
                            <option value="{{ $rule->id }}">{{ $rule->code }} - {{ $rule->name }}</option>
                        @endforeach
                    </select>
                    <select name="service_step_id">
                        <option value="">Global Layanan</option>
                        @foreach ($service->steps as $step)
                            <option value="{{ $step->id }}">Pos {{ $step->step_order }}: {{ $step->name }}</option>
                        @endforeach
                    </select>
                    <input type="text" name="config_override_json" placeholder='JSON override, mis. {"max_days": 5}'>
                    <label><input type="checkbox" name="is_required" value="1" checked> Wajib</label>
                    <button type="submit">Pasang Rule</button>
                </form>
            @endif
        </fieldset>
        <br>
    @endforeach

    <hr>

    <h2>Ringkasan Audit Log (50 Terbaru)</h2>
    @if ($auditLogs->isEmpty())
        <p>Belum ada catatan audit.</p>
    @else
        <table border="1" cellpadding="4" cellspacing="0">
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Tiket</th>
                    <th>Aktor &amp; Divisi</th>
                    <th>Aksi</th>
                    <th>Status</th>
                    <th>Before Snapshot</th>
                    <th>After Snapshot</th>
                    <th>Catatan</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($auditLogs as $log)
                    <tr>
                        <td>{{ $log->updated_at?->format('Y-m-d H:i:s') }}</td>
                        <td><code>{{ $log->submission?->ticket_number ?? '-' }}</code></td>
                        <td>{{ $log->actor?->name ?? '-' }} ({{ $log->division?->name ?? '-' }})</td>
                        <td><strong>{{ $log->action }}</strong></td>
                        <td>{{ $log->status_from ?? '-' }} &rarr; {{ $log->status_to ?? '-' }}</td>
                        <td><pre>{{ json_encode($log->before_snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre></td>
                        <td><pre>{{ json_encode($log->after_snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre></td>
                        <td>{{ $log->notes ?? '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
