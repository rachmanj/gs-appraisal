<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class GsExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_ekspor_2025_returns_xlsx_with_56_kpi_rows(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();

        $admin = $this->makeAdmin();

        $response = $this->actingAs($admin)->get('/years/2025/ekspor');

        $response->assertOk();
        $response->assertHeader(
            'Content-Type',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );

        $tmp = storage_path('framework/cache/gs-export-test.xlsx');
        file_put_contents($tmp, $response->getContent());

        $spreadsheet = IOFactory::load($tmp);

        @unlink($tmp);

        $kpiSheet = $spreadsheet->getSheetByName('KPI');
        $this->assertNotNull($kpiSheet, 'Sheet KPI harus ada.');

        $this->assertSame(57, $kpiSheet->getHighestRow(), 'Harus ada 1 header + 56 baris data.');

        $this->assertNotNull($spreadsheet->getSheetByName('RESULT'), 'Sheet RESULT harus ada.');
    }

    private function makeAdmin(): User
    {
        return User::create([
            'name' => 'Rachman Yulikiswanto',
            'username' => 'rachmanj',
            'email' => null,
            'role' => 'admin',
            'password' => 'secret-123',
        ]);
    }
}
