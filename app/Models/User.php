<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;
    use HasUuids;

    public const SYSTEM_ADMIN_NPK = '111100';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $guarded = ['id'];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    /**
     * Origin yang sedang aktif.
     *
     * Kolom ini menyimpan JSON array untuk pengguna yang berhak atas lebih dari
     * satu plant. Masalahnya 104 tempat di controller memakai pola
     * `$originId ? $originId : auth()->user()->origin_id`, sehingga pada menu
     * yang route-nya TIDAK membawa {originId} — theme, yell, opl, standard,
     * skillMatrix — nilainya jatuh ke JSON array mentah dan kuerinya tidak
     * cocok apa pun. Itulah yang terasa sebagai "origin-nya hilang saat pindah
     * menu".
     *
     * Diselesaikan di sini supaya semua pemanggil ikut benar tanpa disentuh
     * satu per satu: kalau pengguna sudah memilih plant di Portal, pilihan itu
     * dipakai.
     *
     * PENTING: cookie hanya diterima kalau plant-nya memang hak pengguna ini.
     * Tanpa pemeriksaan itu, siapa pun bisa menyetel cookie dan membaca data
     * plant lain.
     */
    public function getOriginIdAttribute()
    {
        $daftar = $this->activeOriginIds();

        if ($daftar === []) {
            return null;
        }
        if (count($daftar) === 1) {
            return $daftar[0];
        }

        $dipilih = request()?->cookie('origin');

        return $dipilih && in_array($dipilih, $daftar, true) ? $dipilih : json_encode($daftar);
    }

    /** Semua plant yang jadi hak pengguna ini. */
    public function daftarOrigin(): array
    {
        $mentah = $this->getAttributes()['origin_id'] ?? null;
        $daftar = json_decode((string) $mentah, true);

        return is_array($daftar) ? $daftar : array_filter([$mentah]);
    }

    /**
     * Origin yang sedang dibuka akun ini. $diminta (dari URL) HANYA dipakai
     * kalau memang salah satu origin milik akun ini; kalau bukan, diabaikan
     * dan jatuh ke pilihan terakhir di cookie. Tanpa penyaringan itu originId
     * di URL jadi cara membuka data plant lain -- halaman employee, planning,
     * dan attendance pernah begitu.
     *
     * $hanyaAktif menutup origin yang sedang dinonaktifkan. Dashboard memakai
     * itu (origin nonaktif harus jatuh ke portal), halaman employee tidak --
     * di sana origin nonaktif sudah ditolak EnsureOriginAccess lebih dulu.
     */
    public function originTerpilih($diminta = null, bool $hanyaAktif = false): ?string
    {
        $milik = array_map('strval', $hanyaAktif ? $this->activeOriginIds() : $this->daftarOrigin());
        if ($milik === []) {
            return null;
        }
        if (count($milik) === 1) {
            return $milik[0];
        }
        $diminta = $diminta === null ? null : (string) $diminta;
        if ($diminta !== null && in_array($diminta, $milik, true)) {
            return $diminta;
        }

        $cookie = (string) request()->cookie('origin', '');

        return in_array($cookie, $milik, true) ? $cookie : null;
    }

    public function activeOriginIds(): array
    {
        $assigned = $this->daftarOrigin();

        return $assigned === [] ? [] : array_values(array_diff($assigned, Origin::inactiveIds()));
    }

    /**
     * Plant yang sedang dipakai, dengan {originId} dari route dipertimbangkan
     * lebih dulu.
     *
     * originId dari route TIDAK dipercaya begitu saja: kalau diterima apa
     * adanya, siapa pun bisa mengetik id plant lain di URL dan membacanya.
     * Dicocokkan dulu ke daftar hak pengguna, sama seperti pemeriksaan cookie
     * di getOriginIdAttribute().
     */
    public function originAktif($originId = null)
    {
        $daftar = $this->activeOriginIds();

        if ($originId && in_array($originId, $daftar, true)) {
            return $originId;
        }

        // akesor origin_id sudah menghormati pilihan plant di Portal
        $aktif = $this->origin_id;

        return in_array($aktif, $daftar, true) ? $aktif : ($daftar[0] ?? null);
    }

    protected $casts = [
        'email_verified_at' => 'datetime',
        'is_trial' => 'boolean',
    ];

    public $incrementing = false;

    public function origin()
    {
        return $this->belongsTo(Origin::class);
    }

    public function canInspectWhatsApp(): bool
    {
        return ! $this->isTrial() && (string) $this->npk === self::SYSTEM_ADMIN_NPK;
    }

    public function canManageOrigins(): bool
    {
        return ! $this->isTrial() && (string) $this->npk === self::SYSTEM_ADMIN_NPK;
    }

    public function canManageMachines(): bool
    {
        return ! $this->isTrial() && ($this->canManageOrigins() || in_array($this->role, ['LDR', 'SPV', 'MGR'], true));
    }

    /**
     * Gerbang terpusat untuk akses Quality Inspection & Approval.
     *
     * Opsi B (YAGNI): tabel `users` belum diubah; untuk masa transisi seluruh
     * akun JP non-trial boleh mengisi dan mengesahkan Quality Inspection.
     * Saat akun tim Quality khusus sudah tersedia, cukup ubah method ini.
     */
    public function canApproveQuality(): bool
    {
        return ! $this->isTrial() && $this->role === 'JP';
    }

    public function canApproveHenkaten(): bool
    {
        return ! $this->isTrial() && $this->role === 'JP';
    }

    public function canAcknowledgeHenkaten(): bool
    {
        return ! $this->isTrial() && in_array($this->role, ['LDR', 'SPV', 'MGR'], true);
    }

    public function canHandleTroubleshoot(): bool
    {
        return ! $this->isTrial() && in_array($this->role, ['JP', 'LDR'], true);
    }

    public function isTrial(): bool
    {
        return (bool) $this->is_trial;
    }
}
