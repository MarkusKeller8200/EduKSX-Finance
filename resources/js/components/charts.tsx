import { BarChart, LineChart } from '@eduksx/ui';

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

const MONTHS = ['Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez'];

const francs = (cents: number) => Math.round(cents / 100);

interface AmountBarsProps {
    title: string;
    valueLabel: string;
    secondaryLabel?: string;
    data: { label: string; cents: number; secondary_cents?: number }[];
}

/** Balken in Franken mit Vergleichswert, Bezeichnung über dem Balken */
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
            labelPosition="top"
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

/** Ausgaben durch das Jahr mit Vorjahr und Kredit; kommende Monate bleiben leer */
export function SpendingChart({ year, trend, creditCents }: { year: number; trend: Trend; creditCents: number }) {
    const values = (cents: (number | null)[]) => cents.map((c) => (c === null ? null : francs(c)));
    return (
        <LineChart
            title="Ausgaben, aufsummiert nach Rechnungsdatum"
            unit="CHF"
            labels={MONTHS}
            series={[
                { label: String(year), values: values(trend.actual) },
                ...(trend.previous ? [{ label: String(year - 1), values: values(trend.previous) }] : []),
                { label: `Kredit ${year}`, values: MONTHS.map(() => francs(creditCents)) },
            ]}
        />
    );
}
