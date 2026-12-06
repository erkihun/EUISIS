<?php

declare(strict_types=1);

namespace App\Console\Commands\Identity;

use App\Services\Identity\FaydaKeyStore;
use Illuminate\Console\Command;

/**
 * Create this system's Fayda signing key and print the public half as a JWK
 * for registration with the National ID Program (ADR 0058). The same as the
 * "Create key" button in System Settings → Fayda.
 */
final class FaydaKeys extends Command
{
    protected $signature = 'fayda:keys {--force : Replace an existing key (the new public key must be registered again)}';

    protected $description = 'Create the Fayda relying-party key pair and print the public JWK to register';

    public function handle(FaydaKeyStore $keys): int
    {
        if ($keys->exists() && ! $this->option('force')) {
            $this->info('A key already exists at '.$keys->path().'. Its public JWK:');
        } else {
            $keys->generate();
            $this->info('Created '.$keys->path().'. Keep it out of backups that leave the server.');
        }

        $this->line((string) json_encode($keys->publicJwk(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $this->newLine();
        $this->line('Send this public key to the National ID Program.');

        return self::SUCCESS;
    }
}
