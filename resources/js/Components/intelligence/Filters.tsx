import type { ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { cx } from '@/Components/ui';

/** The band that holds a page's filter rows, so filters sit in the same place on every list. */
export function FilterPanel({ label, children }: { label: string; children: ReactNode }) {
    return (
        <section aria-label={label} className="space-y-2.5 rounded-card border border-(--app-border) bg-(--app-surface) px-4 py-3">
            {children}
        </section>
    );
}

/** One filter as a row of links: the server re-reads the query, and the address keeps the choice. */
export function FilterChips({ label, options, value, build }: {
    label: string;
    options: Array<{ key: string; label: string; count?: number }>;
    value: string;
    build: (key: string) => string;
}) {
    return (
        <div className="flex flex-col gap-1.5 sm:flex-row sm:items-center sm:gap-3">
            <span className="shrink-0 text-xs font-medium text-(--app-muted-foreground) sm:w-24">{label}</span>
            <div className="flex flex-wrap items-center gap-1.5">
                {options.map((option) => {
                    const active = option.key === value;

                    return (
                        <Link
                            key={option.key}
                            href={build(option.key)}
                            preserveScroll
                            aria-current={active ? 'true' : undefined}
                            className={cx(
                                'inline-flex items-center gap-1.5 rounded-control border px-2.5 py-1 text-xs transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary',
                                active
                                    ? 'border-primary bg-primary font-medium text-white'
                                    : 'border-(--app-border) text-(--app-foreground) hover:border-(--app-border-strong)',
                            )}
                        >
                            {option.label}
                            {option.count !== undefined && <span className={cx('tabular-nums', active ? 'text-white/80' : 'text-(--app-muted-foreground)')}>{option.count}</span>}
                        </Link>
                    );
                })}
            </div>
        </div>
    );
}
