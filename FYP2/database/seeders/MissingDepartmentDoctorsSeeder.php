<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class MissingDepartmentDoctorsSeeder extends Seeder
{
    public function run(): void
    {
        $demoDoctors = [
            'DEPT-DERMATOLOGY' => ['Dr Aisha Rahman', 'Dermatology'],
            'DEPT-ENT' => ['Dr Daniel Tan', 'Otolaryngology'],
            'DEPT-GASTROENTEROLOGY' => ['Dr Mei Ling Wong', 'Gastroenterology'],
            'DEPT-INFECTIOUS-DISEASE' => ['Dr Farid Hassan', 'Infectious Disease'],
            'DEPT-INTERNAL-MEDICINE' => ['Dr Priya Nair', 'Internal Medicine'],
            'DEPT-NEUROLOGY' => ['Dr Amirul Hakim', 'Neurology'],
            'DEPT-OBSTETRICS-GYNAECOLOGY' => ['Dr Sarah Lim', 'Obstetrics & Gynaecology'],
            'DEPT-ORTHOPAEDICS' => ['Dr Jason Lee', 'Orthopaedics'],
            'DEPT-RESPIRATORY-MEDICINE' => ['Dr Nur Izzati', 'Respiratory Medicine'],
        ];

        DB::transaction(function () use ($demoDoctors): void {
            $lastSequence = DB::table('doctor')
                ->where('doctorId', 'like', 'DOC-%')
                ->pluck('doctorId')
                ->reduce(function (int $highest, string $doctorId): int {
                    return preg_match('/^DOC-(\d+)$/', $doctorId, $matches)
                        ? max($highest, (int) $matches[1])
                        : $highest;
                }, 0);

            foreach ($demoDoctors as $deptId => [$name, $specialization]) {
                if (! DB::table('department')->where('deptId', $deptId)->exists()) {
                    continue;
                }

                if (DB::table('doctor')->where('deptId', $deptId)->exists()) {
                    continue;
                }

                do {
                    $doctorId = 'DOC-' . str_pad((string) ++$lastSequence, 6, '0', STR_PAD_LEFT);
                } while (DB::table('doctor')->where('doctorId', $doctorId)->exists());

                $emailSlug = Str::slug($deptId);
                DB::table('doctor')->insert([
                    'doctorId' => $doctorId,
                    'fullName' => $name,
                    'specialization' => $specialization,
                    'deptId' => $deptId,
                    'isAvailable' => 1,
                    'WorkstationId' => null,
                    'doctorPassword' => Hash::make('12345678'),
                    'email' => 'demo.' . $emailSlug . '@hospital.local',
                ]);
            }
        });
    }
}
