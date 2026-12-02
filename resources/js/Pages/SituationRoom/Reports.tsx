import { useState } from 'react';
import { Head } from '@inertiajs/react';
import { Card, buttonClassName, cx } from '@euisis/ui';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageHeader from '@/Components/PageHeader';
import { DownloadIcon } from '@/Components/Icons';
import CategoryIcon from '@/Components/SituationRoom/CategoryIcon';
import { SECTION_ACCENT, tinted } from '@/Components/SituationRoom/sectionAccent';
import { useSituationLabels } from '@/Components/SituationRoom/useSituationLabels';
import type { SrCategory, SrFilters, SrLabels, SrQuery } from '@/types/situationRoom';

type Props = { labels: SrLabels; categories: SrCategory[]; filters: SrFilters; query: SrQuery; formats: Array<'csv' | 'xlsx' | 'pdf'> };

const SECTIONS: SrCategory['section'][] = ['command', 'people', 'public_voice', 'operations', 'governance'];
const FORMAT_TINT: Record<string, string> = { csv: '#14b8a6', xlsx: '#10b981', pdf: '#f43f5e' };

/** One choice among a few, drawn as a tile: the chosen one carries the primary colour. */
function Choice({ name, value, current, onChange, children }: { name: string; value: string; current: string; onChange: (value: string) => void; children: React.ReactNode }) {
    const checked = value === current;

    return (
        <label className={cx(
            'flex cursor-pointer items-center gap-2.5 rounded-control border px-3 py-2.5 text-sm transition-colors has-focus-visible:outline-solid has-focus-visible:outline-2 has-focus-visible:outline-primary',
            checked ? 'border-primary bg-primary-light font-semibold text-primary' : 'border-(--app-border) bg-(--app-surface) text-(--app-foreground) hover:border-primary',
        )}>
            <input type="radio" name={name} value={value} checked={checked} onChange={() => onChange(value)} className="sr-only" />
            {children}
        </label>
    );
}

/**
 * Executive Reports: download a category exactly as the screen shows it —
 * the same scope, period and filters (carried in the link) — as CSV, Excel
 * or PDF, in English (Gregorian) or Amharic (Ethiopian calendar). The
 * categories are laid out by area, as on the landing page; the file's
 * format and language sit beside them with the download itself.
 */
export default function SituationRoomReports({ categories, query, formats }: Props) {
    const { sr, locale } = useSituationLabels();
    const [category, setCategory] = useState(categories[0]?.key ?? '');
    const [format, setFormat] = useState<string>(formats[0] ?? 'pdf');
    const [language, setLanguage] = useState<string>(locale === 'am' ? 'am' : 'en');
    const href = category ? route('situation-room.reports.export', { ...query, category, format, locale: language }) : '#';
    const chosen = categories.find((c) => c.key === category);

    return (
        <AuthenticatedLayout header={<PageHeader title={sr('reports.title')} description={sr('reports.intro')} backHref={route('situation-room.index', query)} />}>
            <Head title={`${sr('reports.title')} · ${sr('title')}`} />

            <div className="grid grid-cols-1 items-start gap-5 xl:grid-cols-3">
                <Card className="p-4 xl:col-span-2">
                    <fieldset>
                        <legend className="text-sm font-semibold text-(--app-foreground)">{sr('reports.category')}</legend>
                        <div className="mt-3 space-y-4">
                            {SECTIONS.map((section) => {
                                const items = categories.filter((c) => c.section === section);
                                if (items.length === 0) return null;
                                return (
                                    <div key={section}>
                                        <p className="flex items-center gap-2 text-xs font-semibold text-(--app-muted-foreground)">
                                            <span aria-hidden="true" className="h-3 w-1 rounded-full" style={{ background: SECTION_ACCENT[section] }} />
                                            {sr(`sections.${section}`)}
                                        </p>
                                        <div className="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                            {items.map((c) => (
                                                <Choice key={c.key} name="sr-report-category" value={c.key} current={category} onChange={setCategory}>
                                                    <span aria-hidden="true" className="flex h-7 w-7 shrink-0 items-center justify-center rounded-control" style={tinted(SECTION_ACCENT[section])}>
                                                        <CategoryIcon name={c.icon} className="h-4 w-4" />
                                                    </span>
                                                    <span className="min-w-0 leading-snug">{sr(`categories.${c.key}.title`)}</span>
                                                </Choice>
                                            ))}
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </fieldset>
                </Card>

                <Card className="space-y-5 p-4 xl:sticky xl:top-20">
                    <fieldset>
                        <legend className="text-sm font-semibold text-(--app-foreground)">{sr('reports.format')}</legend>
                        <div className="mt-2 grid grid-cols-3 gap-2">
                            {formats.map((f) => (
                                <Choice key={f} name="sr-report-format" value={f} current={format} onChange={setFormat}>
                                    <span aria-hidden="true" className="h-2 w-2 shrink-0 rounded-full" style={{ background: FORMAT_TINT[f] }} />
                                    {sr(`reports.formats.${f}`)}
                                </Choice>
                            ))}
                        </div>
                    </fieldset>

                    <fieldset>
                        <legend className="text-sm font-semibold text-(--app-foreground)">{sr('reports.language')}</legend>
                        <div className="mt-2 grid grid-cols-1 gap-2">
                            {['en', 'am'].map((l) => (
                                <Choice key={l} name="sr-report-language" value={l} current={language} onChange={setLanguage}>{sr(`reports.languages.${l}`)}</Choice>
                            ))}
                        </div>
                    </fieldset>

                    <div className="border-t border-(--app-border) pt-4">
                        {chosen && (
                            <p className="mb-3 text-sm font-semibold leading-snug text-(--app-foreground)">
                                {sr(`categories.${chosen.key}.title`)}
                                <span className="font-normal text-(--app-muted-foreground)"> · {sr(`reports.formats.${format}`)}</span>
                            </p>
                        )}
                        {/* A file download, not an Inertia visit. */}
                        <a href={href} className={cx(buttonClassName({ variant: 'primary' }), 'w-full justify-center')} aria-disabled={!category}>
                            <DownloadIcon className="mr-2 h-4 w-4" aria-hidden="true" />
                            {sr('reports.download')}
                        </a>
                    </div>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
