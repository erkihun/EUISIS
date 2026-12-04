<?php

declare(strict_types=1);

test('positions index is a filtered table like the employee list, not a structure tree', function (): void {
    $source = file_get_contents(dirname(__DIR__, 2).'/resources/js/Pages/Positions/Index.tsx');

    expect($source)
        ->toContain('<table')
        ->toContain('<FilterPanel')
        ->toContain('<ListPagination')
        ->toContain('showOrganizationColumn')
        ->toContain("t('positions.columnPositionNumber')")
        ->toContain("t('positions.occupancyFilter')")
        // The occupancy column says only held or vacant; the holder is on the position page.
        ->toContain("t('positions.seatHeld')")
        ->not->toContain("t('positions.columnHolder')")
        ->not->toContain('<ScopedOrganizationStructure')
        ->not->toContain('UnitNodeItem')
        ->not->toContain('<OrganizationTreePreview');
});

test('positions index labels are localized in both languages', function (): void {
    $english = file_get_contents(dirname(__DIR__, 2).'/resources/js/i18n/en/positions.ts');
    $amharic = file_get_contents(dirname(__DIR__, 2).'/resources/js/i18n/am/positions.ts');

    foreach (['registryTitle', 'columnPositionNumber', 'occupancyFilter', 'allOrganizations', 'allOrganizationUnits', 'allJobFamilies', 'seatVacant', 'seatHeld'] as $key) {
        expect($english)->toContain("{$key}:")
            ->and($amharic)->toContain("{$key}:");
    }
});
