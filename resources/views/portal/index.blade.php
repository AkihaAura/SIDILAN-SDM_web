<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Portal ASN - SIDILAN-SDM</title>
</head>
<body>
    <h1>Portal ASN — SIDILAN-SDM</h1>
    <p>
        Login sebagai: <strong>{{ $user->name }}</strong>
        (NIP: {{ $user->nip ?? '-' }} | Email: {{ $user->email ?? '-' }} | Role: {{ $user->role }})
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

    <h2>Ajukan Layanan Baru</h2>
    <form method="POST" action="{{ route('portal.submissions.store') }}" enctype="multipart/form-data">
        @csrf
        <div>
            <label for="service_id">Layanan Aktif</label><br>
            <select id="service_id" name="service_id" required>
                <option value="">-- Pilih Layanan --</option>
                @foreach ($services as $service)
                    <option value="{{ $service->id }}" {{ old('service_id') == $service->id ? 'selected' : '' }}>
                        {{ $service->name }} ({{ $service->code }} - v{{ $service->version }})
                    </option>
                @endforeach
            </select>
        </div>
        <br>
        <div>
            <label for="judul">Judul / Perihal Pengajuan</label><br>
            <input id="judul" type="text" name="judul" value="{{ old('judul') }}" required>
        </div>
        <br>
        <div>
            <label for="tanggal_mulai">Tanggal Mulai (opsional)</label><br>
            <input id="tanggal_mulai" type="date" name="tanggal_mulai" value="{{ old('tanggal_mulai') }}">
        </div>
        <br>
        <div>
            <label for="tanggal_selesai">Tanggal Selesai (opsional)</label><br>
            <input id="tanggal_selesai" type="date" name="tanggal_selesai" value="{{ old('tanggal_selesai') }}">
        </div>
        <br>
        <div>
            <label for="keterangan">Keterangan (opsional)</label><br>
            <textarea id="keterangan" name="keterangan" rows="3" cols="50">{{ old('keterangan') }}</textarea>
        </div>
        <br>
        <div>
            <label for="attachments">Lampiran Berkas (opsional, PDF/JPG/PNG, maks 5MB/berkas, disimpan privat)</label><br>
            <input id="attachments" type="file" name="attachments[]" multiple>
        </div>
        <br>
        <button type="submit">Kirim Pengajuan</button>
    </form>

    <hr>

    <h2>Daftar Tiket Pengajuan Saya</h2>
    @if ($submissions->isEmpty())
        <p>Belum ada pengajuan.</p>
    @else
        <table border="1" cellpadding="6" cellspacing="0">
            <thead>
                <tr>
                    <th>No. Tiket</th>
                    <th>Layanan</th>
                    <th>Judul</th>
                    <th>Status Tiket</th>
                    <th>Pos Aktif Saat Ini</th>
                    <th>Alur Pos</th>
                    <th>Lampiran</th>
                    <th>Diajukan</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($submissions as $submission)
                    <tr>
                        <td><code>{{ $submission->ticket_number }}</code></td>
                        <td>{{ $submission->service?->name }} (v{{ $submission->service_version }})</td>
                        <td>{{ $submission->payload_json['judul'] ?? '-' }}</td>
                        <td>{{ $submission->status }}</td>
                        <td>
                            @if ($submission->currentStep)
                                Pos {{ $submission->currentStep->step_order }}: {{ $submission->currentStep->name }}
                                ({{ $submission->currentStep->division?->name ?? '-' }})
                            @else
                                -
                            @endif
                        </td>
                        <td>
                            <ol>
                                @foreach ($submission->stepStates as $state)
                                    <li>
                                        {{ $state->step?->name ?? "Pos {$state->step_order}" }}
                                        [{{ $state->division?->name ?? '-' }}]
                                        — <strong>{{ $state->status }}</strong>
                                        @if ($state->claimedBy)
                                            (dikerjakan: {{ $state->claimedBy->name }})
                                        @endif
                                        @if ($state->notes)
                                            <br><em>Catatan: {{ $state->notes }}</em>
                                        @endif
                                    </li>
                                @endforeach
                            </ol>
                        </td>
                        <td>
                            @forelse (($submission->attachments_json ?? []) as $idx => $att)
                                <div>
                                    <a href="{{ route('portal.submissions.attachment', [$submission, $idx]) }}">
                                        {{ $att['name'] ?? "Lampiran #{$idx}" }}
                                    </a>
                                </div>
                            @empty
                                -
                            @endforelse
                        </td>
                        <td>{{ $submission->submitted_at?->format('Y-m-d H:i') ?? '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
