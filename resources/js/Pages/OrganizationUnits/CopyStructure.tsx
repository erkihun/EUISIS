import { useEffect, useMemo, useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageHeader from '@/Components/PageHeader';
import LocalizedDatePicker from '@/Components/Calendar/LocalizedDatePicker';
import { useLocale } from '@/hooks/useLocale';
import { localizedName } from '@/utils/localizedName';

import { actionLinkClassName, cx, selectClassName, Button, FieldError, FormLabel, Input } from '@/Components/ui';

interface OrgOption {
    id: string;
    code: string;
    name_en: string;
    name_am: string | null;
}

interface UnitNode {
    id: string;
    code: string;
    name_en: string;
    name_am: string | null;
    children?: UnitNode[];
}

type FlatUnit = UnitNode & { depth: number; parentId: string | null };

interface Props {
    organizations: OrgOption[];
    sourceOrganizationId: string | null;
    canCopyPositions: boolean;
    canCopyRelationships: boolean;
}

type FormData = {
    source_organization_id: string;
    source_unit_id: string;
    target_organization_id: string;
    target_parent_unit_id: string;
    copy_positions: boolean;
    copy_functional_relationships: boolean;
    name_prefix: string;
    name_suffix: string;
    status: string;
    effective_from: string;
};

/** Flatten a unit tree into display order, keeping depth and parent. */
function flattenUnits(units: UnitNode[], depth = 0, parentId: string | null = null): FlatUnit[] {
    const result: FlatUnit[] = [];
    for (const unit of units) {
        result.push({ ...unit, depth, parentId });
        if (unit.children && unit.children.length > 0) {
            result.push(...flattenUnits(unit.children, depth + 1, unit.id));
        }
    }
    return result;
}

/** Load an organization's unit tree (flattened) whenever the id changes. */
function useUnitTree(organizationId: string): { units: FlatUnit[]; loading: boolean } {
    const [units, setUnits] = useState<FlatUnit[]>([]);
    const [loading, setLoading] = useState(false);

    useEffect(() => {
        if (!organizationId) {
            setUnits([]);
            return;
        }
        let cancelled = false;
        setLoading(true);
        fetch(route('organizations.units.tree', organizationId), { headers: { Accept: 'application/json' } })
            .then((r) => (r.ok ? r.json() : []))
            .then((tree: UnitNode[]) => {
                if (!cancelled) setUnits(flattenUnits(Array.isArray(tree) ? tree : []));
            })
            .catch(() => {
                if (!cancelled) setUnits([]);
            })
            .finally(() => {
                if (!cancelled) setLoading(false);
            });
        return () => {
            cancelled = true;
        };
    }, [organizationId]);

    return { units, loading };
}

/**
 * Copy a unit structure (with its sub-units, optionally positions and
 * functional relationships) from one organization into another, on its own
 * page so /organization-units/copy-structure opens it.
 */
export default function OrganizationUnitsCopyStructure({ organizations, sourceOrganizationId, canCopyPositions, canCopyRelationships }: Props) {
    const { t, locale } = useLocale();

    const { data, setData, post, processing, errors } = useForm<FormData>({
        source_organization_id: sourceOrganizationId ?? '',
        source_unit_id: '',
        target_organization_id: '',
        target_parent_unit_id: '',
        copy_positions: false,
        copy_functional_relationships: false,
        name_prefix: '',
        name_suffix: '',
        status: 'active',
        effective_from: '',
    });

    const { units: sourceUnits, loading: loadingSource } = useUnitTree(data.source_organization_id);
    const { units: targetUnits, loading: loadingTarget } = useUnitTree(data.target_organization_id);

    // Every unit that will be copied: the chosen unit and everything under it, or the whole structure.
    const previewUnits = useMemo(() => {
        if (!data.source_unit_id) return sourceUnits;
        const start = sourceUnits.findIndex((u) => u.id === data.source_unit_id);
        if (start < 0) return [];
        const baseDepth = sourceUnits[start].depth;
        const subtree = [sourceUnits[start]];
        for (let i = start + 1; i < sourceUnits.length && sourceUnits[i].depth > baseDepth; i++) {
            subtree.push(sourceUnits[i]);
        }
        return subtree.map((u) => ({ ...u, depth: u.depth - baseDepth }));
    }, [sourceUnits, data.source_unit_id]);

    const addsAnotherRoot = Boolean(data.target_organization_id) && !data.target_parent_unit_id && targetUnits.length > 0;

    const inputCls = cx(selectClassName, 'w-full');
    const unitLabel = (unit: FlatUnit) => `${'  '.repeat(unit.depth)}${localizedName(unit.name_en, unit.name_am, locale)} (${unit.code})`;
    const orgLabel = (org: OrgOption) => `${localizedName(org.name_en, org.name_am, locale)} (${org.code})`;
    const backUrl = route('organization-units.index', data.source_organization_id ? { organization_id: data.source_organization_id } : {});

    return (
        <AuthenticatedLayout
            contentWidth="form"
            header={<PageHeader title={t('organizationUnits.copyStructureTitle')} description={t('organizationUnits.copyStructureHelp')} />}
        >
            <Head title={t('organizationUnits.copyStructureTitle')} />

            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    post(route('organization-units.copy-structure'));
                }}
                className="w-full space-y-6 rounded-panel border border-(--app-border) bg-(--app-surface) p-4 sm:p-6 lg:p-8"
            >
                <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <FormLabel htmlFor="source_organization_id">{`${t('organizationUnits.sourceOrganization')} *`}</FormLabel>
                        <select
                            id="source_organization_id"
                            className={inputCls}
                            value={data.source_organization_id}
                            onChange={(e) => setData((d) => ({ ...d, source_organization_id: e.target.value, source_unit_id: '' }))}
                        >
                            <option value="">{t('organizationUnits.selectOrganization')}</option>
                            {organizations.map((org) => (
                                <option key={org.id} value={org.id}>{orgLabel(org)}</option>
                            ))}
                        </select>
                        <FieldError className="mt-1">{errors.source_organization_id}</FieldError>
                    </div>

                    <div>
                        <FormLabel htmlFor="source_unit_id">{t('organizationUnits.sourceUnit')}</FormLabel>
                        <select
                            id="source_unit_id"
                            className={inputCls}
                            value={data.source_unit_id}
                            onChange={(e) => setData('source_unit_id', e.target.value)}
                            disabled={!data.source_organization_id || loadingSource}
                        >
                            <option value="">{t('organizationUnits.allUnits')}</option>
                            {sourceUnits.map((unit) => (
                                <option key={unit.id} value={unit.id}>{unitLabel(unit)}</option>
                            ))}
                        </select>
                        <FieldError className="mt-1">{errors.source_unit_id}</FieldError>
                    </div>

                    <div>
                        <FormLabel htmlFor="target_organization_id">{`${t('organizationUnits.targetOrganization')} *`}</FormLabel>
                        <select
                            id="target_organization_id"
                            className={inputCls}
                            value={data.target_organization_id}
                            onChange={(e) => setData((d) => ({ ...d, target_organization_id: e.target.value, target_parent_unit_id: '' }))}
                        >
                            <option value="">{t('organizationUnits.selectOrganization')}</option>
                            {organizations.map((org) => (
                                <option key={org.id} value={org.id}>{orgLabel(org)}</option>
                            ))}
                        </select>
                        <FieldError className="mt-1">{errors.target_organization_id}</FieldError>
                    </div>

                    <div>
                        <FormLabel htmlFor="target_parent_unit_id">{t('organizationUnits.targetParentUnit')}</FormLabel>
                        <select
                            id="target_parent_unit_id"
                            className={inputCls}
                            value={data.target_parent_unit_id}
                            onChange={(e) => setData('target_parent_unit_id', e.target.value)}
                            disabled={!data.target_organization_id || loadingTarget}
                        >
                            <option value="">{t('organizationUnits.noParentUnit')}</option>
                            {targetUnits.map((unit) => (
                                <option key={unit.id} value={unit.id}>{unitLabel(unit)}</option>
                            ))}
                        </select>
                        <FieldError className="mt-1">{errors.target_parent_unit_id}</FieldError>
                        {addsAnotherRoot && (
                            <p className="mt-1 text-xs text-amber-700 dark:text-amber-300">{t('organizationUnits.copyAddsAnotherRoot')}</p>
                        )}
                    </div>

                    <div>
                        <FormLabel htmlFor="name_prefix">{t('organizationUnits.namePrefix')}</FormLabel>
                        <Input id="name_prefix" className="w-full" value={data.name_prefix} onChange={(e) => setData('name_prefix', e.target.value)} maxLength={50} />
                        <FieldError className="mt-1">{errors.name_prefix}</FieldError>
                    </div>

                    <div>
                        <FormLabel htmlFor="name_suffix">{t('organizationUnits.nameSuffix')}</FormLabel>
                        <Input id="name_suffix" className="w-full" value={data.name_suffix} onChange={(e) => setData('name_suffix', e.target.value)} maxLength={50} />
                        <FieldError className="mt-1">{errors.name_suffix}</FieldError>
                    </div>

                    <div>
                        <FormLabel htmlFor="status">{t('common.status')}</FormLabel>
                        <select id="status" className={inputCls} value={data.status} onChange={(e) => setData('status', e.target.value)}>
                            <option value="active">{t('common.active')}</option>
                            <option value="draft">{t('common.draft')}</option>
                        </select>
                        <FieldError className="mt-1">{errors.status}</FieldError>
                    </div>

                    <div>
                        <FormLabel>{t('organizationUnits.effectiveFrom')}</FormLabel>
                        <LocalizedDatePicker className="w-full" value={data.effective_from} onChange={(iso) => setData('effective_from', iso)} />
                        <FieldError className="mt-1">{errors.effective_from}</FieldError>
                    </div>
                </div>

                <div className="space-y-3">
                    {canCopyPositions && (
                        <label className="flex cursor-pointer items-center gap-3">
                            <input
                                type="checkbox"
                                className="rounded-sm border-(--app-border-strong) text-primary"
                                checked={data.copy_positions}
                                onChange={(e) => setData('copy_positions', e.target.checked)}
                            />
                            <span className="text-sm text-(--app-foreground)">{t('organizationUnits.copyPositions')}</span>
                        </label>
                    )}
                    {canCopyRelationships && (
                        <label className="flex cursor-pointer items-start gap-3">
                            <input
                                type="checkbox"
                                className="mt-0.5 rounded-sm border-(--app-border-strong) text-primary"
                                checked={data.copy_functional_relationships}
                                onChange={(e) => setData('copy_functional_relationships', e.target.checked)}
                            />
                            <span className="text-sm text-(--app-foreground)">
                                {t('organizationUnits.copyFunctionalRelationships')}
                                <span className="block text-xs text-(--app-muted-foreground)">{t('organizationUnits.copyRelationshipsHint')}</span>
                            </span>
                        </label>
                    )}
                </div>

                <div className="rounded-lg border border-(--app-border) bg-(--app-surface-muted) p-4">
                    {!data.source_organization_id ? (
                        <p className="text-sm text-(--app-muted-foreground)">{t('organizationUnits.selectSourceToPreview')}</p>
                    ) : loadingSource ? (
                        <p className="text-sm text-(--app-muted-foreground)">{t('common.loading')}</p>
                    ) : previewUnits.length === 0 ? (
                        <p className="text-sm text-(--app-muted-foreground)">{t('organizationUnits.noUnitsToCopy')}</p>
                    ) : (
                        <>
                            <p className="mb-2 text-xs font-semibold text-(--app-foreground)">
                                {t('organizationUnits.previewUnits')} ({previewUnits.length})
                            </p>
                            <ul className="max-h-72 space-y-1 overflow-y-auto">
                                {previewUnits.map((unit) => (
                                    <li key={unit.id} className="text-sm text-(--app-foreground)" style={{ paddingInlineStart: `${unit.depth}rem` }}>
                                        {data.name_prefix}{localizedName(unit.name_en, unit.name_am, locale)}{data.name_suffix}
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}
                </div>

                <div className="flex flex-wrap items-center justify-end gap-3 border-t border-(--app-border) pt-5">
                    <Button
                        type="submit"
                        disabled={processing || !data.source_organization_id || !data.target_organization_id || previewUnits.length === 0}
                    >
                        {processing ? t('common.saving') : t('organizationUnits.copyStructure')}
                    </Button>
                    <Link href={backUrl} className={actionLinkClassName({ tone: 'neutral', size: 'sm' })}>
                        {t('common.cancel')}
                    </Link>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
