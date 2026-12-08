import { cx, inputClassName } from '@euisis/ui';
import { useCallback, useEffect, useId, useLayoutEffect, useMemo, useRef, useState, type CSSProperties, type KeyboardEvent } from 'react';
import { createPortal } from 'react-dom';
import { useTranslator } from '@/hooks/useLocale';

type Row = { index: number; label: string; group: string; disabled: boolean };

type Box = {
    left: number;
    top: number;
    width: number;
    height: number;
    fontSize: string;
    radius: string;
    list: CSSProperties;
};

/** Rows drawn at first, and added each time the list is scrolled to its end. */
const PAGE = 200;

/**
 * The drop-down a pointer or key event belongs to, when search applies to it.
 * List boxes (`multiple`, `size` above 1) have no drop-down to replace, and a
 * `data-native-select` attribute on the select or an ancestor opts out.
 */
function searchableSelect(target: EventTarget | null): HTMLSelectElement | null {
    const el = target instanceof Element ? target.closest('select') : null;
    if (!el || el.multiple || el.size > 1 || el.disabled) return null;
    if (el.closest('[data-native-select]')) return null;

    return el;
}

function readRows(select: HTMLSelectElement): Row[] {
    return Array.from(select.options)
        // An unchoosable empty option is only the closed field's prompt.
        .filter((option) => !option.hidden && !(option.disabled && option.value === ''))
        .map((option) => {
            const group = option.parentElement instanceof HTMLOptGroupElement ? option.parentElement : null;

            return {
                index: option.index,
                label: (option.label || option.textContent || '').trim(),
                group: group?.label ?? '',
                disabled: option.disabled || group?.disabled === true,
            };
        });
}

/**
 * Makes every drop-down (`<select>`) on the page searchable in place.
 *
 * Mounted once at the root. Opening a select — by click, touch or keyboard —
 * shows this component's list instead of the browser's: the field itself
 * becomes the search box and typing narrows the options below it. Picking an
 * option sets the real select and fires its `change` event, so the page's own
 * `onChange`, form submission, validation and refs keep working unchanged, and
 * no page has to be edited for its selects to gain search.
 *
 * Keyboard: ↓/↑ move through the options, Enter picks one, Escape closes the
 * list, Tab closes it and moves on.
 */
