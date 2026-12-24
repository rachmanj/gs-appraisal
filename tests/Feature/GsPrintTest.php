<?php

namespace Tests\Feature;

use App\Models\Division;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class GsPrintTest extends TestCase
{
    use RefreshDatabase;

    public function test_cetak_2025_returns_valid_pdf_with_expected_content(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();

        $admin = $this->makeAdmin();

        $response = $this->actingAs($admin)->get('/years/2025/cetak');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');

        $content = $response->getContent();
        $this->assertGreaterThan(20000, strlen($content), 'PDF harus lebih besar dari 20 KB.');

        $process = new Process(['pdftotext', '-', '-']);
        $process->setInput($content);
        $process->run();
        $text = $process->getOutput();

        $this->assertStringContainsString('RACHMAN YULIKISWANTO', $text);
        $this->assertStringContainsString('0.9929', $text);
        $this->assertStringContainsString('OUTSTANDING', $text);
    }

    public function test_staff_can_cetak_pdf(): void
    {
        $this->artisan('gs:import-2025', ['--fresh' => true])->assertSuccessful();

        $staff = $this->makeStaff();

        $this->actingAs($staff)
            ->get('/years/2025/cetak')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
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

    private function makeStaff(): User
    {
        $division = Division::firstOrCreate(['code' => 'ACC_IT'], ['name' => 'ACCOUNTING & IT']);

        return User::create([
            'name' => 'Staff Satu',
            'username' => 'staff1',
            'email' => null,
            'role' => 'staff',
            'division_id' => $division->id,
            'password' => 'secret-123',
        ]);
    }
}
