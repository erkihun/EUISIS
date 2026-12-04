import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import LocalizedDatePicker from '@/Components/Calendar/LocalizedDatePicker';
import ConfirmationDialog from '@/Components/ConfirmationDialog';
import { TBody, Td, Th, THead, Tr, cx } from '@/Components/ui';
import { Field, Notice, ScaleStatusBadge, TitledTable, Toggle } from '@/modules/pay/components/Common';
import { dangerBtn, inputCls, mutedCls, panelCls, primaryBtn, secondaryBtn, sectionTitleCls, textareaCls, usePay } from '@/modules/pay/lib/helpers';
import type { GradeIncreaseMode, PayScaleRow, ScaleFormula, ScaleIncreaseMode, ScaleSegment } from '@/modules/pay/types';
import { Link, router, useForm } from '@inertiajs/react';
import { useEffect, useState, type FormEvent, type JSX } from 'react';

/*
 * The parts of one salary scale version (ADR 0054, decision 3): its details
 * form, the steps grid as the scale is published, the generator and the
 * paste reader behind it, and the button that puts the scale in force. The
 * list page (Scales), the create page (ScaleCreate) and the scale's own page
 * (ScaleShow) compose them.
 */

type BuiltSteps = { grade: string; step_no: number; basic_salary: number }[];

export function ScaleDetails({ scale }: { scale: PayScaleRow }): JSX.Element {
    const { pt } = usePay();

    return (
        <section className={cx(panelCls, 'p-4')}>
            <h2 className={cx(sectionTitleCls, 'text-sm')}>{scale.name} <ScaleStatusBadge status={scale.status} /></h2>
            <dl className="mt-2 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                <div><dt className={mutedCls}>{pt('scales.effectiveFrom')}</dt><dd><LocalizedDateDisplay value={scale.effective_from} />{scale.effective_to && <> – <LocalizedDateDisplay value={scale.effective_to} /></>}</dd></div>
                <div><dt className={mutedCls}>{pt('scales.legalReference')}</dt><dd>{scale.legal_reference ?? '—'}</dd></div>
                <div><dt className={mutedCls}>{pt('scales.confirmed')}</dt><dd>{scale.is_confirmed ? pt('common.yes') : pt('common.no')}</dd></div>
                {scale.formula && <div className="sm:col-span-2"><dt className={mutedCls}>{pt('scales.formula')}</dt><dd><FormulaSummary formula={scale.formula} /></dd></div>}
                {scale.notes && <div className="sm:col-span-2"><dt className={mutedCls}>{pt('scales.notes')}</dt><dd>{scale.notes}</dd></div>}
            </dl>
        </section>
    );
}

/** One sentence that says how the table was built. */
export function FormulaSummary({ formula }: { formula: ScaleFormula }): JSX.Element {
    const { pt, money } = usePay();
    const increase = (mode: GradeIncreaseMode, value: number): string => mode === 'percent' ? pt('scales.generator.summaryPercent', { value })
        : mode === 'amount' ? pt('scales.generator.summaryAmount', { value: money(value, false) }) : pt('scales.generator.summaryStepOfPrevious', { value });

    const segments = (formula.segments ?? []).map((segment) => pt('scales.generator.summarySegment', { grade: segment.start_grade, base: money(segment.base_salary), step: increase(formula.step_mode, segment.step_value) }));

    return <span>{pt('scales.generator.summary', {
        base: money(formula.base_salary), step: increase(formula.step_mode, formula.step_value), grade: increase(formula.grade_mode, formula.grade_value),
        grades: formula.grade_count, steps: formula.steps_per_grade, round: formula.round_to < 1 ? pt('scales.generator.roundCents') : pt('scales.generator.roundUnit', { n: formula.round_to }),
    })}{segments.length > 0 && ` ${segments.join('; ')}.`}</span>;
}

