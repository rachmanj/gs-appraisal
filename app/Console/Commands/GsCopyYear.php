<?php

namespace App\Console\Commands;

use App\Models\AppraisalYear;
use App\Models\Division;
use App\Models\Kpi;
use App\Models\KpiCategory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class GsCopyYear extends Command
{
    protected $signature = 'gs:copy-year {from} {to} {--force} {--division=ACC_IT}';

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

        DB::transaction(function () use ($source, $division, $to) {
            AppraisalYear::where('year', $to)->where('division_id', $division->id)->delete();

            $newYear = AppraisalYear::create([
                'division_id' => $division->id,
                'year' => $to,
                'status' => 'open',
                'manager_name' => $source->manager_name,
                'finance_director_name' => $source->finance_director_name,
                'operation_director_name' => $source->operation_director_name,
                'gm_operation_name' => $source->gm_operation_name,
                'bobot_dept' => $source->bobot_dept,
                'bobot_audit' => $source->bobot_audit,
            ]);

            $categoryMap = [];

            foreach ($source->categories()->orderBy('sort')->get() as $category) {
                $newCategory = KpiCategory::create([
                    'year_id' => $newYear->id,
                    'name' => $category->name,
                    'sort' => $category->sort,
                ]);

                $categoryMap[$category->id] = $newCategory->id;
            }

            foreach ($source->kpis()->orderBy('sort')->get() as $kpi) {
                Kpi::create([
                    'year_id' => $newYear->id,
                    'category_id' => $categoryMap[$kpi->category_id] ?? null,
                    'sort' => $kpi->sort,
                    'plan_activity' => $kpi->plan_activity,
                    'satuan' => $kpi->satuan,
                    'indikator' => $kpi->indikator,
                    'target_number' => $kpi->target_number,
                    'target_month' => $kpi->target_month,
                    'annual_realisasi' => null,
                    'is_annual' => $kpi->is_annual,
                    'is_active' => $kpi->is_active,
                ]);
            }
        });

        $kpiCount = Kpi::whereHas('year', fn ($q) => $q->where('year', $to)->where('division_id', $division->id))->count();
        $categoryCount = KpiCategory::whereHas('year', fn ($q) => $q->where('year', $to)->where('division_id', $division->id))->count();

        $this->info("Salinan selesai: tahun {$to} ({$categoryCount} kategori, {$kpiCount} KPI).");

        return self::SUCCESS;
    }
}
