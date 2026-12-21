<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\EmployeeActive;
use App\Models\EmployeeSkill;
use App\Models\Line;
use App\Models\MhActive;
use App\Models\Origin;
use App\Models\PicActive;
use App\Models\PicAttendance;
use App\Models\Position;
use App\Models\Shift;
use App\Models\Skill;
use App\Models\User;
use Illuminate\Database\QueryException;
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
                'name' => 'Operator '.$i,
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
    private function kirim(array $isiPos, array $overrides = [])
    {
        return $this->actingAs($this->user())->post('/employee/planning/store', array_replace([
            'origin' => $this->origin->id,
            'shift' => $this->shift->id,
            'line' => $this->line->id,
            'pos' => array_map('strval', array_keys($isiPos)),
            'employee_id' => array_values($isiPos),
            'pic_name' => [$this->operator[5]->id],
            'mh_name' => $this->operator[6]->id,
            'active_from' => now()->addDay()->toDateString(),
        ], $overrides));
    }

    public function test_missing_shift_is_rejected_before_assigning_the_team(): void
    {
        $this->kirim([1 => $this->operator[1]->id], ['shift' => 'missing-shift'])
            ->assertSessionHasErrors(['shift' => 'Shift tidak ditemukan. Muat ulang halaman Planning dan pilih shift kembali.']);

        $this->assertDatabaseCount('employee_active', 0);
        $this->assertDatabaseCount('pic_active', 0);
        $this->assertDatabaseCount('mh_active', 0);
    }

    public function test_shift_foreign_key_failure_rolls_back_planning_and_returns_a_friendly_message(): void
    {
        $exception = new \PDOException('Cannot add or update a child row: employee_active_shift_id_foreign');
        $exception->errorInfo = ['23000', 1452, $exception->getMessage()];
        $failure = new QueryException('insert into employee_active', [], $exception);

        EmployeeActive::creating(function (EmployeeActive $assignment) use ($failure) {
            if ($assignment->employee_id === $this->operator[2]->id) {
                throw $failure;
            }
        });

        $this->kirim([1 => $this->operator[1]->id, 2 => $this->operator[2]->id])
            ->assertSessionHas('error', 'Referensi shift pada database bermasalah. Muat ulang halaman Planning dan coba kembali. Jika masih gagal, hubungi admin.');

        $this->assertDatabaseCount('employee_active', 0);
        $this->assertDatabaseCount('pic_active', 0);
        $this->assertDatabaseCount('mh_active', 0);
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

    public function test_planning_bisa_hanya_berisi_operator_tanpa_jp_dan_mh(): void
    {
        $this->kirim([1 => '', 2 => $this->operator[1]->id, 3 => '0'], ['pic_name' => [''], 'mh_name' => '0'])
            ->assertSessionHasNoErrors()->assertSessionMissing('error')->assertSessionHas('success');

        $this->assertSame(1, EmployeeActive::count());
        $this->assertSame(0, PicActive::count());
        $this->assertSame(0, MhActive::count());
    }

    public function test_seluruh_penempatan_boleh_kosong_tanpa_menghapus_planning_yang_ada(): void
    {
        $this->kirim([1 => $this->operator[1]->id], ['pic_name' => null, 'mh_name' => null]);
        $assignment = EmployeeActive::sole();

        $this->kirim([1 => '', 2 => null, 3 => '0'], ['pic_name' => ['0'], 'mh_name' => null])
            ->assertSessionHasNoErrors()->assertSessionMissing('error')
            ->assertSessionHas('success', 'Tidak ada penempatan yang ditambahkan.');

        $this->assertSame(1, EmployeeActive::count());
        $this->assertNotNull($assignment->fresh());
        $this->assertSame(0, PicActive::count());
        $this->assertSame(0, MhActive::count());
    }

    public function test_array_penempatan_boleh_tidak_dikirim(): void
    {
        $this->actingAs($this->user())->post('/employee/planning/store', [
            'origin' => $this->origin->id, 'shift' => $this->shift->id, 'line' => $this->line->id,
            'active_from' => now()->addDay()->toDateString(),
        ])->assertSessionHasNoErrors()->assertSessionMissing('error')->assertSessionHas('success');

        $this->assertSame(0, EmployeeActive::count());
        $this->assertSame(0, PicActive::count());
        $this->assertSame(0, MhActive::count());
    }

    /** @dataProvider penanggungJawab */
    public function test_planning_hanya_jp_atau_mh_tetap_terlihat_di_papan(string $field, string $model): void
    {
        $data = ['employee_id' => null, 'pos' => null, 'pic_name' => null, 'mh_name' => null];
        $data[$field] = $field === 'pic_name' ? [$this->operator[5]->id] : $this->operator[5]->id;
        $this->kirim([], $data)->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame(0, EmployeeActive::count());
        $this->assertSame(1, $model::count());
        $this->get('/employee/planning/'.$this->origin->id.'?active_from='.now()->addDay()->toDateString())
            ->assertOk()->assertSeeText($this->operator[5]->name)
            ->assertViewHas('groupedArray', fn ($groups) => count($groups) === 1 && count(reset($groups)) === 0);
    }

    public static function penanggungJawab(): array
    {
        return [['pic_name', PicActive::class], ['mh_name', MhActive::class]];
    }

    /** @dataProvider penanggungJawab */
    public function test_buat_planning_menolak_jp_atau_mh_jika_slot_sudah_terisi(string $field, string $model): void
    {
        $period = ['line_id' => $this->line->id, 'shift_id' => $this->shift->id,
            'active_from' => '2026-12-14', 'expired_at' => '2026-12-20'];
        $existing = $model::create($period + ['employee_id' => $this->operator[5]->id]);
        $role = $field === 'pic_name' ? 'JP' : 'MH';
        $roleOnly = ['pic_name' => null, 'mh_name' => null];
        $roleOnly[$field] = $role === 'JP' ? [$this->operator[5]->id] : $this->operator[5]->id;

        $this->kirim([], ['active_from' => '2026-12-14'] + $roleOnly)
            ->assertSessionHas('error', fn ($error) => str_starts_with($error, $role.' sudah terisi'));

        $longShift = Shift::create(['name' => 'Shift 1 Long', 'time_start' => '06:00:00', 'time_end' => '18:00:00']);
        $this->kirim([1 => $this->operator[1]->id], ['active_from' => '2026-12-16', 'shift' => $longShift->id])
            ->assertSessionHas('error', fn ($error) => str_starts_with($error, $role.' sudah terisi'));

        $this->assertSame($existing->id, $model::sole()->id);
        $this->assertSame(0, EmployeeActive::count());
        $this->assertSame(0, ($role === 'JP' ? MhActive::class : PicActive::class)::count());

        $secondLine = $this->line->replicate();
        $secondLine->name = 'DELIVERY 2';
        $secondLine->save();
        $otherShift = Shift::create(['name' => 'Shift 2', 'time_start' => '14:16:00', 'time_end' => '22:15:00']);

        foreach ([
            ['active_from' => '2026-12-14', 'line' => $secondLine->id],
            ['active_from' => '2026-12-14', 'shift' => $otherShift->id],
            ['active_from' => '2026-12-21'],
        ] as $changes) {
            $this->kirim([], $changes + $roleOnly)->assertSessionMissing('error')->assertSessionHas('success');
        }
        $this->assertSame(4, $model::count());

        $this->kirim([1 => $this->operator[1]->id], ['active_from' => '2026-12-14', 'pic_name' => null, 'mh_name' => null])
            ->assertSessionMissing('error')->assertSessionHas('success');
        $this->assertSame(1, EmployeeActive::count());
        $this->assertSame(4, $model::count());
    }

    public function test_pos_kosong_bisa_diisi_dan_dikosongkan_lagi_di_planning_hanya_jp(): void
    {
        $this->kirim([1 => '', 2 => ''], ['mh_name' => null])->assertSessionMissing('error');
        $positions = $this->line->position()->orderBy('pos')->take(2)->pluck('id')->all();
        $payload = ['line' => $this->line->id, 'shift' => $this->shift->id,
            'active_from' => now()->addDay()->toDateString(), 'pos_id' => $positions,
            'employee_id' => ['', $this->operator[1]->id]];

        $html = $this->get('/employee/planning/'.$this->origin->id.'?active_from='.$payload['active_from'])
            ->assertOk()->getContent();
        $this->assertSame(7, substr_count($html, 'name="pos_id[]"'));

        $this->post('/employee/planning/employees', $payload)->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertSame($positions[1], EmployeeActive::sole()->pos_id);

        $payload['employee_id'] = ['', ''];
        $this->post('/employee/planning/employees', $payload)->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertSame(0, EmployeeActive::count());
        $this->assertSame(1, PicActive::count());
    }

    public function test_pos_yang_sudah_absen_tidak_bisa_dikosongkan(): void
    {
        $this->kirim([1 => $this->operator[1]->id])->assertSessionMissing('error');
        $assignment = EmployeeActive::sole();
        $attendance = Attendance::create(['employee_active_id' => $assignment->id, 'time_in' => '06:00:00']);

        $this->post('/employee/planning/employees', [
            'line' => $this->line->id, 'shift' => $this->shift->id,
            'active_from' => $assignment->active_from, 'pos_id' => [$assignment->pos_id], 'employee_id' => [''],
        ])->assertSessionHas('error');

        $this->assertNotNull($assignment->fresh());
        $this->assertNotNull($attendance->fresh());
    }

    public function test_jp_and_mh_can_be_edited_for_one_period_without_changing_operators(): void
    {
        $this->kirim([1 => $this->operator[1]->id])->assertSessionMissing('error');
        $operator = EmployeeActive::sole();
        $jpBefore = PicActive::sole();
        $otherPeriod = $jpBefore->replicate();
        $otherPeriod->active_from = now()->addWeeks(2)->toDateString();
        $otherPeriod->expired_at = now()->addWeeks(2)->endOfWeek()->toDateString();
        $otherPeriod->save();
        $replacement = $this->operator[2];
        $replacement->update(['role' => 'JP']);

        $this->get('/employee/planning/'.$this->origin->id.'?active_from='.$operator->active_from)
            ->assertOk()->assertSeeText('Ubah tim')->assertSeeText('Simpan tim')
            ->assertSee('name="jp_id"', false)->assertSee('name="mh_id"', false);
        $this->patch(route('planning.roles.update'), $this->rolePayload($jpBefore, $replacement->id, ''))
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame($replacement->id, PicActive::where('active_from', $operator->active_from)->sole()->employee_id);
        $this->assertSame($jpBefore->employee_id, $otherPeriod->fresh()->employee_id);
        $this->assertSame($operator->id, EmployeeActive::sole()->id);
        $this->assertSame(0, MhActive::count());
    }

    public function test_existing_jp_attendance_allows_mh_edit_and_protects_the_jp(): void
    {
        $this->kirim([])->assertSessionMissing('error');
        $jp = PicActive::sole();
        $attendance = PicAttendance::create(['pic_active_id' => $jp->id, 'time_in' => '06:00:00']);

        $this->patch(route('planning.roles.update'), $this->rolePayload($jp, '__keep', $this->operator[3]->id))
            ->assertSessionHasNoErrors();
        $this->patch(route('planning.roles.update'), $this->rolePayload($jp, '', ''))
            ->assertSessionHasErrors('jp_id');

        $this->assertSame($jp->id, $attendance->fresh()->pic_active_id);
        $this->assertSame($this->operator[3]->id, MhActive::sole()->employee_id);
        $this->assertSame(0, EmployeeActive::count());
    }

    public function test_team_form_saves_operators_and_roles_atomically(): void
    {
        $this->kirim([1 => $this->operator[1]->id])->assertSessionMissing('error');
        $currentOperator = EmployeeActive::sole();
        $jp = PicActive::sole();
        $mh = MhActive::sole();
        $this->operator[2]->update(['role' => 'JP']);
        $selection = ['pos_id' => [$currentOperator->pos_id], 'employee_id' => [$this->operator[3]->id]];

        $this->patch(route('planning.roles.update'), $this->rolePayload($jp, $this->operator[2]->id, 'tidak-terdaftar') + $selection)
            ->assertSessionHasErrors('mh_id');
        $this->assertSame($currentOperator->id, EmployeeActive::sole()->id);
        $this->assertSame($jp->id, PicActive::sole()->id);
        $this->assertSame($mh->id, MhActive::sole()->id);

        $this->patch(route('planning.roles.update'), $this->rolePayload($jp, $this->operator[2]->id, $this->operator[4]->id) + $selection)
            ->assertSessionHasNoErrors()->assertSessionHas('success', 'Tim planning berhasil diperbarui.');
        $this->assertSame($this->operator[3]->id, EmployeeActive::sole()->employee_id);
        $this->assertSame($this->operator[2]->id, PicActive::sole()->employee_id);
        $this->assertSame($this->operator[4]->id, MhActive::sole()->employee_id);
    }

    private function rolePayload(PicActive $plan, string $jp, string $mh): array
    {
        return ['line' => $plan->line_id, 'shift' => $plan->shift_id,
            'active_from' => $plan->active_from, 'expired_at' => $plan->expired_at, 'jp_id' => $jp, 'mh_id' => $mh];
    }

    public function test_line_asan_tetap_boleh_diisi_sebagian(): void
    {
        $this->line->update(['name' => 'ASAN01']);
        $this->kirim([1 => '', 2 => $this->operator[1]->id, 3 => '', 4 => '', 5 => '', 6 => ''], [
            'pic_name' => null, 'mh_name' => null,
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertSame(1, EmployeeActive::count());
    }

    public function test_penanggung_jawab_yang_diisi_tetap_harus_valid(): void
    {
        $this->kirim([1 => $this->operator[1]->id], ['pic_name' => ['tidak-ada'], 'mh_name' => 'tidak-ada'])
            ->assertSessionHasErrors(['pic_name.0', 'mh_name']);
        $this->assertSame(0, EmployeeActive::count());
    }

    /** @dataProvider ruteHapus */
    public function test_planning_tanpa_operator_bisa_dihapus_tanpa_menyentuh_periode_lain(string $path, bool $allShifts): void
    {
        $this->kirim([1 => ''])->assertSessionMissing('error');
        $jp = PicActive::sole();
        $future = $jp->replicate();
        $future->active_from = now()->addWeeks(2)->toDateString();
        $future->expired_at = now()->addWeeks(2)->endOfWeek()->toDateString();
        $future->save();

        $this->delete($path, ['line' => $this->line->id, 'shift' => $this->shift->id,
            'active_from' => $allShifts ? [$jp->active_from] : $jp->active_from,
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertNull($jp->fresh());
        $this->assertSame(0, MhActive::count());
        $this->assertNotNull($future->fresh());
    }

    public static function ruteHapus(): array
    {
        return [['/employee/planning/destroy', false], ['/employee/planning/destroyLine', true]];
    }

    public function test_halaman_planning_tidak_memasang_required_pada_select_pos(): void
    {
        /*
         * required pada select yang disembunyikan select2 membuat submit gagal
         * tanpa pesan yang terlihat. Backend-nya sendiri menerima pengisian
         * sebagian, jadi atribut itu memang tidak pada tempatnya.
         */
        $html = $this->actingAs($this->user())
            ->get('/employee/planning/'.$this->origin->id)
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('name="employee_id[]"', $html);
        $this->assertStringNotContainsString('name="employee_id[]" required', $html);
        $this->assertDoesNotMatchRegularExpression('/<select\b[^>]*name="(?:employee_id\[\]|pic_name\[\]|mh_name)"[^>]*\brequired\b/s', $html);
    }
}
