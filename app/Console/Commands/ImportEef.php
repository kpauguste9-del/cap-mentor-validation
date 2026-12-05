<?php

namespace App\Console\Commands;

use App\Services\Eef\Corpus;
use Illuminate\Console\Command;

class ImportEef extends Command
{
    protected $signature = 'cap:import-eef';

    protected $description = 'Indexe les PDF EEF locaux, par page, sans appeler de fournisseur externe';

    public function handle(Corpus $corpus): int
    {
        $files = glob(config('eef.folder').'/*.pdf') ?: [];
        if (! $files) {
            $this->error('Aucun PDF EEF.');

            return self::FAILURE;
        }
        foreach ($files as $file) {
            $this->line('Extraction : '.basename($file));
            try {
                $result = $corpus->index($file);
            } catch (\Throwable $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
            $this->info($result['chunks'].' passages'.($result['ocr'] ? ' — OCR local' : '').($result['unchanged'] ? ' — inchangé' : ''));
        }

        return self::SUCCESS;
    }
}
