<?php

namespace App\Services;

use App\Models\Division;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class HeroApiClient
{
    public function getEmployees(): array
    {
        $baseUrl = (string) config('services.hero.base_url');
        $apiKey = (string) config('services.hero.api_key');

        if ($baseUrl === '' || $apiKey === '') {
            return [];
        }

        $cached = Cache::get('hero.employees');

        if (is_array($cached)) {
            return $cached;
        }

        $employees = $this->fetch($baseUrl, $apiKey, (int) config('services.hero.timeout', 15));

        if ($employees !== []) {
            Cache::put('hero.employees', $employees, now()->addHours(6));
        }

        return $employees;
    }

    public function candidatesFor(Division $division, array $existingNiks): array
    {
        $departments = $division->heroDepartmentNames();

        $candidates = [];

        foreach ($this->getEmployees() as $employee) {
            if ($employee['is_active'] !== true) {
                continue;
            }

            if (in_array($employee['nik'], $existingNiks, true)) {
                continue;
            }

            $department = trim((string) $employee['department']);

            $matched = false;

            foreach ($departments as $name) {
                if (strcasecmp($department, $name) === 0) {
                    $matched = true;

                    break;
                }
            }

            if (! $matched) {
                continue;
            }

            $candidates[] = $employee;
        }

        usort($candidates, fn ($a, $b) => strcasecmp((string) $a['name'], (string) $b['name']));

        return array_values($candidates);
    }

    private function fetch(string $baseUrl, string $apiKey, int $timeout): array
    {
        try {
            $response = Http::withHeaders(['X-API-Key' => $apiKey])
                ->timeout($timeout)
                ->acceptJson()
                ->get(rtrim($baseUrl, '/').'/api/employees');

            if (! $response->successful()) {
                Log::warning('HERO employees fetch failed', [
                    'status' => $response->status(),
                    'error' => $response->body(),
                ]);

                return [];
            }

            $json = $response->json();

            $rows = is_array($json) && array_key_exists('data', $json) ? $json['data'] : $json;

            if (! is_array($rows)) {
                return [];
            }

            $normalized = [];

            foreach ($rows as $row) {
                $nik = (string) data_get($row, 'nik', '');

                if ($nik === '') {
                    continue;
                }

                $normalized[] = [
                    'nik' => $nik,
                    'name' => (string) data_get($row, 'employee.fullname', ''),
                    'position' => (string) data_get($row, 'position.position_name', ''),
                    'department' => (string) data_get($row, 'position.department.department_name', ''),
                    'project' => (string) data_get($row, 'project.project_code', ''),
                    'is_active' => (bool) data_get($row, 'is_active', false),
                ];
            }

            return $normalized;
        } catch (\Throwable $e) {
            Log::warning('HERO employees fetch failed', [
                'status' => null,
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }
}
