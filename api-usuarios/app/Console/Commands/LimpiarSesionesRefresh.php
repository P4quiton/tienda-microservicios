<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\RefreshSession;
use Illuminate\Console\Command;

class LimpiarSesionesRefresh extends Command
{
    protected $signature = 'usuarios:limpiar-sesiones';

    protected $description = 'Elimina las sesiones de renovacion expiradas';

    public function handle(): int
    {
        $deleted = RefreshSession::where(
            'expira_en',
            '<=',
            now()
        )->delete();

        $this->info(
            "Sesiones expiradas eliminadas: {$deleted}"
        );

        return self::SUCCESS;
    }
}
