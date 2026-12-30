<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Workspace Admin Divisi - SIDILAN-SDM</title>
</head>
<body>
    <h1>Workspace Admin Divisi — {{ $division?->name ?? '-' }}</h1>
    <p>
        Login sebagai: <strong>{{ $user->name }}</strong>
        (NIP: {{ $user->nip ?? '-' }} | Divisi: {{ $division?->name ?? '-' }} [{{ $division?->code ?? '-' }}])
        <br>
        Session ID Aktif: <code>{{ $sessionId }}</code> |
        Aktif Sejak: {{ $division?->active_since?->format('Y-m-d H:i:s') ?? '-' }}
    </p>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit">Logout &amp; Lepas Sesi Divisi</button>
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

    <h2>Antrean Aktif Divisi {{ $division?->name ?? '-' }}</h2>
    @if ($activeQueue->isEmpty())
        <p>Tidak ada tiket aktif pada divisi Anda saat ini.</p>
    @else
        <table border="1" cellpadding="6" cellspacing="0">
            <thead>
                <tr>
                    <th>No. Tiket</th>
                    <th>Pemohon &amp; Layanan</th>
                    <th>Payload</th>
                    <th>Pos Aktif &amp; Instruksi</th>
                    <th>Lampiran</th>
                    <th>Status Klaim</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($activeQueue as $submission)
                    @php
                        $activeState = $submission->stepStates->firstWhere('status', 'active');
                    @endphp
                    <tr>
                        <td><code>{{ $submission->ticket_number }}</code></td>
                        <td>
                            {{ $submission->applicant?->name ?? '-' }}<br>
                            {{ $submission->service?->name ?? '-' }} (v{{ $submission->service_version }})
                        </td>
                        <td>
                            <strong>{{ $submission->payload_json['judul'] ?? '-' }}</strong><br>
                            @if (!empty($submission->payload_json['tanggal_mulai']))
                                Periode: {{ $submission->payload_json['tanggal_mulai'] }} s/d {{ $submission->payload_json['tanggal_selesai'] ?? '-' }}<br>
                            @endif
                            {{ $submission->payload_json['keterangan'] ?? '' }}
                        </td>
                        <td>
                            Pos {{ $activeState?->step_order }}: {{ $activeState?->step?->name ?? '-' }}<br>
                            <small>Instruksi: {{ $activeState?->step?->instruction_text ?? '-' }}</small>
                        </td>
                        <td>
                            @forelse (($submission->attachments_json ?? []) as $idx => $att)
                                <div>
                                    <a href="{{ route('admin.submissions.attachment', [$submission, $idx]) }}">
                                        {{ $att['name'] ?? "Lampiran #{$idx}" }}
                                    </a>
                                </div>
                            @empty
                                -
                            @endforelse
                        </td>
                        <td>
                            @if ($activeState?->claimedBy)
                                Diklaim oleh: <strong>{{ $activeState->claimedBy->name }}</strong><br>
                                <small>{{ $activeState->claimed_at?->format('Y-m-d H:i') }}</small>
                            @else
                                Belum diklaim
                            @endif
                        </td>
                        <td>
                            <form method="POST" action="{{ route('admin.submissions.claim', $submission) }}">
                                @csrf
                                <button type="submit">Claim</button>
                            </form>

                            <br>

                            <form method="POST" action="{{ route('admin.submissions.approve', $submission) }}" enctype="multipart/form-data">
                                @csrf
                                <div>
                                    <input type="text" name="notes" placeholder="Catatan approve (opsional)">
                                </div>
                                <div>
                                    <small>Tambah/update berkas:</small><br>
                                    <input type="file" name="attachments[]" multiple>
                                </div>
                                <button type="submit">Approve</button>
                            </form>

                            <br>

                            <form method="POST" action="{{ route('admin.submissions.reject', $submission) }}">
                                @csrf
                                <div>
                                    <input type="text" name="notes" placeholder="Catatan reject (wajib)" required>
                                </div>
                                <button type="submit">Reject</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <hr>

    <h2>Riwayat / Tiket Lain yang Melibatkan Divisi Ini</h2>
    @if ($divisionHistory->isEmpty())
        <p>Belum ada riwayat tiket lain.</p>
    @else
        <table border="1" cellpadding="6" cellspacing="0">
            <thead>
                <tr>
                    <th>No. Tiket</th>
                    <th>Pemohon</th>
                    <th>Layanan</th>
                    <th>Status Tiket</th>
                    <th>Pos Aktif Saat Ini</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($divisionHistory as $submission)
                    <tr>
                        <td><code>{{ $submission->ticket_number }}</code></td>
                        <td>{{ $submission->applicant?->name ?? '-' }}</td>
                        <td>{{ $submission->service?->name ?? '-' }}</td>
                        <td>{{ $submission->status }}</td>
                        <td>
                            @if ($submission->currentStep)
                                Sedang dikerjakan oleh bagian {{ $submission->currentStep->division?->name ?? '-' }}
                                (Pos {{ $submission->currentStep->step_order }}: {{ $submission->currentStep->name }})
                            @else
                                Selesai / Berhenti
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