/** A scale's details: new (a draft) or existing. */
export function ScaleForm({ scale, cancelHref }: { scale: PayScaleRow | null; cancelHref?: string }): JSX.Element {
    const { pt } = usePay();
    const form = useForm({ name: scale?.name ?? '', legal_reference: scale?.legal_reference ?? '', effective_from: scale?.effective_from ?? '', notes: scale?.notes ?? '', is_confirmed: scale?.is_confirmed ?? false });
    const d = form.data;
    const retired = scale?.status === 'retired';
    const submit = (event: FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true };
        if (scale) form.put(route('pay.scales.update', scale.id), options);
        else form.post(route('pay.scales.store'), options);
    };

    return (
        <form onSubmit={submit} className={cx(panelCls, 'space-y-3 p-4')}>
            <h2 className={cx(sectionTitleCls, 'flex items-center gap-2 text-sm')}>{scale ? pt('scales.details') : pt('scales.newScale')}{scale && <ScaleStatusBadge status={scale.status} />}</h2>
            {scale?.status === 'draft' && <p className={cx(mutedCls, 'text-xs')}>{pt('scales.draftNote')}</p>}
            {retired && <Notice tone="info">{pt('scales.retiredNote')}</Notice>}
            <div className="grid gap-3 sm:grid-cols-2">
                <Field id="sc-name" label={pt('scales.name')} error={form.errors.name}><input id="sc-name" className={inputCls} value={d.name} required maxLength={200} disabled={retired} onChange={(e) => form.setData('name', e.target.value)} /></Field>
                <Field id="sc-from" label={pt('scales.effectiveFrom')} error={form.errors.effective_from}>
                    {scale && scale.status !== 'draft'
                        ? <p className="py-2 text-sm"><LocalizedDateDisplay value={scale.effective_from} /></p>
                        : <LocalizedDatePicker value={d.effective_from} onChange={(v) => form.setData('effective_from', v)} />}
                </Field>
                <Field id="sc-ref" label={pt('scales.legalReference')} error={form.errors.legal_reference} className="sm:col-span-2"><input id="sc-ref" className={inputCls} value={d.legal_reference} maxLength={500} disabled={retired} onChange={(e) => form.setData('legal_reference', e.target.value)} /></Field>
                <Field id="sc-notes" label={pt('scales.notes')} error={form.errors.notes} className="sm:col-span-2"><textarea id="sc-notes" className={textareaCls} rows={2} maxLength={2000} value={d.notes} disabled={retired} onChange={(e) => form.setData('notes', e.target.value)} /></Field>
                {scale && <div className="sm:col-span-2"><Toggle id="sc-confirmed" label={pt('scales.confirmed')} help={pt('scales.confirmedHelp')} checked={d.is_confirmed} disabled={retired} onChange={(v) => form.setData('is_confirmed', v)} /></div>}
            </div>
            {!retired && (
                <div className="flex justify-end gap-2">
                    {cancelHref && <Link href={cancelHref} className={secondaryBtn}>{pt('common.cancel')}</Link>}
                    <button type="submit" className={primaryBtn} disabled={form.processing || (scale !== null && !form.isDirty)}>{pt('common.save')}</button>
                </div>
            )}
        </form>
    );
}

/** One grade of the grid: its label and a figure per step column. */
interface GradeRow {
    key: number;
    grade: string;
    cells: Record<number, string>;
}

/** The grid as the scale is published: one row per grade, one column per step. */
function toGrid(steps: { grade: string; step_no: number | string; basic_salary: number | string }[]): { columns: number[]; rows: GradeRow[] } {
    const columns = [...new Set(steps.map((step) => Number(step.step_no)))].sort((a, b) => a - b);
    const rows: GradeRow[] = [];
    steps.forEach((step, index) => {
        let row = rows.find((candidate) => candidate.grade === step.grade);
        if (!row) {
            row = { key: Math.random() + index, grade: step.grade, cells: {} };
            rows.push(row);
        }
        row.cells[Number(step.step_no)] = String(step.basic_salary);
    });

    return { columns, rows };
}

/**
 * The steps of a scale as the published table: grades down, steps across
 * (starting salary, 1 … 9, ceiling). Saved all at once.
 */
