<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeActive;
use App\Models\Line;
use App\Models\Origin;
use App\Models\Position;
use App\Models\Shift;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tombol "Tandai hadir" di halaman Attendance.
 *
 * Halaman menampilkan operator dari EmployeeActive yang terjadwal sekarang,
 * lalu tombolnya mengirim npk + active_id ke storeAttendance. Keduanya harus
 * memakai penyaring yang sama persis — kalau tidak, orang yang TERLIHAT di
 * layar ternyata tidak ditemukan saat tombolnya ditekan.
 */
class AbsensiTandaiHadirTest extends TestCase
{
    use RefreshDatabase;

    private Origin $origin;

    private Line $line;

    private Shift $shift1;

    private Employee $operator;

    private EmployeeActive $jadwal;

    protected function setUp(): void
    {
        parent::setUp();

        // jam 08:00 — Shift 1 sedang berjalan
        Carbon::setTestNow(Carbon::parse('2026-10-15 08:00:00'));

        $this->origin = Origin::create(['name' => 'MA']);
        $this->line = Line::create([
            'name' => 'MA001',
            'origin_id' => $this->origin->id,
            'status_man' => 'running',
            'status_method' => 'running',
            'status_machine' => 'running',
            'status_material' => 'running',
            'photo' => 'AS1.png',
            'total_emp' => 2,
        ]);
        $pos = Position::create(['line_id' => $this->line->id, 'pos' => '1']);

        $this->shift1 = Shift::create(['name' => 'Shift 1', 'time_start' => '06:00:00', 'time_end' => '14:15:00']);
        Shift::create(['name' => 'Shift 2', 'time_start' => '14:16:00', 'time_end' => '22:15:00']);
        Shift::create(['name' => 'Shift 3', 'time_start' => '22:16:00', 'time_end' => '06:00:00']);

        $this->operator = Employee::create([
            'name' => 'Rama Eka Saputra',
            'npk' => '003067',
            'role' => 'Operator',
            'status' => 'active',
            'photo' => 'x.png',
            'origin_id' => $this->origin->id,
        ]);

        $this->jadwal = EmployeeActive::create([
            'employee_id' => $this->operator->id,
            'shift_id' => $this->shift1->id,
            'line_id' => $this->line->id,
            'pos_id' => $pos->id,
            'active_from' => '2026-10-12',
            'expired_at' => '2026-10-18',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function user(): User
    {
        return User::create([
            'name' => 'Petugas',
            'npk' => substr(uniqid(), -6),
            'role' => 'SPV',
            'password' => bcrypt('rahasia'),
            'origin_id' => $this->origin->id,
        ]);
    }

    public function test_operator_yang_tampil_di_halaman_memang_bisa_ditandai_hadir(): void
    {
        $html = $this->actingAs($this->user())
            ->get('/attendance/' . $this->origin->id)
            ->assertOk()
            ->getContent();

        // yang terlihat di layar
        $this->assertStringContainsString('data-npk="003067"', $html);
        $this->assertStringContainsString('data-active-id="' . $this->jadwal->id . '"', $html);

        // persis yang dikirim tombolnya
        $jawab = $this->actingAs($this->user())
            ->getJson('/employee/attendance/store?npk=003067&active_id=' . $this->jadwal->id)
            ->assertOk()
            ->json();

        $this->assertSame('success', $jawab['status'], $jawab['message'] ?? '');
        $this->assertDatabaseHas('attendance', ['employee_active_id' => $this->jadwal->id]);
    }

    public function test_setelah_ditandai_halamannya_menampilkan_hadir(): void
    {
        /*
         * Yang dilihat user bukan baris database, tapi tombolnya. Simpan berhasil
         * tapi halaman tetap "Belum Hadir" akan terbaca sebagai "tidak bisa diubah".
         */
        $this->actingAs($this->user())
            ->getJson('/employee/attendance/store?npk=003067&active_id=' . $this->jadwal->id)
            ->assertOk();

        $html = $this->actingAs($this->user())
            ->get('/attendance/' . $this->origin->id)
            ->assertOk()
            ->getContent();

        // diperiksa pada TOMBOLNYA, bukan seluruh halaman: "Belum Hadir" juga
        // muncul sebagai data-value menu "Batalkan absensi" walau sudah hadir
        preg_match('/<button[^>]*data-attendance-button[^>]*>(.*?)<\/button>/s', $html, $tombol);

        $this->assertNotEmpty($tombol, 'tombol absensi tidak ditemukan');
        $this->assertStringContainsString('Hadir', trim($tombol[1]));
        $this->assertStringContainsString('btn-light-success', $tombol[0]);
        $this->assertStringContainsString('Tandai pulang', $html);
    }

    public function test_scan_kartu_tanpa_active_id_juga_jalan(): void
    {
        $jawab = $this->actingAs($this->user())
            ->getJson('/employee/attendance/store?npk=003067')
            ->assertOk()
            ->json();

        $this->assertSame('success', $jawab['status'], $jawab['message'] ?? '');
    }

    public function test_scanner_tetap_ditangkap_saat_kolom_scan_tidak_fokus(): void
    {
        $html = $this->actingAs($this->user())
            ->get('/attendance/' . $this->origin->id)
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString("$(document).on('keydown'", $html);
        $this->assertStringContainsString("let scanBuffer = ''", $html);
        $this->assertStringNotContainsString("$('#code').on('keydown'", $html);
    }

    public function test_menandai_dua_kali_ditolak_dengan_pesan(): void
    {
        Attendance::create(['employee_active_id' => $this->jadwal->id, 'time_in' => '07:30:00']);

        $jawab = $this->actingAs($this->user())
            ->getJson('/employee/attendance/store?npk=003067&active_id=' . $this->jadwal->id)
            ->assertOk()
            ->json();

        $this->assertSame('error', $jawab['status']);
        $this->assertStringContainsString('sudah absen', $jawab['message']);
    }
}
