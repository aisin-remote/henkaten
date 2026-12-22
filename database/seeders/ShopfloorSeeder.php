<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\EmployeeSkill;
use App\Models\HenkatenManagement;
use App\Models\Line;
use App\Models\Machine;
use App\Models\MinimumSkill;
use App\Models\Origin;
use App\Models\Position;
use App\Models\Skill;
use App\Models\SystemSetting;
use App\Services\LineMapLayout;
use App\Services\MachineMap;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class ShopfloorSeeder extends Seeder
{
    public const LINE_BLUEPRINTS = [
        'DC' => [
            ['name' => 'DCAA01', 'photo' => 'DC-line.png', 'code_prefix' => 'DC01'],
            ['name' => 'DCAA02', 'photo' => 'DC-line.png', 'code_prefix' => 'DC02'],
        ],
        'MA' => [
            ['name' => 'MA003', 'photo' => 'MA3.png', 'code_prefix' => 'MA03'],
            ['name' => 'MA004', 'photo' => 'MA4.png', 'code_prefix' => 'MA04'],
        ],
        'ASSY' => [
            ['name' => 'AS001', 'photo' => 'AS1.png', 'code_prefix' => 'AS01'],
            ['name' => 'AS002', 'photo' => 'AS2.png', 'code_prefix' => 'AS02'],
        ],
        'ELECTRIC' => [
            ['name' => 'AS501', 'photo' => 'AS501.png', 'code_prefix' => 'EL51'],
            ['name' => 'AS521', 'photo' => 'AS521.png', 'code_prefix' => 'EL52'],
        ],
    ];

    public const SKILL_BLUEPRINTS = [
        'DC' => ['Die Casting', 'Trimming', 'Laser Marking'],
        'MA' => ['CNC Machining', 'Washing', 'Leak Testing'],
        'ASSY' => ['Sub Assembly', 'Press Fitting', 'Final Check'],
        'ELECTRIC' => ['Soldering', 'Harness Routing', 'Function Test'],
    ];

    public const EMPLOYEE_BLUEPRINTS = [
        'DC' => [
            'prefix' => '21',
            'spv' => 'Budi Santoso',
            'leader' => 'Agus Pratama',
            'jps' => ['Dedi Kurniawan', 'Rina Wijaya'],
            'operators' => ['Andi Saputra', 'Siti Aminah', 'Fajar Nugroho', 'Dewi Lestari', 'Rizki Ramadhan', 'Hendra Gunawan'],
        ],
        'MA' => [
            'prefix' => '31',
            'spv' => 'Eko Prasetyo',
            'leader' => 'Taufik Hidayat',
            'jps' => ['Yusuf Maulana', 'Nadia Putri'],
            'operators' => ['Arif Wibowo', 'Lia Kartika', 'Bagas Setiawan', 'Maya Sari', 'Dimas Aditya', 'Fitri Handayani'],
        ],
        'ASSY' => [
            'prefix' => '41',
            'spv' => 'Hadi Wijaya',
            'leader' => 'Wahyu Saputro',
            'jps' => ['Imam Syafii', 'Ratna Kusuma'],
            'operators' => ['Reza Pahlevi', 'Wulan Dari', 'Ilham Akbar', 'Putri Maharani', 'Galih Permana', 'Sari Rahayu'],
        ],
        'ELECTRIC' => [
            'prefix' => '51',
            'spv' => 'Slamet Riyadi',
            'leader' => 'Joko Susilo',
            'jps' => ['Kurnia Sandi', 'Ayu Lestari'],
            'operators' => ['Bayu Krisna', 'Citra Kirana', 'Doni Setiadi', 'Intan Permata', 'Nanda Pratama', 'Tia Novita'],
        ],
    ];

    public function run(): void
    {
        $origins = Origin::whereIn('name', OriginSeeder::DEFAULT_ORIGINS)
            ->get()
            ->keyBy('name');

        if ($origins->isEmpty()) {
            $this->command?->warn('Origin belum tersedia. Jalankan OriginSeeder terlebih dahulu.');

            return;
        }

        foreach (OriginSeeder::DEFAULT_ORIGINS as $originName) {
            $origin = $origins->get($originName);
            if (! $origin) {
                continue;
            }

            $skillsByName = $this->seedSkills($origin);
            $lines = $this->seedLinesAndPositions($origin, $skillsByName);
            $this->seedMachines($origin, $lines);
            $this->seedEmployeesAndSkills($origin, $skillsByName);
            $this->seedHenkatenManagements($origin);
            $this->seedSystemSettings($origin);
        }
    }

    private function seedSkills(Origin $origin): array
    {
        $skillNames = self::SKILL_BLUEPRINTS[$origin->name] ?? ['General Operation'];
        $skillsByName = [];

        foreach ($skillNames as $name) {
            foreach (['0', '1', '2', '3', '4'] as $level) {
                $skill = Skill::firstOrCreate([
                    'origin_id' => $origin->id,
                    'name' => $name,
                    'level' => $level,
                ]);
                $skillsByName[$name][$level] = $skill;
            }
        }

        return $skillsByName;
    }

    private function seedLinesAndPositions(Origin $origin, array $skillsByName): array
    {
        $blueprints = self::LINE_BLUEPRINTS[$origin->name] ?? [];
        $skillNames = array_keys($skillsByName);
        $lines = [];

        // Koordinat persentase posisi operator di kanvas denah (4 pos)
        $markerPercents = [
            '1' => [28, 42],
            '2' => [44, 42],
            '3' => [60, 42],
            '4' => [74, 42],
        ];

        foreach ($blueprints as $idx => $bp) {
            $line = Line::firstOrCreate(
                ['origin_id' => $origin->id, 'name' => $bp['name']],
                [
                    'photo' => $bp['photo'],
                    'total_emp' => count($markerPercents),
                    'status_man' => 'running',
                    'status_method' => 'running',
                    'status_machine' => 'running',
                    'status_material' => 'running',
                    'is_active' => true,
                ]
            );

            $imageSize = @getimagesize(public_path('assets/images/'.$bp['photo'])) ?: [2617, 1745];
            [$mapW, $mapH] = $imageSize;

            foreach ($markerPercents as $pos => [$leftPct, $topPct]) {
                // Invers rumus di addLine.blade.php: $leftPct = $left * 10.8 / $mapW * 100
                $left = (int) round(($leftPct / 100) * $mapW / 10.8);
                $top = (int) round(($topPct / 100) * $mapH / 10.8);

                Position::updateOrCreate(
                    ['line_id' => $line->id, 'pos' => (string) $pos],
                    [
                        'top' => $top,
                        'left' => $left,
                        'size' => 14,
                    ]
                );

                // Kaitkan minimum skill per pos dengan level 2 (supaya mudah uji validasi & warning)
                $skillName = $skillNames[((int) $pos - 1) % count($skillNames)];
                $minSkill = $skillsByName[$skillName]['2'] ?? null;
                if ($minSkill) {
                    MinimumSkill::firstOrCreate([
                        'line_id' => $line->id,
                        'pos' => (string) $pos,
                        'skill_id' => $minSkill->id,
                    ]);
                }
            }

            $lines[] = ['model' => $line, 'meta' => $bp, 'index' => $idx];
        }

        return $lines;
    }

    private function seedMachines(Origin $origin, array $lines): void
    {
        foreach ($lines as $entry) {
            /** @var Line $line */
            $line = $entry['model'];
            $prefix = $entry['meta']['code_prefix'];
            $layout = LineMapLayout::forPhoto($line->photo);

            $objects = collect($layout['objects'] ?? [])
                ->sortBy('id')
                ->values();

            // Prioritaskan objek bertipe mesin/cnc/press/tester/robot agar indikator peta ISO jelas
            $preferred = $objects->filter(fn ($obj) => in_array(
                strtolower((string) ($obj['jenis'] ?? '')),
                ['mesin', 'cnc', 'press', 'tester', 'robot'],
                true
            ))->values();

            $targets = $preferred->count() >= 2 ? $preferred->take(2) : $objects->take(2);

            if ($targets->isEmpty()) {
                // Fallback jika file map belum tersedia untuk foto line ini
                foreach ([1, 2] as $n) {
                    Machine::firstOrCreate(
                        ['code' => "{$prefix}-MC0{$n}"],
                        [
                            'name' => "Mesin {$line->name} #{$n}",
                            'origin_id' => $origin->id,
                            'line_id' => $line->id,
                            'position' => "Pos {$n}",
                            'is_active' => true,
                        ]
                    );
                }

                continue;
            }

            foreach ($targets as $i => $object) {
                $num = $i + 1;
                $label = trim((string) ($object['nama'] ?? ''));
                $kind = ucfirst((string) ($object['jenis'] ?? 'Machine'));
                $machineName = $label !== '' ? $label : "{$kind} {$line->name} #{$num}";

                $machine = Machine::updateOrCreate(
                    ['code' => "{$prefix}-MC0{$num}"],
                    [
                        'name' => $machineName,
                        'origin_id' => $origin->id,
                        'line_id' => $line->id,
                        'position' => 'Pos '.$num,
                        'is_active' => true,
                    ]
                );

                // Tautkan ke objek nyata pada map ISO bila belum dipakai mesin lain
                if ($layout) {
                    $key = MachineMap::targetKey($line, $layout, $object);
                    $alreadyTaken = $machine->mapPosition && $machine->mapPosition->target_key === $key;
                    if (! $alreadyTaken) {
                        $takenByOther = \App\Models\MachineMapPosition::where('target_key', $key)
                            ->where('machine_id', '<>', $machine->id)
                            ->exists();
                        if (! $takenByOther) {
                            MachineMap::bind($machine, $line, (int) $object['id'], $key);
                        }
                    }
                }
            }
        }
    }

    private function seedEmployeesAndSkills(Origin $origin, array $skillsByName): void
    {
        $bp = self::EMPLOYEE_BLUEPRINTS[$origin->name] ?? null;
        if (! $bp) {
            return;
        }

        $prefix = $bp['prefix'];
        $activeUntil = Carbon::now()->addYears(2)->toDateString();

        $roster = [
            ['npk' => "{$prefix}0001", 'name' => $bp['spv'], 'role' => 'SPV'],
            ['npk' => "{$prefix}0002", 'name' => $bp['leader'], 'role' => 'Leader'],
        ];

        foreach ($bp['jps'] as $i => $name) {
            $roster[] = ['npk' => "{$prefix}001".($i + 1), 'name' => $name, 'role' => 'JP'];
        }

        foreach ($bp['operators'] as $i => $name) {
            $roster[] = ['npk' => "{$prefix}010".($i + 1), 'name' => $name, 'role' => 'Operator'];
        }

        $skillNames = array_keys($skillsByName);

        foreach ($roster as $idx => $person) {
            $employee = Employee::updateOrCreate(
                ['npk' => $person['npk']],
                [
                    'origin_id' => $origin->id,
                    'name' => $person['name'],
                    'role' => $person['role'],
                    'status' => 'active',
                    'photo' => 'default.png',
                ]
            );

            // Beri skill ke seluruh karyawan; operator terakhir sengaja diberi level 1 untuk uji validasi minimum skill
            $isTrainee = $person['role'] === 'Operator' && $idx === count($roster) - 1;
            foreach ($skillNames as $sIdx => $skillName) {
                $targetLevel = match ($person['role']) {
                    'SPV', 'Leader' => '4',
                    'JP' => '3',
                    default => $isTrainee ? '1' : ($sIdx % 2 === 0 ? '3' : '2'),
                };

                $skill = $skillsByName[$skillName][$targetLevel] ?? null;
                if (! $skill) {
                    continue;
                }

                EmployeeSkill::updateOrCreate(
                    ['employee_id' => $employee->id, 'skill_id' => $skill->id],
                    ['active_until' => $activeUntil]
                );
            }
        }
    }

    private function seedHenkatenManagements(Origin $origin): void
    {
        $items = [
            ['table_no' => 'M-01', '4M' => 'man', 'henkaten_item' => 'Penggantian operator karena absen/sakit/cuti'],
            ['table_no' => 'M-02', '4M' => 'man', 'henkaten_item' => 'Penempatan operator baru atau trainee di line'],
            ['table_no' => 'MC-01', '4M' => 'machine', 'henkaten_item' => 'Trouble mesin / alarm stop mendadak'],
            ['table_no' => 'MC-02', '4M' => 'machine', 'henkaten_item' => 'Perubahan dies, jig, fixture, atau tooling'],
            ['table_no' => 'MT-01', '4M' => 'method', 'henkaten_item' => 'Perubahan instruksi kerja (WI/S) atau parameter proses'],
            ['table_no' => 'MT-02', '4M' => 'method', 'henkaten_item' => 'Perubahan urutan kerja atau metode pengecekan'],
            ['table_no' => 'MD-01', '4M' => 'material', 'henkaten_item' => 'Perubahan lot/supplier material atau sub-part'],
            ['table_no' => 'MD-02', '4M' => 'material', 'henkaten_item' => 'Material NG / ditemukan cacat permukaan saat produksi'],
        ];

        foreach ($items as $item) {
            HenkatenManagement::firstOrCreate([
                'origin_id' => $origin->id,
                'table_no' => $item['table_no'],
                '4M' => $item['4M'],
                'henkaten_item' => $item['henkaten_item'],
            ]);
        }
    }

    private function seedSystemSettings(Origin $origin): void
    {
        SystemSetting::firstOrCreate(
            [
                'origin_id' => $origin->id,
                'key' => SystemSetting::SHOW_UNSCANNED_EMPLOYEES_ON_MAP,
            ],
            [
                'value' => $origin->name === 'ELECTRIC' ? '1' : '0',
            ]
        );
    }
}
