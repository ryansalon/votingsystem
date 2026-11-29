<?php

namespace App\Services;

use App\Models\Election;
use App\Models\Student;

class RegistryService
{
    public function electionExistsForTerm(string $schoolYear, string $semester): bool
    {
        return Election::query()
            ->where('school_year', $schoolYear)
            ->where('semester', $semester)
            ->exists();
    }

    public function ensureSnapshot(string $schoolYear, string $semester): void
    {
        $paths = $this->paths($schoolYear, $semester);
        if (!is_dir($paths['dir'])) {
            @mkdir($paths['dir'], 0775, true);
        }
        if (is_file($paths['json'])) {
            return;
        }
        $rows = Student::query()
            ->where('school_year', $schoolYear)
            ->where('semester', $semester)
            ->orderBy('last_name')
            ->get();

        $lines = '';
        foreach ($rows as $s) {
            $lines .= json_encode([
                'student_id' => $s->student_id,
                'full_name' => $s->full_name,
                'institute' => $s->institute_name,
                'program' => $s->program_name,
                'year_level' => $s->year_level,
                'semester' => $s->semester,
                'school_year' => $s->school_year,
                'status' => $s->status,
            ]) . PHP_EOL;
        }
        @file_put_contents($paths['json'], $lines, LOCK_EX);
    }

    public function appendStudent(Student $student): void
    {
        $paths = $this->paths($student->school_year, $student->semester);
        if (!is_dir($paths['dir'])) {
            @mkdir($paths['dir'], 0775, true);
        }
        $line = json_encode([
            'student_id' => $student->student_id,
            'full_name' => $student->full_name,
            'institute' => $student->institute_name,
            'program' => $student->program_name,
            'year_level' => $student->year_level,
            'semester' => $student->semester,
            'school_year' => $student->school_year,
            'status' => $student->status,
        ]) . PHP_EOL;
        @file_put_contents($paths['json'], $line, FILE_APPEND | LOCK_EX);
    }

    private function paths(string $schoolYear, string $semester): array
    {
        $sy = preg_replace('/[^0-9\-]/', '', $schoolYear);
        $sem = preg_replace('/[^A-Za-z0-9]/', '', $semester);
        $dir = storage_path('app/private/registry_docs');
        return [
            'dir' => $dir,
            'json' => $dir . DIRECTORY_SEPARATOR . "registry_{$sy}_{$sem}.jsonl",
        ];
    }
}
