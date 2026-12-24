import { chf, percent } from '@/lib/format';
import { type CreditState } from '@/types';
import { Badge, type BadgeVariant, cn, Metric } from '@eduksx/ui';
import type { ReactNode } from 'react';

/** Betrag in Schweizer Schreibweise; negative Beträge zusätzlich rot (das Minuszeichen trägt die Aussage). */
export function Amount({ cents, currency = false, className }: { cents: number | null | undefined; currency?: boolean; className?: string }) {
    return (
        <span className={cn('whitespace-nowrap tabular-nums', (cents ?? 0) < 0 && 'text-destructive-foreground', className)}>
            {chf(cents, currency)}
        </span>
    );
}

const STATE_VARIANT: Record<CreditState, BadgeVariant> = {
    ok: 'success',
    warning: 'warning',
    over: 'destructive',
    unfunded: 'destructive',
    income: 'outline',
};

/** Stand des Kredits: immer Text, die Farbe ist nur Zusatz */
export function StateBadge({ state, label }: { state: CreditState; label: string }) {
    return <Badge variant={STATE_VARIANT[state]}>{label}</Badge>;
}

/** Ausschöpfung als Balken mit Prozentwert */
export function UsageBar({ usage, state }: { usage: number | null | undefined; state?: CreditState }) {
    const tone = state === 'over' || state === 'unfunded' || (usage ?? 0) > 1 ? 'bg-destructive' : state === 'warning' ? 'bg-warning' : 'bg-success';
    return (
        <div className="flex items-center gap-2">
            <div className="bg-muted h-2 min-w-16 flex-1 overflow-hidden rounded-full" aria-hidden="true">
                <div className={cn('h-full rounded-full', tone)} style={{ width: `${Math.min(100, Math.max(0, (usage ?? 0) * 100))}%` }} />
            </div>
            <span className="text-muted-foreground w-14 text-right text-xs tabular-nums">{percent(usage)}</span>
        </div>
    );
}

export function Metrics({ items }: { items: { label: ReactNode; value: ReactNode }[] }) {
    return (
        <div className="grid grid-cols-1 gap-3 min-[480px]:grid-cols-2 lg:grid-cols-4">
            {items.map((item, i) => (
                <Metric key={i} label={item.label} value={item.value} />
            ))}
        </div>
    );
}

/** Angaben als Liste von Bezeichnung und Wert */
export function Facts({ items }: { items: [ReactNode, ReactNode][] }) {
    return (
        <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
            {items.map(([label, value], i) => (
                <div key={i} className="contents">
                    <dt className="text-muted-foreground">{label}</dt>
                    <dd className="text-right">{value}</dd>
                </div>
            ))}
        </dl>
    );
}