export default function SelectSearch() {
    // Mounted outside the Inertia page, where useLocale() cannot read page props.
    const { t } = useTranslator();
    const listId = useId();
    const inputRef = useRef<HTMLInputElement>(null);
    const listRef = useRef<HTMLUListElement>(null);
    const [select, setSelect] = useState<HTMLSelectElement | null>(null);
    const selectRef = useRef<HTMLSelectElement | null>(null);
    const [box, setBox] = useState<Box | null>(null);
    const [query, setQuery] = useState('');
    /** The row the user moved the highlight to; null while it is still where the list put it. */
    const [moved, setMoved] = useState<number | null>(null);
    const [limit, setLimit] = useState(PAGE);
    /** Bumped when the select's options change while the list is open. */
    const [revision, setRevision] = useState(0);

    const close = useCallback((refocus: boolean) => {
        const el = selectRef.current;
        selectRef.current = null;
        setSelect(null);
        setBox(null);
        if (refocus && el?.isConnected) el.focus({ preventScroll: true });
    }, []);

    const open = useCallback((el: HTMLSelectElement, typed = '') => {
        if (selectRef.current === el) {
            // A second key typed before the search box took focus.
            if (typed) setQuery((current) => current + typed);
            return;
        }
        selectRef.current = el;
        setSelect(el);
        setQuery(typed);
        setMoved(null);
        setLimit(PAGE);
    }, []);

    // Take over the opening of every select on the page.
    useEffect(() => {
        let touch: { x: number; y: number } | null = null;

        function onMouseDown(event: MouseEvent) {
            if (event.button !== 0) return;
            const el = searchableSelect(event.target);
            if (!el) return;
            // Stops the browser's own list from opening.
            event.preventDefault();
            open(el);
        }

        function onTouchStart(event: TouchEvent) {
            const point = event.touches[0];
            touch = point ? { x: point.clientX, y: point.clientY } : null;
        }

        function onTouchEnd(event: TouchEvent) {
            const el = searchableSelect(event.target);
            const point = event.changedTouches[0];
            // A finger that travelled was scrolling the page, not opening the select.
            if (!el || !touch || !point || Math.hypot(point.clientX - touch.x, point.clientY - touch.y) > 10) return;
            event.preventDefault();
            open(el);
        }

        function onKeyDown(event: globalThis.KeyboardEvent) {
            if (event.ctrlKey || event.metaKey || event.isComposing) return;
            const el = searchableSelect(event.target);
            if (!el) return;

            if (event.key === ' ' || event.key === 'ArrowDown' || event.key === 'ArrowUp' || event.key === 'F4') {
                event.preventDefault();
                open(el);
            } else if (event.key.length === 1 && !event.altKey) {
                // Typing on a closed select starts the search with that letter.
                event.preventDefault();
                open(el, event.key);
            }
        }

        const onNavigate = () => { if (selectRef.current) close(false); };

        document.addEventListener('mousedown', onMouseDown, true);
        document.addEventListener('touchstart', onTouchStart, { capture: true, passive: true });
        document.addEventListener('touchend', onTouchEnd, { capture: true, passive: false });
        document.addEventListener('keydown', onKeyDown, true);
        document.addEventListener('inertia:navigate', onNavigate);

        return () => {
            document.removeEventListener('mousedown', onMouseDown, true);
            document.removeEventListener('touchstart', onTouchStart, true);
            document.removeEventListener('touchend', onTouchEnd, true);
            document.removeEventListener('keydown', onKeyDown, true);
            document.removeEventListener('inertia:navigate', onNavigate);
        };
    }, [open, close]);

    /*
     * The search box is laid exactly over the select and the list opens below
     * it, or above when there is more room there. Both are drawn on the page
     * body, so a card or table that clips its content cannot cut them off, and
     * they follow the select as the page scrolls or resizes.
     */
    useLayoutEffect(() => {
        if (!select) return;

        function measure() {
            const el = selectRef.current;
            if (!el) return;
            const anchor = el.getBoundingClientRect();
            if (!el.isConnected || (anchor.width === 0 && anchor.height === 0)) {
                close(false);
                return;
            }

            const gap = 4;
            const gutter = 8;
            const style = getComputedStyle(el);
            // A narrow select (a page-size picker) still gets room to type in.
            const width = Math.min(Math.max(anchor.width, 176), window.innerWidth - gutter * 2);
            const left = Math.max(gutter, Math.min(anchor.left, window.innerWidth - width - gutter));
            const below = window.innerHeight - anchor.bottom - gap - gutter;
            const above = anchor.top - gap - gutter;
            const openAbove = below < 160 && above > below;

            setBox({
                left,
                top: anchor.top,
                width,
                height: anchor.height,
                fontSize: style.fontSize,
                radius: style.borderRadius,
                list: {
                    left,
                    width: Math.min(Math.max(width, 224), window.innerWidth - left - gutter),
                    maxHeight: Math.max(96, Math.min(288, openAbove ? above : below)),
                    ...(openAbove
                        ? { bottom: window.innerHeight - anchor.top + gap }
                        : { top: anchor.bottom + gap }),
                },
            });
        }

        measure();
        window.addEventListener('resize', measure);
        window.addEventListener('scroll', measure, true);

        // Options that arrive or change while the list is open (a dependent select).
        const observer = new MutationObserver(() => setRevision((current) => current + 1));
        observer.observe(select, { childList: true, subtree: true, characterData: true, attributes: true });

        return () => {
            window.removeEventListener('resize', measure);
            window.removeEventListener('scroll', measure, true);
            observer.disconnect();
        };
    }, [select, close]);

    const visible = select !== null && box !== null;

    useLayoutEffect(() => {
        if (visible) inputRef.current?.focus({ preventScroll: true });
    }, [visible, select]);

    // eslint-disable-next-line react-hooks/exhaustive-deps -- `revision` re-reads the DOM options.
    const rows = useMemo(() => (select ? readRows(select) : []), [select, revision]);

    const matches = useMemo(() => {
        const terms = query.trim().toLowerCase().split(/\s+/).filter(Boolean);
        if (terms.length === 0) return rows;

        return rows.filter((row) => {
            const haystack = `${row.label} ${row.group}`.toLowerCase();

            return terms.every((term) => haystack.includes(term));
        });
    }, [rows, query]);

    const selectedIndex = select?.selectedIndex ?? -1;
    const current = query.trim() === '' ? matches.findIndex((row) => row.index === selectedIndex) : -1;
    const startingRow = current >= 0 ? current : matches.findIndex((row) => !row.disabled);
    const active = moved !== null && moved < matches.length ? moved : startingRow;
    // The highlighted row is always drawn, however far down a long list it is.
    const shown = Math.max(limit, active + 20);

    useEffect(() => {
        if (!visible || active < 0) return;
        listRef.current?.querySelector(`[data-row="${active}"]`)?.scrollIntoView({ block: 'nearest' });
    }, [visible, active]);

    if (!select || !box) return null;

    const selectedLabel = select.selectedIndex >= 0 ? (select.options[select.selectedIndex]?.label ?? '').trim() : '';
    const fieldLabel = select.getAttribute('aria-label') ?? select.labels?.[0]?.textContent?.trim() ?? undefined;
    const optionId = (index: number) => `${listId}-option-${index}`;

    function pick(row: Row) {
        const el = select;
        if (row.disabled || !el) return;
        close(true);
        if (el.selectedIndex === row.index) return;
        el.selectedIndex = row.index;
        // What a choice in the browser's own list fires; React's onChange listens for it.
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function move(step: 1 | -1) {
        let next = active;
        do { next += step; } while (matches[next]?.disabled);
        if (next >= 0 && next < matches.length) setMoved(next);
    }

    function onKeyDown(event: KeyboardEvent<HTMLInputElement>) {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            move(1);
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            move(-1);
        } else if (event.key === 'Enter') {
            // Never submit the surrounding form from the search box.
            event.preventDefault();
            if (active >= 0 && matches[active]) pick(matches[active]);
        } else if (event.key === 'Escape') {
            // Closes the list only, not the dialog the select sits in.
            event.preventDefault();
            event.stopPropagation();
            close(true);
        } else if (event.key === 'Tab') {
            // Focus goes back to the select first, so Tab moves on from its place in the page.
            close(true);
        }
    }

    return createPortal(
        <div
            // Pages that close a panel on an outside click must not take a click here for one.
            onMouseDown={(event) => event.stopPropagation()}
            onPointerDown={(event) => event.stopPropagation()}
            onClick={(event) => event.stopPropagation()}
        >
            <div className="fixed z-1000" style={{ left: box.left, top: box.top, width: box.width, height: box.height }}>
                <input
                    ref={inputRef}
                    type="text"
                    role="combobox"
                    aria-label={fieldLabel}
                    aria-expanded="true"
                    aria-controls={listId}
                    aria-autocomplete="list"
                    aria-activedescendant={active >= 0 ? optionId(active) : undefined}
                    autoComplete="off"
                    spellCheck={false}
                    className={cx(inputClassName, 'block w-full truncate pr-9')}
                    style={{ height: box.height, fontSize: box.fontSize, borderRadius: box.radius }}
                    placeholder={selectedLabel || t('common.search')}
                    value={query}
                    onChange={(event) => { setQuery(event.target.value); setMoved(null); setLimit(PAGE); }}
                    onKeyDown={onKeyDown}
                    onBlur={() => close(false)}
                />
                <svg
                    aria-hidden="true"
                    viewBox="0 0 20 20"
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="1.5"
                    className="pointer-events-none absolute right-3 top-1/2 size-4 -translate-y-1/2 text-(--app-muted-foreground)"
                >
                    <path strokeLinecap="round" strokeLinejoin="round" d="m14.5 14.5 3 3M16 9.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" />
                </svg>
            </div>
            <ul
                ref={listRef}
                id={listId}
                role="listbox"
                aria-label={fieldLabel}
                className="fixed z-1000 overflow-auto rounded-lg border border-(--app-border) bg-(--app-surface) py-1 text-sm text-(--app-foreground) shadow-lg"
                style={box.list}
                // Keeps focus in the search box while the list is clicked or scrolled.
                onMouseDown={(event) => event.preventDefault()}
                onScroll={(event) => {
                    const list = event.currentTarget;
                    if (shown < matches.length && list.scrollTop + list.clientHeight > list.scrollHeight - 96) setLimit(shown + PAGE);
                }}
            >
                {matches.slice(0, shown).map((row, position) => (
                    <li key={row.index} role="presentation">
                        {row.group !== '' && row.group !== (matches[position - 1]?.group ?? '') && (
                            <div className="px-3 pb-1 pt-2 text-xs font-semibold text-(--app-muted-foreground)">{row.group}</div>
                        )}
                        <div
                            id={optionId(position)}
                            role="option"
                            data-row={position}
                            aria-selected={row.index === selectedIndex}
                            aria-disabled={row.disabled || undefined}
                            className={cx(
                                'px-3 py-1.5',
                                row.group !== '' && 'pl-5',
                                row.disabled ? 'cursor-not-allowed text-(--app-muted-foreground)' : 'cursor-pointer',
                                position === active && 'bg-(--app-surface-muted)',
                                row.index === selectedIndex && 'font-medium',
                            )}
                            // Movement, not entry: a list scrolling under a still
                            // pointer must not steal the keyboard highlight.
                            onMouseMove={() => { if (position !== active && !row.disabled) setMoved(position); }}
                            onClick={() => pick(row)}
                        >
                            {row.label || ' '}
                        </div>
                    </li>
                ))}
                {matches.length === 0 && (
                    <li className="px-3 py-1.5 text-(--app-muted-foreground)" aria-live="polite">
                        {t('common.noResults')}
                    </li>
                )}
            </ul>
        </div>,
        document.body,
    );
}
