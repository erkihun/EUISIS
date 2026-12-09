import { Head, Link } from '@inertiajs/react';
import { Card, EmptyState, TBody, THead, Table, Td, Th, Tr } from '@euisis/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageHeader from '@/Components/PageHeader';
import ListPagination from '@/Components/ui/ListPagination';
import { ScopeTrail } from '@/Components/SituationRoom/SituationFilters';
import { useSituationLabels } from '@/Components/SituationRoom/useSituationLabels';
import { formatDateDisplay } from '@/lib/calendar/dateFormat';
import { useCalendarSystem } from '@/lib/calendar/calendarSystem';
import type { SrFrameProps, SrLabel } from '@/types/situationRoom';

type Kind = 'employees' | 'positions' | 'capacity' | 'tip_offs' | 'organizations';
type Row = Record<string, unknown> & { href?: string };
type Props = SrFrameProps & {
    check: string;
    detail: { kind: Kind; rows: Row[]; total: number; page: number; per_page: number };
};
type Column = { key: string; label: string; type?: 'label' | 'number' | 'date' | 'text'; link?: boolean };

/**
 * The records behind one Data Quality check: the employees whose gender is
 * not recorded, the positions without an approved establishment, and so on.
 * The list comes from the same query as the count on the Data Quality page,
 * in the same scope; each name opens the record where it is corrected.
 */
export default function SituationRoomQualityCheck({ check, detail, query, scope }: Props) {
    const { sr, label, locale } = useSituationLabels();
    const system = useCalendarSystem();
    const col = (key: string) => sr(`quality.detail.columns.${key}`);
    const recordedLabel = check === 'gender_missing' ? col('recorded_gender') : check === 'birth_date_missing_or_implausible' ? col('recorded_birth_date') : null;

    const columnsByKind: Record<Kind, Column[]> = {
        employees: [
            { key: 'name', label: col('employee'), type: 'label', link: true },
            { key: 'employee_number', label: col('employee_number') },
            { key: 'organization', label: col('organization'), type: 'label' },
            ...(recordedLabel ? [{ key: 'recorded', label: recordedLabel, type: check === 'birth_date_missing_or_implausible' ? 'date' : 'text' } as Column] : []),
        ],
        positions: [
            { key: 'name', label: col('position'), type: 'label', link: true },
            { key: 'code', label: col('code') },
            { key: 'organization', label: col('organization'), type: 'label' },
        ],
        capacity: [
            { key: 'name', label: col('organization'), type: 'label', link: true },
            { key: 'capacity', label: col('capacity'), type: 'number' },
            { key: 'occupied', label: col('occupied'), type: 'number' },
            { key: 'over', label: col('over'), type: 'number' },
        ],
        tip_offs: [
            { key: 'reference_number', label: col('reference_number') },
            { key: 'received_on', label: col('received_on'), type: 'date' },
            { key: 'organization', label: col('organization'), type: 'label' },
        ],
        organizations: [
            { key: 'name', label: col('organization'), type: 'label', link: true },
        ],
    };
    const columns = columnsByKind[detail.kind];

    const show = (c: Column, value: unknown): string => {
        if (value === null || value === undefined || value === '') return c.key === 'recorded' ? sr('quality.detail.not_recorded') : '—';
        switch (c.type) {
            case 'label': return label(value as SrLabel) || '—';
            case 'number': return Number(value).toLocaleString();
            case 'date': return formatDateDisplay(String(value), system, locale);
            default: return String(value);
        }
    };

    const title = sr(`quality.${check}`);
    const url = route('situation-room.data-quality', check);

    return (
        <AuthenticatedLayout header={<PageHeader title={title} description={sr('quality.detail.intro')} backHref={route('situation-room.category', { category: 'data_quality', ...query })} />}>
            <Head title={`${title} · ${sr('title')}`} />

            <div className="space-y-5">
                <ScopeTrail url={url} query={query} scope={scope} />

                <Card className="p-0">
                    <div className="flex items-center gap-2 border-b border-(--app-border) p-4 text-sm font-semibold text-(--app-foreground)">
                        {sr('quality.detail.total')}
                        <span className="rounded-full bg-(--app-surface-muted) px-2 py-0.5 text-xs font-medium tabular-nums text-(--app-muted-foreground)">{detail.total.toLocaleString()}</span>
                    </div>

                    {detail.rows.length === 0 ? (
                        <EmptyState title={sr('quality.detail.empty')} />
                    ) : (
                        <div className="max-w-full overflow-x-auto">
                            <Table>
                                <THead>
                                    <Tr>
                                        <Th align="right">#</Th>
                                        {columns.map((c) => <Th key={c.key} align={c.type === 'number' ? 'right' : 'left'}>{c.label}</Th>)}
                                    </Tr>
                                </THead>
                                <TBody>
                                    {detail.rows.map((row, i) => (
                                        <Tr key={i}>
                                            <Td numeric>{((detail.page - 1) * detail.per_page + i + 1).toLocaleString()}</Td>
                                            {columns.map((c) => (
                                                <Td key={c.key} numeric={c.type === 'number'}>
                                                    {c.link && row.href
                                                        ? <Link href={row.href} className="font-medium text-primary hover:underline">{show(c, row[c.key])}</Link>
                                                        : show(c, row[c.key])}
                                                </Td>
                                            ))}
                                        </Tr>
                                    ))}
                                </TBody>
                            </Table>
                        </div>
                    )}

                    {detail.total > detail.per_page && (
                        <div className="border-t border-(--app-border) p-3">
                            <ListPagination meta={{ current_page: detail.page, last_page: Math.ceil(detail.total / detail.per_page), per_page: detail.per_page, total: detail.total }} />
                        </div>
                    )}
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
