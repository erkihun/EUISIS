import { type FormEvent } from 'react';
import { Link, useForm } from '@inertiajs/react';
import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import { ConfidenceBadge } from '@/Components/intelligence/Badges';
import IntelligenceLayout from '@/Components/intelligence/IntelligenceLayout';
import { EmptyNote, Section, SubHeading } from '@/Components/intelligence/Section';
import { useSituationLabels } from '@/Components/SituationRoom/useSituationLabels';
import { Alert, Button, FormField, Textarea, badgeClassName, buttonClassName } from '@/Components/ui';
import { useLocale } from '@/hooks/useLocale';
import type { PageProps } from '@/types';
import type { SrLabels } from '@/types/situationRoom';
import type { AiStatus, KnowledgeAnswer, KnowledgeQuestionRow } from '@/types/intelligenceKnowledge';

type Props = {
    labels: SrLabels;
    answer: KnowledgeAnswer | null;
    questions: KnowledgeQuestionRow[];
    documents_count: number;
    ai: AiStatus;
    knowledge_enabled: boolean;
    knowledge_outbound: boolean;
    can: { manage: boolean };
};

/**
 * The question page (brief §20–22). An answer is either a cited synthesis
 * from the approved passages or those passages quoted as they are; every
 * piece of model or document text is rendered as plain text, never as markup.
 */
