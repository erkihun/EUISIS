<?php

declare(strict_types=1);

return [
    'archived_successfully' => 'Record moved to the Recycle Bin.',
    'deleted_successfully' => 'Record permanently deleted.',
    'deleted_all' => ':count records permanently deleted.',
    'deleted_all_with_skipped' => ':count records permanently deleted. :skipped were kept because other records still use them.',
    'restored_successfully' => 'Record restored successfully.',
    'restore_conflict' => 'Cannot restore record because a conflict exists.',
    'force_delete_conflict' => 'Cannot permanently delete this record because other records still reference it.',
    'types' => [
        'organizations' => 'Organizations',
        'organization_types' => 'Organization Types',
        'organization_units' => 'Organization Units',
        'organization_unit_types' => 'Organization Unit Types',
        'positions' => 'Positions',
        'service_types' => 'Service Types',
        'entitlement_rules' => 'Entitlement Rules',
        'code_rules' => 'Code Rules',
    ],
];
