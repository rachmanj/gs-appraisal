<?php

namespace App\Console\Commands;

use App\Models\YearSnapshot;
use App\Services\YearSnapshotService;
use Illuminate\Console\Command;

class GsRestoreYear extends Command
{
    protected $signature = 'gs:restore-year {snapshot} {--yes}';

    protected $description = 'Pulihkan tahun dari snapshot (opsi --yes wajib).';

    public function handle(): int
    {
        $snapshot = YearSnapshot::find($this->argument('snapshot'));

        if (! $snapshot) {
            $this->error('Snapshot tidak ditemukan.');

            return self::FAILURE;
        }

        if (! $this->option('yes')) {
            $this->error('Gunakan --yes');

            return self::FAILURE;
        }

        $counts = app(YearSnapshotService::class)->restore($snapshot, null);

        $this->info('Pemulihan selesai.');

        foreach ($counts as $table => $count) {
            $this->line("{$table}: {$count}");
        }

        return self::SUCCESS;
    }
}
