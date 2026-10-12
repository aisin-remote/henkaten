<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeActive;
use App\Models\EmployeeSkill;
use App\Models\Line;
use App\Models\MhActive;
use App\Models\Origin;
use App\Models\Position;
use App\Models\Shift;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Planning boleh disimpan walau sebagian pos dibiarkan kosong.
 *
 * Di browser, tiap <select> pos sempat diberi atribut required. Select2
 * menyembunyikan select aslinya menjadi selebar 1px, jadi ketika salah satu pos
 * kosong, browser menolak submit dan menempelkan "Please select an item in the
 * list." ke elemen 1px yang tidak terlihat di mana pun — tombol Simpan terasa
 * mati tanpa pesan apa pun.
 *
 * Yang dikunci di sini sisi servernya: pengisian sebagian memang sah, jadi
 * tidak boleh ada yang memasang required itu lagi.
 */
class PlanningSebagianPosTest extends TestCase
{
    use RefreshDatabase;

    private Origin $origin;

    private Line $line;

    private Shift $shift;

    /** @var array<int, Employee> */
    private array $operator = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->origin = Origin::create(['name' => 'DC']);
        $this->line = Line::create([
            'name' => 'DELIVERY',
            'origin_id' => $this->origin->id,
            'status_man' => 'running',
            'status_method' => 'running',
            'status_machine' => 'running',
            'status_material' => 'running',
            'photo' => 'AS1.png',
            'total_emp' => 7,
        ]);
        $this->shift = Shift::create(['name' => 'Shift 1', 'time_start' => '06:00:00', 'time_end' => '14:15:00']);

        foreach (range(1, 7) as $nomor) {
            Position::create(['line_id' => $this->line->id, 'pos' => (string) $nomor]);
        }

        $skill = Skill::create(['name' => 'Umum', 'level' => 1, 'origin_id' => $this->origin->id]);

        foreach (range(1, 6) as $i) {
            $pegawai = Employee::create([
                'name' => 'Operator ' . $i,
                'npk' => str_pad((string) $i, 6, '0', STR_PAD_LEFT),
                'role' => 'Operator',
                'status' => 'active',
                'photo' => 'x.png',
                'origin_id' => $this->origin->id,
            ]);
            EmployeeSkill::create(['employee_id' => $pegawai->id, 'skill_id' => $skill->id]);
            $this->operator[$i] = $pegawai;
        }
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

    /**
     * @param  array<int, string>  $isiPos  nomor pos => employee id ('' untuk kosong)
     */
    private function kirim(array $isiPos)
    {
        return $this->actingAs($this->user())->post('/employee/planning/store', [
            'origin' => $this->origin->id,
            'shift' => $this->shift->id,
            'line' => $this->line->id,
            'pos' => array_map('strval', array_keys($isiPos)),
            'employee_id' => array_values($isiPos),
            'pic_name' => [$this->operator[5]->id],
            'mh_name' => $this->operator[6]->id,
            'active_from' => now()->addDay()->toDateString(),
        ]);
    }

    public function test_empat_dari_tujuh_pos_terisi_tetap_tersimpan(): void
    {
        // persis keadaan di laporan: DELIVERY 7 pos, pos 5-7 dibiarkan kosong
        $this->kirim([
            1 => $this->operator[1]->id,
            2 => $this->operator[2]->id,
            3 => $this->operator[3]->id,
            4 => $this->operator[4]->id,
            5 => '',
            6 => '',
            7 => '',
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame(4, EmployeeActive::where('line_id', $this->line->id)->count());
        $this->assertSame(1, MhActive::where('line_id', $this->line->id)->count());
    }

    public function test_pos_yang_terisi_masuk_ke_nomor_pos_yang_benar(): void
    {
        // pos 1 dilewat, pos 2 dan 5 diisi: urutan tidak boleh bergeser
        $this->kirim([
            1 => '',
            2 => $this->operator[1]->id,
            3 => '',
            4 => '',
            5 => $this->operator[2]->id,
        ])->assertSessionMissing('error');

        /*
         * Lewat pos_id, bukan relasi ->pos: tabel employee_active masih punya
         * kolom lama bernama "pos" (enum '1','2') dari migrasi 2023 yang tidak
         * pernah dihapus, dan kolom itu menutupi relasi dengan nama sama. Di
         * MySQL produksi kolomnya sudah tidak ada, tapi database yang dimigrasi
         * dari nol — termasuk sqlite di test ini — masih membawanya.
         */
        $nomorPos = Position::where('line_id', $this->line->id)->pluck('pos', 'id');
        $terpasang = EmployeeActive::where('line_id', $this->line->id)
            ->get()
            ->mapWithKeys(fn ($aktif) => [(string) $nomorPos[$aktif->pos_id] => $aktif->employee_id]);

        $this->assertSame($this->operator[1]->id, $terpasang['2'] ?? null);
        $this->assertSame($this->operator[2]->id, $terpasang['5'] ?? null);
        $this->assertCount(2, $terpasang);
    }

    public function test_semua_pos_kosong_ditolak_dengan_pesan(): void
    {
        $this->kirim([1 => '', 2 => '', 3 => ''])
            ->assertSessionHas('error', 'Pos tidak boleh kosong!');
    }

    public function test_halaman_planning_tidak_memasang_required_pada_select_pos(): void
    {
        /*
         * required pada select yang disembunyikan select2 membuat submit gagal
         * tanpa pesan yang terlihat. Backend-nya sendiri menerima pengisian
         * sebagian, jadi atribut itu memang tidak pada tempatnya.
         */
        $html = $this->actingAs($this->user())
            ->get('/employee/planning/' . $this->origin->id)
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('name="employee_id[]"', $html);
        $this->assertStringNotContainsString('name="employee_id[]" required', $html);
    }
}
