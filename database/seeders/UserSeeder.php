<?php

namespace Database\Seeders;

use App\Models\Division;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $divisions = Division::query()->pluck('id', 'code');
        $defaultPassword = 'Password123!';

        $users = [
            [
                'email' => 'superadmin@kemenag-tmg.test',
                'nip' => '198001012005011001',
                'name' => 'Super Admin SIDILAN',
                'role' => 'super_admin',
                'division_id' => null,
                'password' => $defaultPassword,
                'is_active' => true,
            ],
            [
                'email' => 'admin.kepeg@kemenag-tmg.test',
                'nip' => '198501012010011001',
                'name' => 'Admin Kepegawaian',
                'role' => 'admin',
                'division_id' => $divisions['KEPEG'],
                'password' => $defaultPassword,
                'is_active' => true,
            ],
            [
                'email' => 'admin.keu@kemenag-tmg.test',
                'nip' => '198602022011011002',
                'name' => 'Admin Keuangan',
                'role' => 'admin',
                'division_id' => $divisions['KEU'],
                'password' => $defaultPassword,
                'is_active' => true,
            ],
            [
                'email' => 'admin.tu@kemenag-tmg.test',
                'nip' => '198703032012011003',
                'name' => 'Admin Perencanaan & TU',
                'role' => 'admin',
                'division_id' => $divisions['TU'],
                'password' => $defaultPassword,
                'is_active' => true,
            ],
            [
                'email' => 'pegawai@kemenag-tmg.test',
                'nip' => '199204152019031005',
                'name' => 'Budi Santoso',
                'role' => 'pegawai',
                'division_id' => null,
                'password' => $defaultPassword,
                'is_active' => true,
            ],
        ];

        foreach ($users as $user) {
            User::updateOrCreate(
                ['email' => $user['email']],
                $user
            );
        }
    }
}
