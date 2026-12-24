import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { centsToInput, chf } from '@/lib/format';
import { type SharedData, type YearRef } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Calculator, Plus } from 'lucide-react';
import { useState } from 'react';

interface Amount {
    id: string;
    amount_cents: number | null;
    share: number | null;
    allocated_cents: number | null;
    calculated: string[];
    lock_version: number;
    values: { year: number; type: 'budget' | 'actual'; amount_cents: number }[];
}

interface Position {
    id: string;
    position: number;
    label: string | null;
    remark: string | null;
    detail: string | null;
    quantity: number | null;
    unit_cost_cents: number | null;
    factor: number | null;
    annual_cents: number | null;
    calculated: string[];
    lock_version: number;
    amounts: Record<string, Amount>;
}

interface Props {
    budget: YearRef;
    account: { id: string; code: string; name: string };
    cost_centers: { id: string; code: string; name: string; short_name: string }[];
    positions: Position[];
}

export default function BudgetAccount({ budget, account, cost_centers, positions }: Props) {
    const { auth } = usePage<SharedData>().props;
    const canWrite = auth.can.write;
    const totals = cost_centers.map((c) => positions.reduce((s, p) => s + (p.amounts[c.id]?.amount_cents ?? 0), 0));
    const prevTotals = cost_centers.map((c) => positions.reduce((s, p) => s + (p.amounts[c.id]?.values.find((v) => v.year === budget.year - 1 && v.type === 'budget')?.amount_cents ?? 0), 0));

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Übersicht', href: '/' },
                { title: budget.title, href: `/budget/${budget.id}` },
                { title: account.code, href: '#' },
            ]}
        >
            <Head title={`${account.code} ${account.name}`} />
            <div>
                <div className="text-muted-foreground font-mono text-sm">xx30.{account.code}</div>
                <h1 className="text-2xl font-semibold">{account.name}</h1>
            </div>
            <Card>
                <CardContent className="overflow-x-auto pt-6">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="text-muted-foreground border-b text-left text-xs">
                                <th className="py-2 pr-2 font-medium">#</th>
                                <th className="py-2 pr-2 font-medium">Bezeichnung / Bemerkung</th>
                                <th className="py-2 pr-2 text-right font-medium">Menge</th>
                                <th className="py-2 pr-2 text-right font-medium">Kosten</th>
                                <th className="py-2 pr-2 text-right font-medium">Faktor</th>
                                <th className="py-2 pr-2 text-right font-medium">Jahreskosten</th>
                                {cost_centers.map((c) => (
                                    <th key={c.id} className="py-2 pr-2 text-right font-medium">
                                        {c.short_name} <span className="font-normal">(Anteil · Budget {budget.year})</span>
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {positions.map((p) => (
                                <PositionRow key={p.id} position={p} centers={cost_centers} canWrite={canWrite} year={budget.year} />
                            ))}
                        </tbody>
                        <tfoot>
                            <tr className="border-t-2 font-semibold">
                                <td colSpan={6} className="py-2">
                                    Total
                                </td>
                                {totals.map((t, i) => (
                                    <td key={i} className="py-2 pr-2 text-right tabular-nums">
                                        {chf(t)}
                                        <div className="text-muted-foreground text-xs font-normal">
                                            {budget.year - 1}: {chf(prevTotals[i])}
                                        </div>
                                    </td>
                                ))}
                            </tr>
                        </tfoot>
                    </table>
                </CardContent>
            </Card>
            {canWrite && <AddPosition budget={budget} account={account} />}
            <p className="text-muted-foreground flex items-center gap-1 text-xs">
                <Calculator className="size-3" /> Grau hinterlegte Felder sind in der Excel-Vorlage Formeln und werden dort berechnet. Abweichungen zwischen Budget und Anteil der Jahreskosten sind orange markiert.
            </p>
        </AppLayout>
    );
}

function PositionRow({ position: p, centers, canWrite, year }: { position: Position; centers: Props['cost_centers']; canWrite: boolean; year: number }) {
    const save = (data: Record<string, unknown>) => router.patch(`/budget/positionen/${p.id}`, { ...data, lock_version: p.lock_version }, { preserveScroll: true, preserveState: true });
    return (
        <tr className="border-b align-top">
            <td className="text-muted-foreground py-1.5 pr-2 tabular-nums">{p.position}</td>
            <td className="min-w-56 py-1.5 pr-2">
                <Cell value={p.label ?? ''} disabled={!canWrite} onSave={(v) => save({ label: v })} placeholder="–" />
                {(p.remark || canWrite) && <Cell value={p.remark ?? ''} disabled={!canWrite} onSave={(v) => save({ remark: v })} placeholder="Bemerkung" small />}
            </td>
            <td className="w-20 py-1.5 pr-2">
                <Cell value={p.quantity?.toString() ?? ''} disabled={!canWrite || p.calculated.includes('quantity')} onSave={(v) => save({ quantity: v === '' ? null : Number(v) })} align="right" />
            </td>
            <td className="w-28 py-1.5 pr-2">
                <Cell value={centsToInput(p.unit_cost_cents)} disabled={!canWrite || p.calculated.includes('unit_cost')} onSave={(v) => save({ unit_cost: v })} align="right" />
            </td>
            <td className="w-20 py-1.5 pr-2">
                <Cell value={p.factor?.toString() ?? ''} disabled={!canWrite || p.calculated.includes('factor')} onSave={(v) => save({ factor: v === '' ? null : Number(v) })} align="right" />
            </td>
            <td className="py-1.5 pr-2 text-right tabular-nums">{chf(p.annual_cents)}</td>
            {centers.map((c) => {
                const a = p.amounts[c.id];
                if (!a) return <td key={c.id} />;
                const off = a.allocated_cents !== null && a.amount_cents !== null && Math.abs(a.allocated_cents - a.amount_cents) > 100;
                const prev = a.values.find((v) => v.year === year - 1 && v.type === 'budget');
                const saveAmount = (data: Record<string, unknown>) => router.patch(`/budget/betraege/${a.id}`, { ...data, lock_version: a.lock_version }, { preserveScroll: true, preserveState: true });
                return (
                    <td key={c.id} className="w-40 py-1.5 pr-2">
                        <div className="flex gap-1">
                            <Cell value={a.share === null ? '' : String(a.share)} disabled={!canWrite || a.calculated.includes('share')} onSave={(v) => saveAmount({ share: v === '' ? null : Number(v) })} align="right" width="w-16" title="Anteil (0–1)" />
                            <Cell value={centsToInput(a.amount_cents)} disabled={!canWrite || a.calculated.includes('amount')} onSave={(v) => saveAmount({ amount: v })} align="right" warn={off} title={a.allocated_cents !== null ? `Anteil der Jahreskosten: ${chf(a.allocated_cents)}` : undefined} />
                        </div>
                        {prev && <div className="text-muted-foreground text-right text-xs">Vorjahr {chf(prev.amount_cents)}</div>}
                    </td>
                );
            })}
        </tr>
    );
}

function Cell({ value, onSave, disabled, placeholder, align, small, warn, width, title }: { value: string; onSave: (v: string) => void; disabled?: boolean; placeholder?: string; align?: 'right'; small?: boolean; warn?: boolean; width?: string; title?: string }) {
    const [draft, setDraft] = useState(value);
    const [focused, setFocused] = useState(false);
    const shown = focused ? draft : value;
    return (
        <Input
            value={shown}
            title={title}
            disabled={disabled}
            placeholder={placeholder}
            onFocus={() => {
                setDraft(value);
                setFocused(true);
            }}
            onChange={(e) => setDraft(e.target.value)}
            onBlur={() => {
                setFocused(false);
                if (draft !== value) onSave(draft);
            }}
            onKeyDown={(e) => e.key === 'Enter' && (e.target as HTMLInputElement).blur()}
            className={`h-7 px-1.5 ${width ?? 'w-full'} ${align === 'right' ? 'text-right tabular-nums' : ''} ${small ? 'text-muted-foreground mt-1 text-xs' : ''} ${disabled ? 'bg-muted/60' : ''} ${warn ? 'border-amber-500 bg-amber-50 dark:bg-amber-950' : ''}`}
        />
    );
}

function AddPosition({ budget, account }: { budget: YearRef; account: { id: string } }) {
    const { data, setData, post, processing, reset } = useForm({ label: '' });
    return (
        <form
            className="flex max-w-xl gap-2"
            onSubmit={(e) => {
                e.preventDefault();
                post(`/budget/${budget.id}/konten/${account.id}/positionen`, { preserveScroll: true, onSuccess: () => reset() });
            }}
        >
            <Input placeholder="Neue Position, z. B. «Ersatz Beamer»" value={data.label} onChange={(e) => setData('label', e.target.value)} required />
            <Button disabled={processing}>
                <Plus className="size-4" /> Position
            </Button>
        </form>
    );
}
