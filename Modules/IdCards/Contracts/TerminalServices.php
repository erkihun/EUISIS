<?php

declare(strict_types=1);

namespace Modules\IdCards\Contracts;

use Illuminate\Http\Request;
use Modules\IdCards\Contracts\Data\TerminalServiceOutcome;
use Modules\IdCards\Contracts\Data\TerminalServiceRequest;

/**
 * Extension point: the services a card terminal can stand in front of.
 *
 * The module registers terminals and verifies the card presented at one; it
 * knows a terminal's service point and cafeteria only as ids. The application
 * fills this contract from the modules that own those services (Entitlements,
 * Cafeteria), so the ID card module depends on neither.
 */
interface TerminalServices
{
    /** @return list<array{id: string, name: string}> */
    public function servicePoints(): array;

    /** @return list<array{id: string, name_en: string}> */
    public function cafeterias(): array;

    /** @return list<string> */
    public function serviceTypeCodes(): array;

    /**
     * @param  list<string>  $ids
     * @return array<string, array{id: string, name: string}>
     */
    public function servicePointsById(array $ids): array;

    /**
     * @param  list<string>  $ids
     * @return array<string, array{id: string, name_en: string}>
     */
    public function cafeteriasById(array $ids): array;

    /** Checks, and when asked records, the service for a verified card at a terminal. */
    public function serve(TerminalServiceRequest $service, Request $request): TerminalServiceOutcome;
}