export function StepsEditor({ scale, gradeLabels, canEdit, error }: { scale: PayScaleRow; gradeLabels: string[]; canEdit: boolean; error?: string }): JSX.Element {
    const { pt, money } = usePay();
    const fromScale = () => toGrid(Object.entries(scale.grades ?? {}).flatMap(([grade, steps]) => steps.map((step) => ({ grade, step_no: step.step_no, basic_salary: step.basic_salary }))));
    const [{ columns, rows }, setGrid] = useState(fromScale);
    const [formula, setFormula] = useState<ScaleFormula | null>(scale.formula);
    const [dirty, setDirty] = useState(false);
    const [saving, setSaving] = useState(false);
    useEffect(() => { setGrid(fromScale()); setFormula(scale.formula); setDirty(false); }, [scale.id, scale.steps_count]); // eslint-disable-line react-hooks/exhaustive-deps
    const generated = (steps: BuiltSteps, built: ScaleFormula | null) => {
        setGrid(toGrid(steps));
        setFormula(built);
        setDirty(true);
    };

    // A hand correction keeps the formula on record: it says how the table was built, and the corrected cell is visible in the table itself.
    const setCell = (key: number, column: number, value: string) => { setGrid({ columns, rows: rows.map((row) => (row.key === key ? { ...row, cells: { ...row.cells, [column]: value } } : row)) }); setDirty(true); };
    const setGrade = (key: number, grade: string) => { setGrid({ columns, rows: rows.map((row) => (row.key === key ? { ...row, grade } : row)) }); setDirty(true); };
    const addGrade = () => {
        const last = rows[rows.length - 1];
        const position = last ? gradeLabels.indexOf(last.grade) : -1;
        setGrid({ columns: columns.length > 0 ? columns : [0], rows: [...rows, { key: Math.random(), grade: gradeLabels[position + 1] ?? '', cells: {} }] });
        setDirty(true);
    };
    const removeGrade = (key: number) => { setGrid({ columns, rows: rows.filter((row) => row.key !== key) }); setDirty(true); };
    const addColumn = () => { setGrid({ columns: [...columns, columns.length > 0 ? columns[columns.length - 1] + 1 : 0], rows }); setDirty(true); };
    const removeColumn = () => {
        const dropped = columns[columns.length - 1];
        setGrid({ columns: columns.slice(0, -1), rows: rows.map((row) => { const cells = { ...row.cells }; delete cells[dropped]; return { ...row, cells }; }) });
        setDirty(true);
    };
    const header = (column: number, index: number): string => {
        if (column === 0) return pt('scales.grid.start');
        if (columns[0] === 0 && columns.length >= 3 && index === columns.length - 1) return pt('scales.grid.ceiling');

        return String(column);
    };
    const save = (event: FormEvent) => {
        event.preventDefault();
        setSaving(true);
        const steps = rows.flatMap((row) => columns.filter((column) => (row.cells[column] ?? '').trim() !== '').map((column) => ({ grade: row.grade.trim(), step_no: column, basic_salary: row.cells[column] })));
        router.put(route('pay.scales.steps.update', scale.id), { steps, formula: (formula ? { ...formula } : null) as unknown as never },
            { preserveScroll: true, onFinish: () => setSaving(false), onSuccess: () => setDirty(false) });
    };

    return (
        <form onSubmit={save}>
            {canEdit && <GeneratorForm gradeLabels={gradeLabels} initial={formula} onBuilt={generated} />}
            {canEdit && <PasteForm onRead={(steps) => generated(steps, null)} />}
            {formula && !canEdit && <p className={cx(mutedCls, 'mb-2 text-xs')}>{pt('scales.formula')}: <FormulaSummary formula={formula} /></p>}
            <TitledTable title={pt('scales.steps')} description={canEdit ? pt('scales.stepsHint') : scale.figures_locked ? pt('scales.locked') : undefined} toolsId={`pay-scale-steps-${scale.id}`}
                empty={rows.length === 0 ? { title: pt('scales.emptySteps') } : null}
                actions={canEdit ? (
                    <div className="flex flex-wrap gap-2">
                        <button type="button" className={secondaryBtn} onClick={addGrade}>{pt('scales.grid.addGrade')}</button>
                        <button type="button" className={secondaryBtn} onClick={addColumn}>{pt('scales.grid.addStep')}</button>
                        {columns.length > 0 && <button type="button" className={secondaryBtn} onClick={removeColumn}>{pt('scales.grid.removeStep')}</button>}
                        <button type="submit" className={primaryBtn} disabled={saving || !dirty}>{pt('scales.saveSteps')}</button>
                    </div>
                ) : undefined}>
                <THead>
                    <Tr>
                        <Th>{pt('table.grade')}</Th>
                        {columns.map((column, index) => <Th key={column} className="text-end whitespace-nowrap">{header(column, index)}</Th>)}
                        {canEdit && <Th className="text-end">{pt('table.actions')}</Th>}
                    </Tr>
                </THead>
                <TBody>
                    {rows.map((row) => (
                        <Tr key={row.key}>
                            <Td className="font-medium whitespace-nowrap">{canEdit ? <input className={cx(inputCls, 'w-20')} value={row.grade} required maxLength={60} aria-label={pt('table.grade')} onChange={(e) => setGrade(row.key, e.target.value)} /> : row.grade}</Td>
                            {columns.map((column) => (
                                <Td key={column} className="text-end tabular-nums">
                                    {canEdit
                                        ? <input type="number" min={0} step="0.01" className={cx(inputCls, 'w-24 text-end')} value={row.cells[column] ?? ''} aria-label={`${row.grade} ${header(column, columns.indexOf(column))}`} onChange={(e) => setCell(row.key, column, e.target.value)} />
                                        : money(row.cells[column], false)}
                                </Td>
                            ))}
                            {canEdit && <Td className="text-end"><button type="button" className={dangerBtn} onClick={() => removeGrade(row.key)}>{pt('scales.grid.removeGrade')}</button></Td>}
                        </Tr>
                    ))}
                </TBody>
            </TitledTable>
            {rows.length === 0 && canEdit && <div className="mt-2 flex justify-end"><button type="button" className={secondaryBtn} onClick={addGrade}>{pt('scales.grid.addGrade')}</button></div>}
            {error && <p className="mt-2 text-xs text-red-700 dark:text-red-400">{error}</p>}
        </form>
    );
}

