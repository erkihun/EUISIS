import { useMemo, useState } from 'react';
import { ChevronDown, ChevronRight } from '@/Components/Icons';
import { buttonClassName } from '@/Components/ui';
import { useLocale } from '@/hooks/useLocale';

type TreeNode = {
    id?: string;
    organization_id?: string;
    code: string;
    name_en: string;
    name_am?: string | null;
    children: TreeNode[];
};

const INDENT_PX = 28;
const GUIDE_X_OFFSET = 10;
const ROW_GUTTER_PX = 28;

function childrenOf(node: TreeNode): TreeNode[] {
    return Array.isArray(node.children) ? node.children : [];
}

/** A node's place in the tree; the same institution can sit under more than one parent. */
function nodeKey(node: TreeNode, parentKey: string, index: number): string {
    return `${parentKey}/${node.organization_id ?? node.id ?? `${node.code}-${index}`}`;
}

function collectExpandable(nodes: TreeNode[], parentKey: string, into: string[]): string[] {
    nodes.forEach((node, index) => {
        const children = childrenOf(node);
        if (children.length > 0) {
            const key = nodeKey(node, parentKey, index);
            into.push(key);
            collectExpandable(children, key, into);
        }
    });

    return into;
}

function PreviewNode({
    node,
    path,
    depth,
    isLast,
    locale,
    expanded,
    onToggle,
    labels,
}: {
    node: TreeNode;
    path: string;
    depth: number;
    isLast: boolean;
    locale: 'en' | 'am';
    expanded: Set<string>;
    onToggle: (key: string) => void;
    labels: { expand: string; collapse: string };
}) {
    const children = childrenOf(node);
    const hasChildren = children.length > 0;
    const isOpen = hasChildren && expanded.has(path);
    const guideLeft = depth * INDENT_PX + GUIDE_X_OFFSET;
    const rowMarginLeft = depth > 0 ? guideLeft + ROW_GUTTER_PX : 0;
    const name = locale === 'am' && node.name_am ? node.name_am : node.name_en;

    return (
        <div className="relative">
            {depth > 0 && (
                <>
                    {/* Vertical bar */}
                    <span
                        aria-hidden="true"
                        className="pointer-events-none absolute top-0 z-10 w-px bg-gray-300 dark:bg-slate-600"
                        style={{
                            left: `${guideLeft}px`,
                            ...(isLast ? { height: '1.125rem' } : { bottom: 0 }),
                        }}
                    />
                    {/* Horizontal arm */}
                    <span
                        aria-hidden="true"
                        className="pointer-events-none absolute z-10 h-px bg-gray-300 dark:bg-slate-600"
                        style={{
                            left: `${guideLeft}px`,
                            top: '1.125rem',
                            width: `${ROW_GUTTER_PX}px`,
                        }}
                    />
                </>
            )}

            <div
                className="relative z-20 flex min-h-9 items-center gap-2 rounded-lg px-2.5 py-1.5"
                style={{ marginLeft: `${rowMarginLeft}px` }}
            >
                {hasChildren ? (
                    <button
                        type="button"
                        onClick={() => onToggle(path)}
                        aria-expanded={isOpen}
                        aria-label={`${isOpen ? labels.collapse : labels.expand}: ${name}`}
                        className="flex h-6 w-6 shrink-0 items-center justify-center rounded-md text-(--app-muted-foreground) hover:bg-(--app-surface-muted) focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-(--app-ring)"
                    >
                        {isOpen ? <ChevronDown className="h-4 w-4" aria-hidden="true" /> : <ChevronRight className="h-4 w-4 rtl:rotate-180" aria-hidden="true" />}
                    </button>
                ) : (
                    <span className="flex h-6 w-6 shrink-0 items-center justify-center">
                        <span className="block h-1.5 w-1.5 rounded-full bg-gray-300 dark:bg-slate-600" />
                    </span>
                )}
                <span className="min-w-0 flex-1 truncate text-sm text-(--app-foreground)">
                    {name}
                </span>
                <span className="shrink-0 rounded-sm bg-(--app-surface-muted) px-1.5 py-0.5 font-mono text-[11px] text-(--app-muted-foreground)">
                    {node.code}
                </span>
                {hasChildren && !isOpen && (
                    <span className="shrink-0 rounded-full bg-(--app-surface-muted) px-2 py-0.5 text-[11px] font-medium tabular-nums text-(--app-muted-foreground)">
                        {children.length}
                    </span>
                )}
            </div>

            {isOpen && (
                <div className="relative">
                    {children.map((child, index) => (
                        <PreviewNode
                            key={nodeKey(child, path, index)}
                            node={child}
                            path={nodeKey(child, path, index)}
                            depth={depth + 1}
                            isLast={index === children.length - 1}
                            locale={locale}
                            expanded={expanded}
                            onToggle={onToggle}
                            labels={labels}
                        />
                    ))}
                </div>
            )}
        </div>
    );
}

export default function HierarchyTreePreview({
    nodes,
    emptyMessage,
}: {
    nodes: TreeNode[];
    emptyMessage: string;
}) {
    const { locale, t } = useLocale();
    const roots = useMemo(() => (Array.isArray(nodes) ? nodes : []), [nodes]);
    const expandable = useMemo(() => collectExpandable(roots, '', []), [roots]);
    // Opens with the top level only, so a large structure fits on the screen.
    const [expanded, setExpanded] = useState<Set<string>>(
        () => new Set(roots.flatMap((node, index) => (childrenOf(node).length > 0 ? [nodeKey(node, '', index)] : []))),
    );

    if (roots.length === 0) {
        return <p className="text-sm text-(--app-muted-foreground)">{emptyMessage}</p>;
    }

    function toggle(key: string) {
        setExpanded((current) => {
            const next = new Set(current);
            if (!next.delete(key)) next.add(key);

            return next;
        });
    }

    const labels = { expand: t('hierarchyVersions.expand'), collapse: t('hierarchyVersions.collapse') };

    return (
        <div>
            {expandable.length > 0 && (
                <div className="mb-3 flex flex-wrap gap-2">
                    <button type="button" onClick={() => setExpanded(new Set(expandable))} className={buttonClassName({ variant: 'outline', size: 'sm' })}>
                        {t('hierarchyVersions.expandAll')}
                    </button>
                    <button type="button" onClick={() => setExpanded(new Set())} className={buttonClassName({ variant: 'outline', size: 'sm' })}>
                        {t('hierarchyVersions.collapseAll')}
                    </button>
                </div>
            )}
            <div className="space-y-0.5">
                {roots.map((node, index) => (
                    <PreviewNode
                        key={nodeKey(node, '', index)}
                        node={node}
                        path={nodeKey(node, '', index)}
                        depth={0}
                        isLast={index === roots.length - 1}
                        locale={locale}
                        expanded={expanded}
                        onToggle={toggle}
                        labels={labels}
                    />
                ))}
            </div>
        </div>
    );
}
