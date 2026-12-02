import type { ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import LocalizedDateDisplay from '@/Components/Calendar/LocalizedDateDisplay';
import { Card, CardTitle, cx, type Tone } from '@/Components/ui';

/** A titled card: the one container for a block of content on an Intelligence page. */
export function Section({ title, description, aside, flush = false, className, children }: {
    title: ReactNode;
    description?: ReactNode;
    /** Badges or one small action, on the title row. */
    aside?: ReactNode;
    /** No inner padding: for a table or a divided list that runs edge to edge. */
    flush?: boolean;
    className?: string;
    children: ReactNode;
}) {
    return (
        <Card className={cx('overflow-hidden p-0', className)}>
            <div className="flex flex-wrap items-start justify-between gap-x-3 gap-y-2 border-b border-(--app-border) px-(--card-padding) py-3">
                <div className="min-w-0">
                    <CardTitle>{title}</CardTitle>
                    {description && <p className="mt-0.5 text-xs text-(--app-muted-foreground)">{description}</p>}
                </div>
                {aside && <div className="flex shrink-0 flex-wrap items-center gap-1.5">{aside}</div>}
            </div>
            <div className={flush ? undefined : 'p-(--card-padding)'}>{children}</div>
        </Card>
    );
}

/** Label and value pairs in a grid: the summary of a record or a group of settings. */
export function Facts({ rows, columns = 3 }: { rows: Array<[string, ReactNode]>; columns?: 2 | 3 }) {
    return (
        <dl className={cx('grid grid-cols-2 gap-x-6 gap-y-4 text-sm', columns === 3 && 'sm:grid-cols-3')}>
            {rows.map(([label, value]) => (
                <div key={label} className="min-w-0">
                    <dt className="text-xs text-(--app-muted-foreground)">{label}</dt>
                    <dd className="mt-0.5 wrap-break-word font-medium text-(--app-foreground)">{value}</dd>
                </div>
            ))}
        </dl>
    );
}

/** The sentence a list or a section shows when it has nothing. */
export function EmptyNote({ children, className }: { children: ReactNode; className?: string }) {
    return <p className={cx('px-(--card-padding) py-8 text-center text-sm text-(--app-muted-foreground)', className)}>{children}</p>;
}

/** A small uppercase heading inside a section. */
export function SubHeading({ children, className }: { children: ReactNode; className?: string }) {
    return <h3 className={cx('text-xs font-semibold uppercase tracking-wide text-(--app-muted-foreground)', className)}>{children}</h3>;
}

export type TileTone = Tone | 'primary';

const TONE_DOT: Record<TileTone, string> = {
    primary: 'bg-primary',
    danger: 'bg-red-500',
    warning: 'bg-amber-500',
    info: 'bg-sky-500',
    success: 'bg-emerald-500',
    neutral: 'bg-slate-400',
};

export type StatTileItem = {
    key: string;
    label: ReactNode;
    value: number | string;
    hint?: ReactNode;
    tone?: TileTone;
    /** A tile with a link is a filter or a door; without one it is only a figure. */
    href?: string;
    active?: boolean;
};

/**
 * A row of count tiles. When the tiles carry links the row is a navigation
 * list (a filter, or doors to lists) and the chosen tile is ringed.
 */
export function StatTiles({ items, label }: { items: StatTileItem[]; label: string }) {
    const linked = items.some((item) => item.href);
    const grid = cx('grid grid-cols-2 gap-3', items.length === 3 ? 'sm:grid-cols-3' : items.length >= 5 ? 'sm:grid-cols-3 xl:grid-cols-5' : 'lg:grid-cols-4');
    const tile = 'flex h-full flex-col gap-1 rounded-card border bg-(--app-surface) p-4';

    const body = (item: StatTileItem) => (
        <>
            <span className="flex items-center gap-2 text-sm font-medium text-(--app-foreground)">
                <span className={cx('h-2 w-2 shrink-0 rounded-full', TONE_DOT[item.tone ?? 'primary'])} aria-hidden="true" />
                {item.label}
            </span>
            <span className="text-2xl font-semibold tabular-nums text-(--app-foreground)">{typeof item.value === 'number' ? item.value.toLocaleString() : item.value}</span>
            {item.hint && <span className="text-xs text-(--app-muted-foreground)">{item.hint}</span>}
        </>
    );

    const list = (
        <ul className={grid}>
            {items.map((item) => (
                <li key={item.key}>
                    {item.href ? (
                        <Link
                            href={item.href}
                            preserveScroll
                            aria-current={item.active ? 'page' : undefined}
                            className={cx(
                                tile,
                                'transition-colors hover:border-(--app-border-strong) focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
                                item.active ? 'border-transparent ring-2 ring-primary' : 'border-(--app-border)',
                            )}
                        >
                            {body(item)}
                        </Link>
                    ) : (
                        <div className={cx(tile, 'border-(--app-border)')}>{body(item)}</div>
                    )}
                </li>
            ))}
        </ul>
    );

    return linked ? <nav aria-label={label}>{list}</nav> : <section aria-label={label}>{list}</section>;
}

const TONE_BAR: Record<TileTone, string> = {
    primary: 'bg-primary',
    danger: 'bg-red-500',
    warning: 'bg-amber-500',
    info: 'bg-sky-500',
    success: 'bg-emerald-500',
    neutral: 'bg-slate-300 dark:bg-slate-600',
};

/**
 * One record written in sentences (an alert, a recommendation): a coloured
 * edge for its weight, a line of facts, the title with its badges, the text,
 * and a footer for who acted and what can be done.
 */
export function RecordCard({ tone = 'neutral', meta, title, badges, footer, children }: {
    tone?: TileTone;
    meta?: ReactNode;
    title: ReactNode;
    badges?: ReactNode;
    footer?: ReactNode;
    children?: ReactNode;
}) {
    return (
        <Card className="relative overflow-hidden p-0">
            <span className={cx('absolute inset-y-0 start-0 w-1', TONE_BAR[tone])} aria-hidden="true" />
            <div className="space-y-3 py-4 ps-5 pe-4">
                <div className="flex flex-wrap items-start justify-between gap-x-3 gap-y-2">
                    <div className="min-w-0 flex-1">
                        {meta && <div className="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-(--app-muted-foreground)">{meta}</div>}
                        <h2 className={cx('wrap-break-word font-semibold text-(--app-foreground)', meta ? 'mt-1' : undefined)}>{title}</h2>
                    </div>
                    {badges && <div className="flex shrink-0 flex-wrap items-center gap-1.5">{badges}</div>}
                </div>
                {children}
                {footer && <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 border-t border-(--app-border) pt-3 text-xs text-(--app-muted-foreground)">{footer}</div>}
            </div>
        </Card>
    );
}

const ISO_DATE_TIME = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/;

/** An evidence value as people read it: a recorded moment in the reader's calendar, nothing as a dash, the rest as it is. */
export function EvidenceValue({ value }: { value: string | number | null | undefined }) {
    if (value === null || value === undefined || value === '') return <>—</>;
    if (typeof value === 'string' && ISO_DATE_TIME.test(value)) return <LocalizedDateDisplay value={value} withTime />;

    return <>{typeof value === 'number' ? value.toLocaleString() : value}</>;
}

/** A highlighted note inside a record: the recommended next step, a probable cause. */
export function Callout({ label, aside, children }: { label: ReactNode; aside?: ReactNode; children: ReactNode }) {
    return (
        <div className="rounded-control bg-(--app-surface-muted) px-3 py-2 text-sm text-(--app-foreground)">
            <div className="mb-0.5 flex flex-wrap items-center gap-2">
                <span className="text-xs font-semibold text-(--app-muted-foreground)">{label}</span>
                {aside}
            </div>
            {children}
        </div>
    );
}
