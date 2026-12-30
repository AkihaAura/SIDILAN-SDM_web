<?php

namespace App\Services;

use App\Exceptions\DomainActionException;
use App\Models\Division;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

class DivisionSessionService
{
    /**
     * Klaim sesi aktif untuk divisi milik admin.
     * Super Admin dan Pegawai tidak dibatasi lock per divisi.
     */
    public function claimDivisionSession(User $user, ?string $sessionId = null): void
    {
        if (!$user->isDivisionAdmin()) {
            return;
        }

        if (!$user->division_id) {
            throw new DomainActionException(
                'Akun admin belum terikat ke divisi manapun.',
                403
            );
        }

        $sessionId ??= Session::getId();

        DB::transaction(function () use ($user, $sessionId): void {
            /** @var Division $division */
            $division = Division::query()
                ->whereKey($user->division_id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$division->is_active) {
                throw new DomainActionException(
                    "Divisi {$division->name} sedang nonaktif.",
                    403
                );
            }

            // Cek apakah divisi ini sedang dipakai sesi lain yang masih ada di tabel sessions
            if ($division->hasActiveSession() && $division->active_session_id !== $sessionId) {
                $sessionExists = DB::table('sessions')
                    ->where('id', $division->active_session_id)
                    ->exists();

                if ($sessionExists) {
                    $activeName = $division->activeUser?->name ?? 'pekerja lain';
                    throw new DomainActionException(
                        "Divisi {$division->name} sedang digunakan oleh {$activeName}. Tunggu sampai sesi berakhir.",
                        409,
                        [
                            'division_id' => $division->id,
                            'active_user_id' => $division->active_user_id,
                        ]
                    );
                }
            }

            $division->update([
                'active_user_id' => $user->id,
                'active_session_id' => $sessionId,
                'active_since' => now(),
            ]);
        });
    }

    /**
     * Lepas sesi aktif divisi saat logout.
     */
    public function releaseDivisionSession(User $user, ?string $sessionId = null): void
    {
        if (!$user->isDivisionAdmin() || !$user->division_id) {
            return;
        }

        $sessionId ??= Session::getId();

        DB::transaction(function () use ($user, $sessionId): void {
            /** @var Division|null $division */
            $division = Division::query()
                ->whereKey($user->division_id)
                ->lockForUpdate()
                ->first();

            if (!$division) {
                return;
            }

            if ($division->active_session_id === $sessionId || $division->active_user_id === $user->id) {
                $division->update([
                    'active_user_id' => null,
                    'active_session_id' => null,
                    'active_since' => null,
                ]);
            }
        });
    }

    /**
     * Validasi bahwa sesi saat ini masih menjadi pemegang aktif divisinya.
     */
    public function assertActiveSession(User $user, ?string $sessionId = null): void
    {
        if (!$user->isDivisionAdmin()) {
            return;
        }

        $sessionId ??= Session::getId();
        $division = Division::query()->find($user->division_id);

        if (!$division || $division->active_session_id !== $sessionId) {
            throw new DomainActionException(
                'Sesi aktif divisi Anda sudah tidak berlaku atau diambil alih.',
                409
            );
        }
    }
}