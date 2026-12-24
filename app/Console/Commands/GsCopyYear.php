<?php

namespace App\Console\Commands;

use App\Models\AppraisalYear;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiCategory;
use App\Services\YearCopyService;
use App\Support\YearImpact;
use Illuminate\Console\Command;

class GsCopyYear extends Command
{
    protected $signature = 'gs:copy-year {from} {to} {--force} {--division=ACC_IT} {--confirm=} {--dry-run}';

    protected $description = 'Salin master KPI (kategori + KPI) dari satu tahun ke tahun baru.';

    public function handle(): int
    {
        $from = (int) $this->argument('from');
        $to = (int) $this->argument('to');

        $division = Division::where('code', $this->option('division'))->first();

        if (! $division) {
            $this->error("Kode divisi {$this->option('division')} tidak ditemukan.");

            return self::FAILURE;
        }

        $source = AppraisalYear::where('year', $from)
            ->where('division_id', $division->id)
            ->first();

        if (! $source) {
            $this->error("Tahun sumber {$from} tidak ditemukan.");

            return self::FAILURE;
        }

        if ($from === $to) {
            $this->error('Tahun sumber dan tujuan tidak boleh sama.');

            return self::FAILURE;
        }

        $target = AppraisalYear::where('year', $to)
            ->where('division_id', $division->id)
            ->first();

        if ($target && ! $this->option('force')) {
            $this->error("Tahun tujuan {$to} sudah ada. Gunakan --force untuk menimpa.");

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->line(YearImpact::summary(YearImpact::counts($division, $to), $from, $to));

            return self::SUCCESS;
        }

        if ($target && $this->option('force')) {
            $confirm = (string) $this->option('confirm');

            if ($confirm !== (string) $to) {
                $this->error("Operasi destruktif: wajib sertakan --confirm={$to}.");
                $this->line(YearImpact::summary(YearImpact::counts($division, $to), $from, $to));

                return self::FAILURE;
            }
        }

        app(YearCopyService::class)->copy($division, $from, $to, null, false);

        $kpiCount = Kpi::whereHas('year', fn ($q) => $q->where('year', $to)->where('division_id', $division->id))->count();
        $categoryCount = KpiCategory::whereHas('year', fn ($q) => $q->where('year', $to)->where('division_id', $division->id))->count();

        $this->info("Salinan selesai: tahun {$to} ({$categoryCount} kategori, {$kpiCount} KPI).");

        return self::SUCCESS;
    }
}
