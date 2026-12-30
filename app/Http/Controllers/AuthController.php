<?php

namespace App\Http\Controllers;

use App\Models\DataChangeRequest;
use App\Models\MasterPegawai;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'name' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $request->session()->regenerate();

            return redirect()->intended(route('home'));
        }

        return back()->withErrors([
            'name' => 'Nama atau password tidak sesuai.',
        ])->onlyInput('name');
    }

    public function showRegister(): View
    {
        return view('auth.register');
    }

    public function lookupMaster(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        if (mb_strlen($q) < 2) {
            return response()->json(['items' => []]);
        }

        $items = MasterPegawai::query()
            ->with('satker:id,nama_satker')
            ->withExists('user')
            ->where('nama', 'like', '%' . $q . '%')
            ->orderBy('nama')
            ->limit(8)
            ->get()
            ->map(fn (MasterPegawai $p) => [
                'id' => $p->id,
                'nama' => $p->nama,
                'nip' => $p->nip,
                'tempat_bertugas' => $p->satker?->nama_satker ?? '-',
                'sudah_aktif' => (bool) $p->user_exists,
            ]);

        return response()->json(['items' => $items]);
    }

    public function register(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'master_pegawai_id' => ['required', 'exists:master_pegawai,id'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $pegawai = MasterPegawai::query()->with('user')->findOrFail($validated['master_pegawai_id']);

        if ($pegawai->user) {
            return back()->withErrors([
                'master_pegawai_id' => 'Data pegawai ini sudah memiliki akun aktif. Silakan login.',
            ]);
        }

        $user = DB::transaction(function () use ($pegawai, $validated) {
            return User::create([
                'master_pegawai_id' => $pegawai->id,
                'name' => $pegawai->nama,
                'password' => $validated['password'],
                'role' => 'pegawai',
            ]);
        });

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('home')->with('status', 'Akun SIDILAN-SDM berhasil diaktifkan.');
    }

    public function requestDataChange(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'master_pegawai_id' => ['required', 'exists:master_pegawai,id'],
            'nama_usulan' => ['required', 'string', 'max:255'],
            'nip_usulan' => ['required', 'string', 'max:30'],
            'tempat_bertugas_usulan' => ['required', 'string', 'max:255'],
            'catatan_pemohon' => ['nullable', 'string', 'max:1000'],
        ]);

        $pegawai = MasterPegawai::query()->with('satker')->findOrFail($validated['master_pegawai_id']);

        DataChangeRequest::create([
            'master_pegawai_id' => $pegawai->id,
            'data_lama' => [
                'nama' => $pegawai->nama,
                'nip' => $pegawai->nip,
                'tempat_bertugas' => $pegawai->satker?->nama_satker,
            ],
            'data_usulan' => [
                'nama' => $validated['nama_usulan'],
                'nip' => $validated['nip_usulan'],
                'tempat_bertugas' => $validated['tempat_bertugas_usulan'],
            ],
            'catatan_pemohon' => $validated['catatan_pemohon'] ?? null,
            'status' => 'pending',
        ]);

        return back()->with('status', 'Permintaan perubahan data telah masuk ke antrean verifikasi Admin.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('landing');
    }
}