export default function KnowledgeIndex({ answer, questions, documents_count, ai, knowledge_enabled, knowledge_outbound, can }: PageProps<Props>) {
    const { t, locale } = useLocale();
    const { sr } = useSituationLabels();
    const synthesis = knowledge_enabled && ai.enabled && ai.configured && !ai.breaker_open && knowledge_outbound;

    const form = useForm({ question: answer?.question ?? '', locale });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(route('intelligence.knowledge.ask'), { preserveScroll: true });
    };

    return (
        <IntelligenceLayout
            current="knowledge"
            title={t('intelligence.areas.knowledge.title')}
            description={t('intelligence.areas.knowledge.description')}
            actions={can.manage ? <Link href={route('intelligence.knowledge.documents.index')} className={buttonClassName({ variant: 'outline', size: 'sm' })}>{t('intelligenceKnowledge.documents.manage')}</Link> : undefined}
        >
            {!knowledge_enabled ? (
                <Alert tone="warning">{t('intelligenceKnowledge.status.disabled')}</Alert>
            ) : (
                <Alert tone="info">{synthesis ? t('intelligenceKnowledge.status.aiOn') : t('intelligenceKnowledge.status.aiOff')}</Alert>
            )}

            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <div className="space-y-5">
                    <Section title={t('intelligenceKnowledge.ask.title')}>
                        <form onSubmit={submit} className="space-y-4">
                            <FormField id="knowledge-question" label={t('intelligenceKnowledge.ask.label')} description={t('intelligenceKnowledge.ask.help')} error={form.errors.question}>
                                {({ id }) => (
                                    <Textarea
                                        id={id}
                                        value={form.data.question}
                                        onChange={(e) => form.setData('question', e.target.value)}
                                        placeholder={t('intelligenceKnowledge.ask.placeholder')}
                                        maxLength={1000}
                                        className="min-h-24"
                                        disabled={!knowledge_enabled}
                                    />
                                )}
                            </FormField>
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <span className="text-xs text-(--app-muted-foreground)">
                                    {documents_count > 0 ? t('intelligenceKnowledge.ask.documentsVisible').replace('{count}', String(documents_count)) : t('intelligenceKnowledge.ask.noDocuments')}
                                </span>
                                <Button type="submit" loading={form.processing} disabled={!knowledge_enabled || form.data.question.trim().length < 5}>{t('intelligenceKnowledge.ask.submit')}</Button>
                            </div>
                        </form>
                    </Section>

                    {answer && <AnswerCard answer={answer} />}
                </div>

                <Section title={t('intelligenceKnowledge.recent.title')} flush>
                    {questions.length === 0 ? (
                        <EmptyNote className="py-6">{t('intelligenceKnowledge.recent.none')}</EmptyNote>
                    ) : (
                        <ul className="divide-y divide-(--app-border)">
                            {questions.map((q) => (
                                <li key={q.id} className="space-y-1 px-(--card-padding) py-3 text-sm">
                                    <p className="text-(--app-foreground)">{q.question}</p>
                                    <div className="flex flex-wrap items-center gap-1.5 text-xs text-(--app-muted-foreground)">
                                        <span className={badgeClassName(q.mode === 'ai' ? 'info' : q.mode === 'extractive' ? 'neutral' : 'warning')}>{sr(`intelligence.modes.${q.mode}`)}</span>
                                        <span className={badgeClassName(q.grounded ? 'success' : 'neutral')}>{q.grounded ? t('intelligenceKnowledge.answer.grounded') : t('intelligenceKnowledge.answer.notGrounded')}</span>
                                        <span>{t('intelligenceKnowledge.recent.citations').replace('{count}', String(q.citations))}</span>
                                        <span>· <LocalizedDateDisplay value={q.asked_at} withTime /></span>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </Section>
            </div>
        </IntelligenceLayout>
    );
}

function AnswerCard({ answer }: { answer: KnowledgeAnswer }) {
    const { t } = useLocale();
    const { sr } = useSituationLabels();
    const section = (heading: string | null) => (heading ? `${t('intelligenceKnowledge.answer.section')}: ${heading}` : t('intelligenceKnowledge.answer.noSection'));

    return (
        <Section
            title={t('intelligenceKnowledge.answer.title')}
            aside={
                <>
                    <span className={badgeClassName(answer.mode === 'ai' ? 'info' : 'neutral')}>{sr(`intelligence.modes.${answer.mode}`)}</span>
                    <span className={badgeClassName(answer.grounded ? 'success' : 'warning')}>{answer.grounded ? t('intelligenceKnowledge.answer.grounded') : t('intelligenceKnowledge.answer.notGrounded')}</span>
                    {answer.confidence && <ConfidenceBadge confidence={answer.confidence} />}
                </>
            }
        >
            <div className="space-y-4 text-sm">
                <p className="text-(--app-muted-foreground)"><span className="font-medium text-(--app-foreground)">{t('intelligenceKnowledge.answer.question')}: </span>{answer.question}</p>

                {answer.notice && <Alert tone={answer.mode === 'none' ? 'warning' : 'info'}>{sr(`intelligence.notices.${answer.notice}`)}</Alert>}

                {answer.mode === 'ai' && answer.answer && answer.grounded && (
                    <p className="whitespace-pre-line text-(--app-foreground)">{answer.answer}</p>
                )}
                {!answer.grounded && answer.mode !== 'none' && (
                    <p className="font-medium text-(--app-foreground)">{t('intelligenceKnowledge.answer.unsupported')}</p>
                )}
                {answer.mode === 'ai' && !answer.grounded && answer.answer && (
                    <p className="whitespace-pre-line text-(--app-muted-foreground)">{answer.answer}</p>
                )}

                {answer.mode === 'extractive' && answer.passages.length > 0 && (
                    <div>
                        <SubHeading className="mb-1">{t('intelligenceKnowledge.answer.passages')}</SubHeading>
                        <p className="mb-2 text-xs text-(--app-muted-foreground)">{t('intelligenceKnowledge.answer.passageHint')}</p>
                        <ol className="space-y-2">
                            {answer.passages.map((p) => (
                                <li key={p.chunk_id} className="rounded-control border border-(--app-border) p-3">
                                    <div className="mb-1 flex flex-wrap items-center gap-1.5 text-xs text-(--app-muted-foreground)">
                                        <span className="font-mono">[{p.n}]</span>
                                        <span className="font-medium text-(--app-foreground)">{p.title}</span>
                                        <span>· {section(p.heading)}</span>
                                        <span className={badgeClassName('neutral')}>{sr(`intelligence.classifications.${p.classification}`)}</span>
                                    </div>
                                    <blockquote className="whitespace-pre-line border-s-2 border-(--app-border) ps-3 text-(--app-foreground)">{p.content}</blockquote>
                                </li>
                            ))}
                        </ol>
                    </div>
                )}

                {answer.citations.length > 0 && (
                    <div>
                        <SubHeading className="mb-1">{t('intelligenceKnowledge.answer.sources')}</SubHeading>
                        <ul className="space-y-1">
                            {answer.citations.map((c) => (
                                <li key={`${c.n}-${c.chunk_id}`} className="flex flex-wrap items-baseline gap-1.5">
                                    <span className="font-mono text-xs text-(--app-muted-foreground)">[{c.n}]</span>
                                    <span className="font-medium text-(--app-foreground)">{c.title}</span>
                                    <span className="text-xs text-(--app-muted-foreground)">· {section(c.heading)}</span>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}

                {answer.run_id && <p className="text-xs text-(--app-muted-foreground)">{t('intelligenceKnowledge.answer.runId')}: <span className="font-mono">{answer.run_id}</span></p>}
            </div>
        </Section>
    );
}
