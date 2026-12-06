import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import { badgeClassName, cx } from '@/Components/ui';
import { useLocale } from '@/hooks/useLocale';

export type CommitteeMembership = {
    id: string;
    committee_id: string;
    committee_name_en: string;
    committee_name_am: string | null;
    committee_type: string;
    committee_status: string;
    organization_name_en: string | null;
    organization_name_am: string | null;
    role: string;
    selection_source: string | null;
    term_number: number | null;
    effective_from: string | null;
    effective_to: string | null;
    appointment_reference: string | null;
    approved_at: string | null;
    serving: boolean;
    /** The seat itself is current, even while the committee awaits approval. */
    seat_active?: boolean;
    end_reason: string | null;
};

const ETHIOPIC = /[\u1200-\u139F\u2D80-\u2DDF\uAB00-\uAB2F]/;

/**
 * A name in the reader's language, judged by its script: a name typed into
 * the wrong field (Amharic in the English box, English in the Amharic box) is
 * still shown in the right language. Falls back to whichever name exists.
 */
export function committeeName(en: string | null, am: string | null, locale: string): string {
    const names = [en, am].filter((value): value is string => Boolean(value && value.trim()));
    const wanted = names.find((value) => (locale === 'am') === ETHIOPIC.test(value));

    return wanted ?? (locale === 'am' ? (am || en || '') : (en || am || ''));
}

/** Reads a translation, falling back to the raw value when no text exists for it. */
export function useCommitteeText() {
    const { t, locale } = useLocale();
    const label = (group: 'roles' | 'types' | 'sources', value: string | null): string => {
        if (!value) return '—';
        const key = `committeeSeats.${group}.${value}`;
        const text = t(key);
        return text === key ? value : text;
    };
    const name = (en: string | null, am: string | null): string => committeeName(en, am, locale);

    return { t, locale, label, name };
}

/**
 * The employee's committee seats, serving first (ADR 0043). Used on My
 * Committees and, compactly, on My Profile.
 */
export default function CommitteeMemberships({ memberships, compact = false }: { memberships: CommitteeMembership[]; compact?: boolean }) {
    const { t, label, name } = useCommitteeText();

    if (memberships.length === 0) {
        return <p className="text-sm text-(--app-muted-foreground)">{t('committeeSeats.noMemberships')}</p>;
    }

    const state = (m: CommitteeMembership): { text: string; tone: 'success' | 'warning' | 'neutral' } => {
        if (m.serving) return { text: t('committeeSeats.serving'), tone: 'success' };
        if (m.committee_status === 'pending_approval' && !m.end_reason && (!m.effective_to || m.effective_to >= new Date().toISOString().slice(0, 10))) {
            return { text: t('committeeSeats.pendingApproval'), tone: 'warning' };
        }
        if (m.committee_status === 'inactive') return { text: t('committeeSeats.committeeInactive'), tone: 'neutral' };

        return { text: t('committeeSeats.ended'), tone: 'neutral' };
    };

    return (
        <ul className="divide-y divide-(--app-border)">
            {memberships.map((m) => {
                const s = state(m);
                return (
                    <li key={m.id} className="py-3 first:pt-0 last:pb-0">
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="font-medium text-(--app-foreground)">{name(m.committee_name_en, m.committee_name_am)}</span>
                            <span className={badgeClassName('info')}>{label('roles', m.role)}</span>
                            <span className={badgeClassName(s.tone)}>{s.text}</span>
                        </div>
                        <p className="mt-1 text-sm text-(--app-muted-foreground)">
                            {label('types', m.committee_type)}
                            {(m.organization_name_en || m.organization_name_am) && <> · {name(m.organization_name_en, m.organization_name_am)}</>}
                        </p>
                        <dl className={cx('mt-3 grid gap-x-6 gap-y-2 text-sm', compact ? 'sm:grid-cols-2' : 'sm:grid-cols-3')}>
                            <div className="min-w-0">
                                <dt className="text-xs text-(--app-muted-foreground)">{t('committeeSeats.term')}</dt>
                                <dd className="mt-0.5">
                                    <LocalizedDateDisplay value={m.effective_from} />{' – '}
                                    {m.effective_to ? <LocalizedDateDisplay value={m.effective_to} /> : t('committeeSeats.openEnded')}
                                    {m.term_number ? <span className="ml-1 text-(--app-muted-foreground)">({t('committeeSeats.termNumber').replace(':n', String(m.term_number))})</span> : null}
                                </dd>
                            </div>
                            {m.selection_source && (
                                <div className="min-w-0">
                                    <dt className="text-xs text-(--app-muted-foreground)">{t('committeeSeats.selectedAs')}</dt>
                                    <dd className="mt-0.5">{label('sources', m.selection_source)}</dd>
                                </div>
                            )}
                            {!compact && m.appointment_reference && (
                                <div className="min-w-0">
                                    <dt className="text-xs text-(--app-muted-foreground)">{t('committeeSeats.appointmentReference')}</dt>
                                    <dd className="mt-0.5 break-all">{m.appointment_reference}</dd>
                                </div>
                            )}
                            {!compact && !m.serving && m.end_reason && (
                                <div className="min-w-0">
                                    <dt className="text-xs text-(--app-muted-foreground)">{t('committeeSeats.endReason')}</dt>
                                    <dd className="mt-0.5">{m.end_reason}</dd>
                                </div>
                            )}
                        </dl>
                    </li>
                );
            })}
        </ul>
    );
}
