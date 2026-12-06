<?php

declare(strict_types=1);

namespace App\Console\Commands\Identity;

use App\Services\Identity\FaydaConnectionCheck;
use Illuminate\Console\Command;

/**
 * Check the Fayda connection settings (ADR 0058); the same checks as the
 * "Check connection" button in System Settings → Fayda.
 */
final class FaydaCheck extends Command
{
    protected $signature = 'fayda:check';

    protected $description = 'Check the Fayda national ID connection settings';

    public function handle(FaydaConnectionCheck $check): int
    {
        $failures = 0;
        foreach ($check->run() as $result) {
            $failures += $result['ok'] ? 0 : 1;
            $this->line('  '.($result['ok'] ? '<info>✓</info>' : '<error>✗</error>').' '.$result['check'].($result['detail'] !== '' ? ' — '.$result['detail'] : ''));
        }

        $this->newLine();
        $this->line($failures === 0 ? 'All checks passed.' : $failures.' check(s) failed.');

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}
