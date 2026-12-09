<?php

declare(strict_types=1);

namespace Modules\IdCards\Infrastructure\Console;

use Illuminate\Console\Command;
use Modules\IdCards\Application\Services\CardQrSigner;

/**
 * Makes a key pair for signing card QR codes (ADR 0067) and prints the lines
 * for the environment file. It writes nothing: the private key is a secret
 * and goes where the server's other secrets are kept.
 */
final class GenerateQrSigningKey extends Command
{
    protected $signature = 'id-cards:qr-signing-key {key-id=1 : Short name of the new key (letters and digits, up to 8)}';

    protected $description = 'Generate a key pair for signing ID card QR codes and print its environment lines';

    public function handle(): int
    {
        $keyId = (string) $this->argument('key-id');
        if (preg_match('/^[A-Za-z0-9]{1,8}$/D', $keyId) !== 1) {
            $this->error('The key id must be 1 to 8 letters or digits.');

            return self::FAILURE;
        }

        $pair = CardQrSigner::generateKeyPair();

        $this->line('ID_CARD_QR_SIGNING_KEY_ID='.$keyId);
        $this->line('ID_CARD_QR_SIGNING_PRIVATE_KEY='.$pair['private']);
        $this->newLine();
        $this->comment('Keep the private key secret. When this key is later replaced, keep its cards verifying by adding');
        $this->comment('this entry to ID_CARD_QR_RETIRED_PUBLIC_KEYS (comma-separated):');
        $this->line($keyId.'='.$pair['public']);

        return self::SUCCESS;
    }
}
