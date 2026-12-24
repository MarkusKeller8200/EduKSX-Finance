import { chf } from '@/lib/format';
import { BarChart, Button, CHART_COLORS, Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@eduksx/ui';
import { useEffect, useRef, useState } from 'react';

/** Kredit und belegter Betrag (Ausgaben und offene Verpflichtungen), siehe DashboardService */
export interface CreditUsage {
    label: string;
    credit_cents: number;
    used_cents: number;
}

/** Aufsummierte Ausgaben je Monat; null = Monat kommt noch */
export interface Trend {
    actual: (number | null)[];
    previous: (number | null)[] | null;
    undated_cents: number;
    previous_undated_cents: number;
}

const MONTHS = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

const francs = (cents: number) => Math.round(cents / 100);

/** Runde Schrittweite (1, 2, 2.5 oder 5 × 10ⁿ) für höchstens fünf Abschnitte */
function tickStep(range: number): number {
    const raw = Math.max(range, 1) / 5;
    const power = 10 ** Math.floor(Math.log10(raw));
    return ([1, 2, 2.5, 5].find((f) => f * power >= raw) ?? 10) * power;
}

interface AmountBarsProps {
    title: string;
    valueLabel: string;
    secondaryLabel?: string;
    data: { label: string; cents: number; secondary_cents?: number }[];
}

/**
 * Balken in Franken mit Vergleichswert. Die Bezeichnung steht über dem Balken, die Spalte der Werte ist
 * fest: So bleiben lange Namen lesbar und die Balken untereinander vergleichbar.
 */
export function AmountBars({ title, valueLabel, secondaryLabel, data }: AmountBarsProps) {
    return (
        <BarChart
            title={title}
            unit="CHF"
            valueLabel={valueLabel}
            secondaryLabel={secondaryLabel}
            data={data.map((d) => ({
                label: d.label,
                value: francs(d.cents),
                ...(d.secondary_cents === undefined ? {} : { secondary: francs(d.secondary_cents) }),
            }))}
            className="[&_li]:grid-cols-[1fr_11.5rem] [&_li>span:first-child]:col-span-2"
        />
    );
}

/** Balken «belegt / Kredit» der Fachstelle */
export function CreditBars({ title, data }: { title: string; data: CreditUsage[] }) {
    return (
        <AmountBars
            title={title}
            valueLabel="Belegt"
            secondaryLabel="Kredit"
            data={data.map((d) => ({ label: d.label, cents: d.used_cents, secondary_cents: d.credit_cents }))}
        />
    );
}

/**
 * Ausgaben durch das Jahr mit Vorjahr und Kredit als Linie. Eigener Baustein, weil `LineChart` aus @eduksx/ui 0.13 grosse
 * Beträge an der Achse abschneidet und kommende Monate als 0 zeigt. Aufbau und Farben wie dort: Titel, «Als Tabelle»,
 * Reihen in chart-1 und chart-2.
 */
export function SpendingChart({ year, trend, creditCents }: { year: number; trend: Trend; creditCents: number }) {
    const [asTable, setAsTable] = useState(false);
    return (
        <figure className="grid gap-3">
            <figcaption className="flex items-center justify-between gap-2">
                <span className="text-sm font-semibold">Ausgaben, aufsummiert nach Rechnungsdatum</span>
                <Button variant="ghost" size="sm" aria-pressed={asTable} onClick={() => setAsTable((t) => !t)}>
                    Als Tabelle
                </Button>
            </figcaption>
            {asTable ? <SpendingTable year={year} trend={trend} /> : <SpendingPlot year={year} trend={trend} creditCents={creditCents} />}
            {!asTable && <p className="sr-only">Die Werte stehen auch als Tabelle bereit («Als Tabelle»).</p>}
        </figure>
    );
}

function SpendingTable({ year, trend }: { year: number; trend: Trend }) {
    return (
        <Table scrollLabel="Ausgaben je Monat, aufsummiert">
            <TableHeader>
                <TableRow>
                    <TableHead>Bis Ende</TableHead>
                    <TableHead numeric>{year}</TableHead>
                    {trend.previous && <TableHead numeric>{year - 1}</TableHead>}
                </TableRow>
            </TableHeader>
            <TableBody>
                {MONTHS.map((month, i) => (
                    <TableRow key={month}>
                        <TableCell>{month}</TableCell>
                        <TableCell numeric>{chf(trend.actual[i]) || '–'}</TableCell>
                        {trend.previous && <TableCell numeric>{chf(trend.previous[i]) || '–'}</TableCell>}
                    </TableRow>
                ))}
            </TableBody>
        </Table>
    );
}

function SpendingPlot({ year, trend, creditCents }: { year: number; trend: Trend; creditCents: number }) {
    const box = useRef<HTMLDivElement>(null);
    const [width, setWidth] = useState(640);
    const [active, setActive] = useState<number | null>(null);
    useEffect(() => {
        if (!box.current) return;
        const observer = new ResizeObserver(([entry]) => entry && setWidth(Math.max(240, entry.contentRect.width)));
        observer.observe(box.current);
        return () => observer.disconnect();
    }, []);

    const series = [
        ...(trend.previous ? [{ label: String(year - 1), values: trend.previous, color: CHART_COLORS[1] }] : []),
        { label: String(year), values: trend.actual, color: CHART_COLORS[0] },
    ];
    const all = [0, creditCents, ...series.flatMap((s) => s.values.filter((v) => v !== null))];
    const step = tickStep(Math.max(...all) - Math.min(...all));
    const min = Math.floor(Math.min(...all) / step) * step;
    const max = Math.max(step, Math.ceil(Math.max(...all) / step) * step);
    const ticks = Array.from({ length: Math.round((max - min) / step) + 1 }, (_, i) => min + i * step);

    const height = 260;
    const pad = { top: 18, right: 12, bottom: 26, left: 68 };
    const slot = (width - pad.left - pad.right) / 12;
    const x = (i: number) => pad.left + slot * (i + 0.5);
    const y = (v: number) => pad.top + ((max - v) / (max - min)) * (height - pad.top - pad.bottom);
    const amount = (cents: number) => francs(cents).toLocaleString('de-CH');

    return (
        <>
            <div className="text-muted-foreground flex flex-wrap gap-4 text-xs" aria-hidden="true">
                {[...series].reverse().map((s) => (
                    <span key={s.label} className="flex items-center gap-1.5">
                        <span className="h-0.5 w-4" style={{ backgroundColor: s.color }} />
                        {s.label}
                    </span>
                ))}
                <span className="flex items-center gap-1.5">
                    <span className="border-muted-foreground w-4 border-t-2 border-dashed" />
                    Kredit {year}
                </span>
            </div>
            <div ref={box} className="relative" aria-hidden="true" onPointerLeave={() => setActive(null)}>
                <svg width={width} height={height} className="block max-w-full text-[11px]">
                    {ticks.map((t) => (
                        <g key={t}>
                            <line x1={pad.left} x2={width - pad.right} y1={y(t)} y2={y(t)} stroke="var(--color-border)" />
                            <text x={pad.left - 8} y={y(t) + 4} textAnchor="end" fill="var(--color-muted-foreground)">
                                {amount(t)}
                            </text>
                        </g>
                    ))}
                    {MONTHS.map((month, i) => (
                        <text key={month} x={x(i)} y={height - 6} textAnchor="middle" fill="var(--color-muted-foreground)">
                            {slot < 34 ? month[0] : month.substring(0, 3)}
                        </text>
                    ))}
                    <line
                        x1={pad.left}
                        x2={width - pad.right}
                        y1={y(creditCents)}
                        y2={y(creditCents)}
                        stroke="var(--color-muted-foreground)"
                        strokeWidth={2}
                        strokeDasharray="6 4"
                    />
                    {active !== null && (
                        <line x1={x(active)} x2={x(active)} y1={pad.top} y2={height - pad.bottom} stroke="var(--color-muted-foreground)" />
                    )}
                    {series.map((s) => (
                        <g key={s.label}>
                            <polyline
                                fill="none"
                                stroke={s.color}
                                strokeWidth={2}
                                strokeLinejoin="round"
                                points={s.values.flatMap((v, i) => (v === null ? [] : [`${x(i)},${y(v)}`])).join(' ')}
                            />
                            {s.values.map(
                                (v, i) =>
                                    v !== null && (
                                        <circle key={i} cx={x(i)} cy={y(v)} r={4} fill={s.color} stroke="var(--color-card)" strokeWidth={2} />
                                    ),
                            )}
                        </g>
                    ))}
                    {MONTHS.map((month, i) => (
                        <rect
                            key={month}
                            x={pad.left + slot * i}
                            y={0}
                            width={slot}
                            height={height}
                            fill="transparent"
                            onPointerEnter={() => setActive(i)}
                            onPointerDown={() => setActive(i)}
                        />
                    ))}
                </svg>
                {active !== null && (
                    <div
                        className="bg-popover text-popover-foreground pointer-events-none absolute top-0 rounded-md border px-3 py-2 text-xs shadow-md"
                        style={active < 6 ? { left: x(active) + 10 } : { right: width - x(active) + 10 }}
                    >
                        <div className="mb-1 font-medium">Bis Ende {MONTHS[active]}</div>
                        {[...series].reverse().map((s) => (
                            <div key={s.label} className="flex items-center gap-2 whitespace-nowrap tabular-nums">
                                <span className="size-2 rounded-full" style={{ backgroundColor: s.color }} />
                                {s.label}: {chf(s.values[active]) || 'noch offen'}
                            </div>
                        ))}
                        <div className="text-muted-foreground mt-1 whitespace-nowrap tabular-nums">Kredit: {chf(creditCents)}</div>
                    </div>
                )}
            </div>
        </>
    );
}
