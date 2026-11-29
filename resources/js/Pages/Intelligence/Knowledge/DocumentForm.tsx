import { useMemo, type FormEvent } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import PageHeader from '@/Components/PageHeader';
import SearchableSelect, { type SearchableSelectOption } from '@/Components/ui/SearchableSelect';
import { useSituationLabels } from '@/Components/SituationRoom/useSituationLabels';
import { Alert, Button, Card, CardTitle, FieldError, FormField, Input, Textarea, buttonClassName, cx } from '@/Components/ui';
import { useLocale } from '@/hooks/useLocale';
import type { PageProps } from '@/types';
import type { SrLabels } from '@/types/situationRoom';
import type { KnowledgeClassification, KnowledgeDocumentEditable, KnowledgeFormOptions } from '@/types/intelligenceKnowledge';

type Props = {
    labels?: SrLabels;
    options: KnowledgeFormOptions;
    scoped: boolean;
    document: KnowledgeDocumentEditable | null;
};

const CLASS_ACCENT: Record<KnowledgeClassification, string> = {
    public: 'bg-sky-500',
    internal: 'bg-slate-400',
    confidential: 'bg-amber-500',
    restricted: 'bg-red-500',
};

/** The `#`, `##` and `###` headings of a Markdown body, skipping fenced code — the sections the chunker will make. */
function outline(body: string): Array<{ level: number; text: string }> {
    const headings: Array<{ level: number; text: string }> = [];
    let fenced = false;
    for (const line of body.split(/\r?\n/)) {
        if (/^\s*(```|~~~)/.test(line)) {
            fenced = !fenced;
            continue;
        }
        const match = fenced ? null : /^(#{1,3})\s+(.+?)\s*#*\s*$/.exec(line);
        if (match) headings.push({ level: match[1].length, text: match[2] });
    }
    return headings;
}

/**
 * Write or revise one knowledge document: the text on the left, who may read
 * it on the right. A new document is saved as a draft; changing the text of an
 * existing one saves the next version as a draft, to be approved from the list.
 */
export default function KnowledgeDocumentForm({ options, scoped, document }: PageProps<Props>) {
    const { t, locale } = useLocale();
    const { sr } = useSituationLabels();
    const editing = document !== null;
    const title = editing ? t('intelligenceKnowledge.documents.edit') : t('intelligenceKnowledge.documents.add');

    const form = useForm({
        title: document?.title ?? '',
        body: document?.body ?? '',
        classification: document?.classification ?? ('internal' as KnowledgeClassification),
        language: document?.language ?? (locale === 'am' ? 'am' : 'en') as 'en' | 'am',
        organization_id: document?.organization_id ?? '',
        required_permission: document?.required_permission ?? '',
    });

    const organizationOptions = useMemo<SearchableSelectOption[]>(() => options.organizations.map((o) => ({
        value: o.id,
        label: `${(locale === 'am' && o.name_am) || o.name_en}${o.code ? ` (${o.code})` : ''}`,
        keywords: [o.name_en, o.name_am, o.code].filter(Boolean).join(' '),
    })), [options.organizations, locale]);
    const permissionOptions = useMemo<SearchableSelectOption[]>(() => options.permissions.map((p) => {
        const label = (locale === 'am' ? p.label_am : p.label_en) ?? p.label_en;
        return { value: p.name, label: label ? `${label} — ${p.name}` : p.name, keywords: [p.name, p.label_en, p.label_am].filter(Boolean).join(' ') };
    }), [options.permissions, locale]);

    const sections = useMemo(() => outline(form.data.body), [form.data.body]);
    const bodyChanged = editing && form.data.body !== document.body;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform((data) => ({ ...data, organization_id: data.organization_id || null, required_permission: data.required_permission || null }));
        if (editing) {
            form.patch(route('intelligence.knowledge.documents.update', document.id), { preserveScroll: true });
        } else {
            form.post(route('intelligence.knowledge.documents.store'), { preserveScroll: true });
        }
    };

    return (
        <AuthenticatedLayout header={<PageHeader title={title} description={t('intelligenceKnowledge.documents.form.description')} backHref={route('intelligence.knowledge.documents.index')} />}>
            <Head title={`${title} · ${t('intelligence.title')}`} />

            <form onSubmit={submit} className="space-y-5" noValidate>
                {editing && document.source_type === 'repo_doc' && document.source_path && (
                    <Alert tone="info">{t('intelligenceKnowledge.documents.form.repoNote').replace('{path}', document.source_path)}</Alert>
                )}
                {editing && bodyChanged && document.status !== 'draft' && (
                    <Alert tone="warning">{t('intelligenceKnowledge.documents.form.revisionNote').replace('{version}', String(document.version + 1))}</Alert>
                )}

                <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_22rem]">
                    <Card className="p-0">
                        <div className="border-b border-(--app-border) px-(--card-padding) py-3"><CardTitle>{t('intelligenceKnowledge.documents.form.content')}</CardTitle></div>
                        <div className="space-y-4 p-(--card-padding)">
                            <FormField id="kd-title" label={t('intelligenceKnowledge.documents.create.titleField')} required error={form.errors.title}>
                                {({ id }) => <Input id={id} value={form.data.title} maxLength={190} autoFocus={!editing} onChange={(e) => form.setData('title', e.target.value)} />}
                            </FormField>
                            <FormField id="kd-body" label={t('intelligenceKnowledge.documents.create.body')} description={t('intelligenceKnowledge.documents.create.bodyHelp')} required error={form.errors.body}>
                                {({ id }) => (
                                    <Textarea
                                        id={id}
                                        value={form.data.body}
                                        onChange={(e) => form.setData('body', e.target.value)}
                                        className="min-h-[28rem] font-mono text-xs leading-relaxed"
                                        placeholder={t('intelligenceKnowledge.documents.form.bodyPlaceholder')}
                                        spellCheck
                                    />
                                )}
                            </FormField>
                            <p className="text-xs text-(--app-muted-foreground)" aria-live="polite">
                                {t('intelligenceKnowledge.documents.form.stats')
                                    .replace('{chars}', form.data.body.length.toLocaleString(locale === 'am' ? 'am-ET' : 'en-US'))
                                    .replace('{sections}', String(Math.max(sections.length, form.data.body.trim() ? 1 : 0)))}
                            </p>
                        </div>
                    </Card>

                    <div className="space-y-5 lg:sticky lg:top-4">
                        <Card className="p-0">
                            <div className="border-b border-(--app-border) px-(--card-padding) py-3"><CardTitle>{t('intelligenceKnowledge.documents.form.readers')}</CardTitle></div>
                            <div className="space-y-4 p-(--card-padding)">
                                <fieldset>
                                    <legend className="mb-2 text-sm font-medium text-(--app-foreground)">{t('intelligenceKnowledge.documents.classification')}</legend>
                                    <div className="space-y-2">
                                        {options.classifications.map((c) => {
                                            const checked = form.data.classification === c;
                                            return (
                                                <label
                                                    key={c}
                                                    className={cx(
                                                        'flex cursor-pointer gap-3 rounded-control border p-3 transition-colors has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-primary',
                                                        checked ? 'border-primary bg-primary/5' : 'border-(--app-border) hover:border-(--app-border-strong)',
                                                    )}
                                                >
                                                    <input type="radio" name="classification" value={c} checked={checked} onChange={() => form.setData('classification', c)} className="mt-0.5 h-4 w-4 shrink-0 border-(--app-border-strong) text-primary focus:ring-primary" />
                                                    <span className="min-w-0">
                                                        <span className="flex items-center gap-2 text-sm font-medium text-(--app-foreground)">
                                                            <span className={cx('h-2 w-2 rounded-full', CLASS_ACCENT[c])} aria-hidden="true" />
                                                            {sr(`intelligence.classifications.${c}`)}
                                                        </span>
                                                        <span className="mt-0.5 block text-xs text-(--app-muted-foreground)">{t(`intelligenceKnowledge.documents.form.classHelp.${c}`)}</span>
                                                    </span>
                                                </label>
                                            );
                                        })}
                                    </div>
                                    <FieldError>{form.errors.classification}</FieldError>
                                </fieldset>

                                <FormField id="kd-permission" label={t('intelligenceKnowledge.documents.requiredPermission')} description={t('intelligenceKnowledge.documents.form.permissionHelp')} error={form.errors.required_permission}>
                                    {({ id }) => (
                                        <SearchableSelect
                                            id={id}
                                            value={form.data.required_permission}
                                            options={permissionOptions}
                                            onChange={(value) => form.setData('required_permission', value)}
                                            placeholder={t('intelligenceKnowledge.documents.form.permissionPlaceholder')}
                                            searchPlaceholder={t('intelligenceKnowledge.documents.form.searchPermissions')}
                                        />
                                    )}
                                </FormField>

                                <FormField id="kd-organization" label={t('intelligenceKnowledge.documents.scope')} description={scoped ? t('intelligenceKnowledge.documents.scopedNote') : t('intelligenceKnowledge.documents.form.organizationHelp')} error={form.errors.organization_id}>
                                    {({ id }) => (
                                        <SearchableSelect
                                            id={id}
                                            value={form.data.organization_id}
                                            options={organizationOptions}
                                            onChange={(value) => form.setData('organization_id', value)}
                                            placeholder={t('intelligenceKnowledge.documents.form.organizationPlaceholder')}
                                            searchPlaceholder={t('intelligenceKnowledge.documents.form.searchOrganizations')}
                                        />
                                    )}
                                </FormField>

                                <fieldset>
                                    <legend className="mb-2 text-sm font-medium text-(--app-foreground)">{t('intelligenceKnowledge.documents.language')}</legend>
                                    <div className="grid grid-cols-2 gap-2">
                                        {options.languages.map((l) => (
                                            <label
                                                key={l}
                                                className={cx(
                                                    'flex cursor-pointer items-center justify-center gap-2 rounded-control border px-3 py-2 text-sm transition-colors has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-primary',
                                                    form.data.language === l ? 'border-primary bg-primary/5 font-medium text-(--app-foreground)' : 'border-(--app-border) text-(--app-muted-foreground) hover:border-(--app-border-strong)',
                                                )}
                                            >
                                                <input type="radio" name="language" value={l} checked={form.data.language === l} onChange={() => form.setData('language', l)} className="sr-only" />
                                                {l === 'am' ? t('common.amharic') : t('common.english')}
                                            </label>
                                        ))}
                                    </div>
                                    <FieldError>{form.errors.language}</FieldError>
                                </fieldset>
                            </div>
                        </Card>

                        <Card className="p-0">
                            <div className="border-b border-(--app-border) px-(--card-padding) py-3"><CardTitle>{t('intelligenceKnowledge.documents.form.outline')}</CardTitle></div>
                            <div className="p-(--card-padding)">
                                {sections.length === 0 ? (
                                    <p className="text-xs text-(--app-muted-foreground)">{t('intelligenceKnowledge.documents.form.noHeadings')}</p>
                                ) : (
                                    <ol className="max-h-64 space-y-1 overflow-y-auto text-sm">
                                        {sections.map((s, i) => (
                                            <li key={`${i}-${s.text}`} className={cx('truncate text-(--app-foreground)', s.level === 2 && 'ps-3 text-(--app-muted-foreground)', s.level === 3 && 'ps-6 text-xs text-(--app-muted-foreground)')} title={s.text}>{s.text}</li>
                                        ))}
                                    </ol>
                                )}
                            </div>
                        </Card>
                    </div>
                </div>

                <div className="sticky bottom-0 z-10 -mx-1 flex flex-wrap items-center justify-between gap-3 rounded-card border border-(--app-border) bg-(--app-surface) px-4 py-3 shadow-sm">
                    <p className="text-xs text-(--app-muted-foreground)">{editing ? t('intelligenceKnowledge.documents.form.editNote') : t('intelligenceKnowledge.documents.form.draftNote')}</p>
                    <div className="flex gap-2">
                        <Link href={route('intelligence.knowledge.documents.index')} className={buttonClassName({ variant: 'outline' })}>{t('common.cancel')}</Link>
                        <Button type="submit" loading={form.processing} disabled={editing && !form.isDirty}>
                            {editing ? t('intelligenceKnowledge.documents.form.save') : t('intelligenceKnowledge.documents.create.submit')}
                        </Button>
                    </div>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
