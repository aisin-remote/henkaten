<?php

namespace Database\Seeders;

use App\Models\Origin;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public const DEFAULT_PASSWORD = 'password';

    public function run(): void
    {
        $origins = Origin::whereIn('name', OriginSeeder::DEFAULT_ORIGINS)
            ->orderBy('name')
            ->get()
            ->keyBy('name');

        if ($origins->isEmpty()) {
            $this->command?->warn('Origin belum tersedia. Jalankan OriginSeeder terlebih dahulu.');

            return;
        }

        $allOriginIds = $origins->pluck('id')->values()->all();
        $passwordHash = bcrypt(self::DEFAULT_PASSWORD);

        $accounts = [
            [
                'npk' => User::SYSTEM_ADMIN_NPK, // 111100
                'name' => 'System Admin',
                'role' => 'MGR',
                'origin_id' => json_encode($allOriginIds, JSON_THROW_ON_ERROR),
                'phone_number' => '081200000000',
                'is_trial' => false,
            ],
            [
                'npk' => '100001',
                'name' => 'Manager Multi-Origin',
                'role' => 'MGR',
                'origin_id' => json_encode(
                    array_values(array_filter([
                        $origins->get('DC')?->id,
                        $origins->get('MA')?->id,
                    ])),
                    JSON_THROW_ON_ERROR
                ),
                'phone_number' => '081200000001',
                'is_trial' => false,
            ],
            [
                'npk' => '999900',
                'name' => 'Trial Account',
                'role' => 'MGR',
                'origin_id' => '[]',
                'phone_number' => null,
                'is_trial' => true,
            ],
        ];

        $originPrefixes = [
            'DC' => '2000',
            'MA' => '3000',
            'ASSY' => '4000',
            'ELECTRIC' => '5000',
        ];

        $roleConfigs = [
            ['suffix' => '01', 'role' => 'JP', 'label' => 'JP'],
            ['suffix' => '02', 'role' => 'LDR', 'label' => 'Leader'],
            ['suffix' => '03', 'role' => 'SPV', 'label' => 'Supervisor'],
            ['suffix' => '04', 'role' => 'MGR', 'label' => 'Manager'],
        ];

        foreach ($originPrefixes as $originName => $prefix) {
            $origin = $origins->get($originName);
            if (! $origin) {
                continue;
            }

            foreach ($roleConfigs as $cfg) {
                $accounts[] = [
                    'npk' => $prefix.$cfg['suffix'],
                    'name' => "{$cfg['label']} {$originName}",
                    'role' => $cfg['role'],
                    'origin_id' => $origin->id,
                    'phone_number' => '0812'.$prefix.$cfg['suffix'],
                    'is_trial' => false,
                ];
            }
        }

        foreach ($accounts as $account) {
            User::updateOrCreate(
                ['npk' => $account['npk']],
                [
                    'name' => $account['name'],
                    'role' => $account['role'],
                    'origin_id' => $account['origin_id'],
                    'photo' => 'default.png',
                    'phone_number' => $account['phone_number'],
                    'password' => $passwordHash,
                    'is_trial' => $account['is_trial'],
                ]
            );
        }
    }
}
