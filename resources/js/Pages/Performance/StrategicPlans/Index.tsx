import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import PageHeader from '@/Components/PageHeader';
import { Notice } from '@/Components/performance/directive';
import { ContextFilter, wTable, wTd, wTh, type Cycle, type Filters, type Named } from '@/Components/performance/strategy';
import { Field, Section, dangerLinkBtn, inputCls, linkBtn, primaryBtn, secondaryBtn } from '@/Components/performance/ui';
import { TableTools } from '@/Components/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { useConfirm } from '@/hooks/useConfirm';
import { useLocale } from '@/hooks/useLocale';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

type Plan = {
    id: string; plan_type: 'LONG_TERM' | 'MEDIUM_TERM'; parent_plan_id: string | null; parent_title: string | null; title: string;
    start_date: string; end_date: string; approved_on: string | null; approval_reference: string | null; in_use: boolean;
};
type Props = {
    plans: Plan[]; source_plan_id: string | null;
    filters: Filters; cycles: Cycle[]; organizations: Named[]; can: { create: boolean; update: boolean; delete: boolean };
};

/** The institution's long-term and medium-term plans, and the medium-term plan this year's plan comes from. */
export default function StrategicPlansIndex({ plans, source_plan_id, filters, cycles, organizations, can }: Props) {
    const { t } = useLocale();
    const { confirm } = useConfirm();
    const p = (key: string) => t(`performance.directive.plans.${key}`);
    const errors = usePage().props.errors as Record<string, string | undefined>;
    const [source, setSource] = useState(source_plan_id ?? '');
    const ready = filters.organization_id !== '';
    const medium = plans.filter((plan) => plan.plan_type === 'MEDIUM_TERM');

    async function remove(plan: Plan) {
        const { confirmed } = await confirm({ title: p('deleteConfirm'), description: plan.title, confirmLabel: p('delete'), cancelLabel: p('cancel'), variant: 'danger' });
        if (confirmed) router.delete(route('performance.strategic-plans.destroy', plan.id), { preserveScroll: true });
    }
    const saveSource = () => router.put(route('performance.strategic-plans.link'), { ...filters, strategic_plan_id: source || null }, { preserveScroll: true });

    return (
        <AuthenticatedLayout header={<PageHeader title={p('title')} description={p('subtitle')}
            actions={can.create && ready ? (
                <div className="flex flex-wrap gap-2">
                    <Link href={route('performance.strategic-plans.create', { organization_id: filters.organization_id, type: 'LONG_TERM' })} className={secondaryBtn}>{p('addLong')}</Link>
                    <Link href={route('performance.strategic-plans.create', { organization_id: filters.organization_id, type: 'MEDIUM_TERM' })} className={primaryBtn}>{p('addMedium')}</Link>
                </div>
            ) : undefined} />}>
            <Head title={p('title')} />
            <div className="min-w-0 space-y-4">
                <ContextFilter routeName="performance.strategic-plans.index" filters={filters} cycles={cycles} organizations={organizations} />
                <Notice>{p('help')}</Notice>
                {errors.plan && <Notice tone="warn">{errors.plan}</Notice>}
                {!ready && <Notice>{p('selectOrg')}</Notice>}

                {ready && (
                    <div className="overflow-x-auto rounded-panel border border-(--app-border) bg-(--app-surface)">
                        <TableTools id="performance-strategic-plans"><table className={`${wTable} min-w-[900px]`}>
                            <thead>
                                <tr>
                                    <th className={wTh}>{p('planTitle')}</th>
                                    <th className={`${wTh} w-44`}>{p('type')}</th>
                                    <th className={`${wTh} w-36`}>{p('from')}</th>
                                    <th className={`${wTh} w-36`}>{p('to')}</th>
                                    <th className={wTh}>{p('comesFrom')}</th>
                                    <th className={`${wTh} w-40`}>{p('reference')}</th>
                                    <th className={`${wTh} w-32`}>{p('actions')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {plans.length === 0 && <tr><td colSpan={7} className={`${wTd} text-center text-(--app-muted-foreground)`}>{p('none')}</td></tr>}
                                {plans.map((plan) => (
                                    <tr key={plan.id}>
                                        <td className={`${wTd} font-medium`}>{plan.title}</td>
                                        <td className={wTd}>{p(`types.${plan.plan_type}`)}</td>
                                        <td className={wTd}><LocalizedDateDisplay value={plan.start_date} /></td>
                                        <td className={wTd}><LocalizedDateDisplay value={plan.end_date} /></td>
                                        <td className={wTd}>{plan.parent_title ?? '—'}</td>
                                        <td className={wTd}>{plan.approval_reference ?? '—'}</td>
                                        <td className={wTd}>
                                            <div className="flex flex-wrap gap-3">
                                                {can.update && <Link href={route('performance.strategic-plans.edit', plan.id)} className={linkBtn}>{p('edit')}</Link>}
                                                {can.delete && !plan.in_use && <button type="button" className={dangerLinkBtn} onClick={() => remove(plan)}>{p('delete')}</button>}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table></TableTools>
                    </div>
                )}

                {ready && filters.cycle_id !== '' && (
                    <Section title={p('yearSourceTitle')} description={p('yearSourceHelp')}>
                        <div className="grid gap-3 sm:grid-cols-[1fr_auto] sm:items-end">
                            <Field label={p('types.MEDIUM_TERM')} htmlFor="sp-source" error={errors.strategic_plan_id}>
                                <select id="sp-source" className={inputCls} value={source} disabled={!can.update} onChange={(e) => setSource(e.target.value)}>
                                    <option value="">{p('noSource')}</option>
                                    {medium.map((plan) => <option key={plan.id} value={plan.id}>{plan.title}</option>)}
                                </select>
                            </Field>
                            {can.update && <button type="button" className={primaryBtn} onClick={saveSource}>{p('save')}</button>}
                        </div>
                    </Section>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
