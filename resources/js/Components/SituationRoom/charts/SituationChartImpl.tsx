// The Situation Room chart bodies. The only module of the room that imports the
// chart library; loaded after first paint (see ./SituationChart.tsx).
import { useId } from 'react';
import { Area, AreaChart, Bar, BarChart, CartesianGrid, Cell, Label, Legend, Line, LineChart, Pie, PieChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import type { SrChartImplProps } from './types';

const tooltipStyle = {
    contentStyle: { background: 'var(--app-surface)', borderColor: 'var(--app-border)', color: 'var(--app-foreground)', borderRadius: 8 },
    labelStyle: { color: 'var(--app-foreground)' },
    itemStyle: { color: 'var(--app-foreground)' },
};

/** Height that fits every row of a horizontal chart without squeezing labels. */
function chartHeight(type: SrChartImplProps['type'], rows: number): number {
    const base = 260;
    if (type === 'hbar' || type === 'stacked') return Math.max(base * 0.75, rows * 32 + 48);
    return base;
}

/** Full names stay in the tooltip; the axis keeps every row to the two lines it has room for. */
function axisLabel(label: string, scale: number): string {
    const limit = (/[ሀ-፿]/.test(label) ? 22 : 40) * scale;
    return label.length > limit ? `${label.slice(0, limit - 1).trimEnd()}…` : label;
}

export default function SituationChartImpl({ type, rows, series, unit, suppressedLabel, colors, wall = false, dense = false, palette }: SrChartImplProps) {
    const fontSize = dense ? 12 : wall ? 16 : 12;
    const gradientId = useId();
    // A wall chart fills the space its screen or slot leaves it.
    const height = wall || dense ? '100%' : chartHeight(type, rows.length);
    const axisWidth = dense ? 34 : wall ? 56 : 40;
    const tick = { fontSize, fill: colors.axisText };
    const format = (value: unknown) => (value === null || value === undefined ? suppressedLabel : `${Number(value).toLocaleString()}${unit && unit !== 'days' ? ` ${unit}` : ''}`);
    const seriesName = (key: unknown) => series.find((s) => s.key === key)?.label ?? String(key);
    const swatches = palette === 'diverging' ? colors.diverging : colors.series;
    const color = (index: number) => swatches[index % swatches.length];

    if (type === 'donut') {
        const data = rows.map((row) => ({ name: row.label, value: Number(row[series[0]?.key ?? ''] ?? 0) })).filter((d) => d.value > 0);
        return (
            <ResponsiveContainer width="100%" height={height}>
                <PieChart>
                    <Pie data={data} dataKey="value" nameKey="name" innerRadius={dense ? '58%' : '55%'} outerRadius={dense ? '92%' : '80%'} paddingAngle={dense ? 3 : 1} cornerRadius={dense ? 4 : 0} stroke={dense ? 'none' : undefined} isAnimationActive={false}>
                        {data.map((d, index) => <Cell key={d.name} fill={color(index)} />)}
                        {dense && <Label value={data.reduce((sum, d) => sum + d.value, 0).toLocaleString()} position="center" fill="var(--app-foreground)" fontSize={24} fontWeight={800} />}
                    </Pie>
                    <Tooltip {...tooltipStyle} formatter={(value) => format(value)} />
                    {dense
                        ? <Legend layout="vertical" align="right" verticalAlign="middle" iconSize={9} wrapperStyle={{ fontSize, color: colors.axisText, maxWidth: '50%', lineHeight: 1.5 }} />
                        : <Legend wrapperStyle={{ fontSize, color: colors.axisText }} />}
                </PieChart>
            </ResponsiveContainer>
        );
    }

    if (type === 'line' && dense) {
        return (
            <ResponsiveContainer width="100%" height={height}>
                <AreaChart data={rows} margin={{ top: 8, right: 12, bottom: 0, left: 0 }}>
                    <defs>
                        {series.map((s, index) => (
                            <linearGradient key={s.key} id={`${gradientId}-${index}`} x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stopColor={color(index)} stopOpacity={0.45} />
                                <stop offset="100%" stopColor={color(index)} stopOpacity={0} />
                            </linearGradient>
                        ))}
                    </defs>
                    <CartesianGrid strokeDasharray="3 3" stroke={colors.grid} vertical={false} />
                    <XAxis dataKey="label" tick={tick} minTickGap={24} axisLine={false} tickLine={false} />
                    <YAxis allowDecimals={false} tick={tick} width={axisWidth} axisLine={false} tickLine={false} />
                    <Tooltip {...tooltipStyle} formatter={(value, name) => [format(value), seriesName(name)]} />
                    {series.length > 1 && <Legend formatter={seriesName} iconType="circle" iconSize={8} wrapperStyle={{ fontSize, color: colors.axisText }} />}
                    {series.map((s, index) => (
                        <Area key={s.key} type="monotone" dataKey={s.key} stroke={color(index)} strokeWidth={2.5} fill={`url(#${gradientId}-${index})`} dot={false} isAnimationActive={false} />
                    ))}
                </AreaChart>
            </ResponsiveContainer>
        );
    }

    if (type === 'line') {
        return (
            <ResponsiveContainer width="100%" height={height}>
                <LineChart data={rows} margin={{ top: 8, right: 12, bottom: dense ? 0 : 4, left: 0 }}>
                    <CartesianGrid strokeDasharray="3 3" stroke={colors.grid} vertical={false} />
                    <XAxis dataKey="label" tick={tick} minTickGap={16} />
                    <YAxis allowDecimals={false} tick={tick} width={axisWidth} />
                    <Tooltip {...tooltipStyle} formatter={(value, name) => [format(value), seriesName(name)]} />
                    {series.length > 1 && <Legend formatter={seriesName} wrapperStyle={{ fontSize, color: colors.axisText }} />}
                    {series.map((s, index) => (
                        <Line key={s.key} type="monotone" dataKey={s.key} stroke={color(index)} strokeWidth={wall ? 3 : 2} dot={false} isAnimationActive={false} />
                    ))}
                </LineChart>
            </ResponsiveContainer>
        );
    }

    const horizontal = type === 'hbar' || type === 'stacked';
    const stacked = type === 'stacked';

    return (
        <ResponsiveContainer width="100%" height={height}>
            <BarChart data={rows} layout={horizontal ? 'vertical' : 'horizontal'} margin={{ top: 8, right: 16, bottom: 4, left: 0 }}>
                <CartesianGrid strokeDasharray="3 3" stroke={colors.grid} horizontal={!horizontal} vertical={horizontal} />
                {horizontal ? (
                    <>
                        <XAxis type="number" allowDecimals={false} tick={tick} />
                        <YAxis type="category" dataKey="label" tick={tick} width={dense ? 124 : wall ? 220 : 150} interval={0} tickFormatter={(label: string) => axisLabel(label, dense ? 0.8 : wall ? 1.5 : 1)} />
                    </>
                ) : (
                    <>
                        <XAxis dataKey="label" tick={tick} interval={0} angle={rows.length > 6 ? -30 : 0} textAnchor={rows.length > 6 ? 'end' : 'middle'} height={rows.length > 6 ? (dense ? 48 : 64) : (dense ? 22 : 30)} />
                        <YAxis allowDecimals={false} tick={tick} width={axisWidth} />
                    </>
                )}
                <Tooltip {...tooltipStyle} formatter={(value, name) => [format(value), seriesName(name)]} />
                {series.length > 1 && <Legend formatter={seriesName} iconType={dense ? 'circle' : undefined} iconSize={dense ? 8 : undefined} wrapperStyle={{ fontSize, color: colors.axisText }} />}
                {series.map((s, index) => (
                    <Bar key={s.key} dataKey={s.key} stackId={stacked ? 'all' : undefined} fill={color(index)} maxBarSize={dense ? 22 : wall ? 48 : 32} radius={stacked ? 0 : (horizontal ? [0, dense ? 5 : 2, dense ? 5 : 2, 0] : [dense ? 5 : 2, dense ? 5 : 2, 0, 0])} isAnimationActive={false}>
                        {series.length === 1 && !horizontal && rows.map((row, i) => <Cell key={row.label} fill={color(i)} />)}
                    </Bar>
                ))}
            </BarChart>
        </ResponsiveContainer>
    );
}