interface SegmentFields {
    key: number;
    start_grade: string;
    base_salary: string;
    step_value: string;
}

interface GeneratorFields {
    grade_count: string;
    steps_per_grade: string;
    first_step_no: '0' | '1';
    base_salary: string;
    step_mode: ScaleIncreaseMode;
    step_value: string;
    grade_mode: GradeIncreaseMode;
    grade_value: string;
    round_to: string;
}

/**
 * The formula of the scale: entered once, the table is built from it on the
 * server (ScaleGenerator) and dropped into the editor for checking. Nothing is
 * stored until the steps are saved.
 */
function GeneratorForm({ gradeLabels, initial, onBuilt }: { gradeLabels: string[]; initial: ScaleFormula | null; onBuilt: (steps: BuiltSteps, formula: ScaleFormula) => void }): JSX.Element {
    const { pt } = usePay();
    const [open, setOpen] = useState(initial === null);
    const [fields, setFields] = useState<GeneratorFields>({
        grade_count: String(initial?.grade_count ?? gradeLabels.length),
        // The published scale's shape: a starting salary (step 0), steps 1–9 and a ceiling; each grade starts at step 3 of the one before.
        steps_per_grade: String(initial?.steps_per_grade ?? 11),
        first_step_no: initial ? (initial.first_step_no === 0 ? '0' : '1') : '0',
        base_salary: initial ? String(initial.base_salary) : '',
        step_mode: initial?.step_mode ?? 'percent',
        step_value: initial ? String(initial.step_value) : '',
        grade_mode: initial?.grade_mode ?? 'step_of_previous',
        grade_value: initial ? String(initial.grade_value) : '3',
        round_to: String(initial?.round_to ?? 1),
    });
    const [segments, setSegments] = useState<SegmentFields[]>((initial?.segments ?? []).map((segment, index) => ({ key: index, start_grade: String(segment.start_grade), base_salary: String(segment.base_salary), step_value: String(segment.step_value) })));
    const updateSegment = (key: number, patch: Partial<SegmentFields>) => setSegments((current) => current.map((segment) => (segment.key === key ? { ...segment, ...patch } : segment)));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const [built, setBuilt] = useState<{ rows: number; grades: number } | null>(null);
    const set = <K extends keyof GeneratorFields>(key: K, value: GeneratorFields[K]) => setFields((current) => ({ ...current, [key]: value }));

    const build = () => {
        setBusy(true);
        setErrors({});
        const payload = { ...fields, segments: segments.map((segment): Omit<ScaleSegment, 'key'> => ({ start_grade: Number(segment.start_grade), base_salary: Number(segment.base_salary), step_value: Number(segment.step_value) })) };
        window.axios.post<{ steps: BuiltSteps; formula: ScaleFormula }>(route('pay.scales.generate'), payload)
            .then(({ data }) => { onBuilt(data.steps, data.formula); setBuilt({ rows: data.steps.length, grades: data.formula.grade_count }); })
            .catch((error: { response?: { data?: { errors?: Record<string, string[]>; message?: string } } }) => {
                const bag = error.response?.data?.errors ?? {};
                setErrors(Object.fromEntries(Object.entries(bag).map(([key, messages]) => [key, messages[0] ?? ''])));
                if (Object.keys(bag).length === 0) setErrors({ base_salary: error.response?.data?.message ?? '' });
            })
            .finally(() => setBusy(false));
    };
    const labelsShown = gradeLabels.slice(0, Math.max(0, Number(fields.grade_count) || 0)).join(', ');

    return (
        <section className={cx(panelCls, 'mb-4 p-4')}>
            <div className="flex items-start justify-between gap-3">
                <div>
                    <h3 className={cx(sectionTitleCls, 'text-sm')}>{pt('scales.generator.title')}</h3>
                    {open && <p className={cx(mutedCls, 'mt-1 text-xs')}>{pt('scales.generator.help')}</p>}
                </div>
                <button type="button" className={secondaryBtn} onClick={() => setOpen(!open)}>{open ? pt('common.close') : pt('scales.formula')}</button>
            </div>
            {open && (gradeLabels.length === 0 ? <Notice tone="warning">{pt('scales.generator.noGrades')}</Notice> : (
                <div className="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <Field id="gen-grades" label={pt('scales.generator.gradeCount')} error={errors.grade_count} help={labelsShown ? pt('scales.generator.gradeCountHelp', { labels: labelsShown }) : undefined}>
                        <input id="gen-grades" type="number" min={1} max={gradeLabels.length} className={inputCls} value={fields.grade_count} onChange={(e) => set('grade_count', e.target.value)} />
                    </Field>
                    <Field id="gen-steps" label={pt('scales.generator.stepsPerGrade')} error={errors.steps_per_grade}>
                        <input id="gen-steps" type="number" min={1} max={30} className={inputCls} value={fields.steps_per_grade} onChange={(e) => set('steps_per_grade', e.target.value)} />
                    </Field>
                    <Field id="gen-first" label={pt('scales.generator.firstStep')} error={errors.first_step_no} help={pt('scales.generator.firstStepHelp')}>
                        <select id="gen-first" className={inputCls} value={fields.first_step_no} onChange={(e) => set('first_step_no', e.target.value as '0' | '1')}><option value="0">0</option><option value="1">1</option></select>
                    </Field>
                    <Field id="gen-base" label={pt('scales.generator.baseSalary')} error={errors.base_salary} className="lg:col-span-3">
                        <input id="gen-base" type="number" min={0} step="0.01" className={cx(inputCls, 'sm:max-w-xs')} value={fields.base_salary} onChange={(e) => set('base_salary', e.target.value)} />
                    </Field>
                    <Field id="gen-step-mode" label={pt('scales.generator.stepIncrease')} error={errors.step_mode} className="sm:col-span-2 lg:col-span-2">
                        <div className="flex gap-2">
                            <select id="gen-step-mode" className={inputCls} value={fields.step_mode} onChange={(e) => set('step_mode', e.target.value as ScaleIncreaseMode)}>
                                <option value="percent">{pt('scales.generator.percent')}</option>
                                <option value="amount">{pt('scales.generator.amount')}</option>
                            </select>
                            <input type="number" min={0} step="0.01" className={cx(inputCls, 'w-32')} value={fields.step_value} aria-label={pt('scales.generator.value')} onChange={(e) => set('step_value', e.target.value)} />
                        </div>
                        {errors.step_value && <p className="mt-1 text-xs text-red-700 dark:text-red-400">{errors.step_value}</p>}
                    </Field>
                    <Field id="gen-round" label={pt('scales.generator.roundTo')} error={errors.round_to}>
                        <select id="gen-round" className={inputCls} value={fields.round_to} onChange={(e) => set('round_to', e.target.value)}>
                            <option value="0.01">{pt('scales.generator.roundCents')}</option>
                            {[1, 5, 10].map((n) => <option key={n} value={String(n)}>{pt('scales.generator.roundUnit', { n })}</option>)}
                        </select>
                    </Field>
                    <Field id="gen-grade-mode" label={pt('scales.generator.gradeIncrease')} error={errors.grade_mode} className="sm:col-span-2 lg:col-span-2">
                        <div className="flex gap-2">
                            <select id="gen-grade-mode" className={inputCls} value={fields.grade_mode} onChange={(e) => set('grade_mode', e.target.value as GradeIncreaseMode)}>
                                <option value="percent">{pt('scales.generator.percent')}</option>
                                <option value="amount">{pt('scales.generator.amount')}</option>
                                <option value="step_of_previous">{pt('scales.generator.stepOfPrevious')}</option>
                            </select>
                            <input type="number" min={0} step={fields.grade_mode === 'step_of_previous' ? 1 : 0.01} className={cx(inputCls, 'w-32')} value={fields.grade_value}
                                aria-label={fields.grade_mode === 'step_of_previous' ? pt('scales.generator.stepOfPreviousValue') : pt('scales.generator.value')} onChange={(e) => set('grade_value', e.target.value)} />
                        </div>
                        {errors.grade_value && <p className="mt-1 text-xs text-red-700 dark:text-red-400">{errors.grade_value}</p>}
                    </Field>
                    <div className="sm:col-span-2 lg:col-span-3">
                        <div className="flex items-center justify-between gap-3">
                            <div>
                                <p className="text-xs font-medium text-(--app-muted-foreground)">{pt('scales.generator.segments')}</p>
                                <p className={cx(mutedCls, 'text-xs')}>{pt('scales.generator.segmentsHelp')}</p>
                            </div>
                            <button type="button" className={secondaryBtn} onClick={() => setSegments([...segments, { key: Math.random(), start_grade: '', base_salary: '', step_value: fields.step_value }])}>{pt('scales.generator.addSegment')}</button>
                        </div>
                        {errors.segments && <p className="mt-1 text-xs text-red-700 dark:text-red-400">{errors.segments}</p>}
                        {segments.map((segment, index) => (
                            <div key={segment.key} className="mt-2 grid gap-2 sm:grid-cols-4">
                                <input type="number" min={2} max={gradeLabels.length} className={inputCls} value={segment.start_grade} placeholder={pt('scales.generator.segmentStart')} aria-label={pt('scales.generator.segmentStart')} onChange={(e) => updateSegment(segment.key, { start_grade: e.target.value })} />
                                <input type="number" min={0} step="0.01" className={inputCls} value={segment.base_salary} placeholder={pt('scales.generator.segmentBase')} aria-label={pt('scales.generator.segmentBase')} onChange={(e) => updateSegment(segment.key, { base_salary: e.target.value })} />
                                <input type="number" min={0} step="0.01" className={inputCls} value={segment.step_value} placeholder={pt('scales.generator.segmentStep')} aria-label={pt('scales.generator.segmentStep')} onChange={(e) => updateSegment(segment.key, { step_value: e.target.value })} />
                                <div className="flex items-center justify-end"><button type="button" className={dangerBtn} onClick={() => setSegments(segments.filter((row) => row.key !== segment.key))}>{pt('scales.generator.removeSegment')}</button></div>
                                {(errors[`segments.${index}.start_grade`] || errors[`segments.${index}.base_salary`] || errors[`segments.${index}.step_value`]) && <p className="text-xs text-red-700 sm:col-span-4 dark:text-red-400">{errors[`segments.${index}.start_grade`] ?? errors[`segments.${index}.base_salary`] ?? errors[`segments.${index}.step_value`]}</p>}
                            </div>
                        ))}
                    </div>
                    <div className="flex items-end justify-end sm:col-span-2 lg:col-span-3">
                        <button type="button" className={primaryBtn} disabled={busy} onClick={build}>{pt('scales.generator.build')}</button>
                    </div>
                    {built && <div className="sm:col-span-2 lg:col-span-3"><Notice tone="info">{pt('scales.generator.built', built)}</Notice></div>}
                </div>
            ))}
        </section>
    );
}

/** The published table pasted as text; read on the server (ScaleTableParser) into rows for the editor. */
function PasteForm({ onRead }: { onRead: (steps: BuiltSteps) => void }): JSX.Element {
    const { pt } = usePay();
    const [open, setOpen] = useState(false);
    const [table, setTable] = useState('');
    const [firstStep, setFirstStep] = useState<'0' | '1'>('0');
    const [error, setError] = useState<string | null>(null);
    const [warnings, setWarnings] = useState<string[]>([]);
    const [done, setDone] = useState<{ grades: number; columns: number; rows: number } | null>(null);
    const [busy, setBusy] = useState(false);

    const read = () => {
        setBusy(true);
        setError(null);
        setWarnings([]);
        window.axios.post<{ steps: BuiltSteps; grades: number; columns: number; warnings: string[] }>(route('pay.scales.parse'), { table, first_step_no: firstStep })
            .then(({ data }) => { onRead(data.steps); setWarnings(data.warnings); setDone({ grades: data.grades, columns: data.columns, rows: data.steps.length }); })
            .catch((failure: { response?: { data?: { errors?: Record<string, string[]>; message?: string } } }) => {
                const bag = failure.response?.data?.errors ?? {};
                setError(Object.values(bag)[0]?.[0] ?? failure.response?.data?.message ?? '');
            })
            .finally(() => setBusy(false));
    };

    return (
        <section className={cx(panelCls, 'mb-4 p-4')}>
            <div className="flex items-start justify-between gap-3">
                <div>
                    <h3 className={cx(sectionTitleCls, 'text-sm')}>{pt('scales.paste.title')}</h3>
                    {open && <p className={cx(mutedCls, 'mt-1 text-xs')}>{pt('scales.paste.help')}</p>}
                </div>
                <button type="button" className={secondaryBtn} onClick={() => setOpen(!open)}>{open ? pt('common.close') : pt('scales.paste.table')}</button>
            </div>
            {open && (
                <div className="mt-3 space-y-3">
                    <Field id="paste-table" label={pt('scales.paste.table')} error={error ?? undefined}>
                        <textarea id="paste-table" className={cx(textareaCls, 'min-h-40 font-mono text-xs')} value={table} placeholder={pt('scales.paste.placeholder')} onChange={(e) => setTable(e.target.value)} />
                    </Field>
                    <div className="flex flex-wrap items-end justify-between gap-3">
                        <Field id="paste-first" label={pt('scales.paste.firstColumn')}>
                            <select id="paste-first" className={cx(inputCls, 'w-24')} value={firstStep} onChange={(e) => setFirstStep(e.target.value as '0' | '1')}><option value="0">0</option><option value="1">1</option></select>
                        </Field>
                        <button type="button" className={primaryBtn} disabled={busy || table.trim() === ''} onClick={read}>{pt('scales.paste.read')}</button>
                    </div>
                    {done && <Notice tone="info">{pt('scales.paste.read_done', done)} {pt('scales.paste.formulaDropped')}</Notice>}
                    {warnings.map((warning) => <Notice key={warning} tone="warning">{warning}</Notice>)}
                </div>
            )}
        </section>
    );
}

export function ActivateButton({ scale }: { scale: PayScaleRow }): JSX.Element {
    const { pt } = usePay();
    const [open, setOpen] = useState(false);
    const [loading, setLoading] = useState(false);

    return (
        <div className="flex justify-end">
            <button type="button" className={primaryBtn} onClick={() => setOpen(true)} disabled={(scale.steps_count ?? 0) === 0}>{pt('scales.activate')}</button>
            <ConfirmationDialog open={open} onClose={() => setOpen(false)} title={pt('scales.activate')} description={pt('scales.activateConfirm', { date: scale.effective_from })}
                confirmLabel={pt('scales.activate')} cancelLabel={pt('common.cancel')} loading={loading}
                onConfirm={() => { setLoading(true); router.post(route('pay.scales.activate', scale.id), {}, { preserveScroll: true, onFinish: () => { setLoading(false); setOpen(false); } }); }} />
        </div>
    );
}
