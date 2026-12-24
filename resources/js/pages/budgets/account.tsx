import AppLayout from '@/layouts/app-layout';
import { centsToInput, chf } from '@/lib/format';
import { BUDGET_VARIANT, type BudgetInfo } from '@/pages/budgets/show';
import { type SharedData } from '@/types';
import {
    Alert,
    Badge,
    Button,
    Card,
    CardContent,
    Field,
    Input,
    PageHeader,
    Table,
    TableBody,
    TableCell,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { Plus } from '@eduksx/ui/lucide';
import { router, useForm, usePage } from '@inertiajs/react';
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
    budget: BudgetInfo;
    account: { id: string; code: string; name: string };
    cost_centers: { id: string; code: string; name: string; short_name: string }[];
    positions: Position[];
}

export default function BudgetAccount({ budget, account, cost_centers, positions }: Props) {
    const { auth, errors } = usePage<SharedData & { errors: Record<string, string> }>().props;
    const canWrite = auth.can.write && budget.status === 'draft';
    const total = (pick: (a: Amount) => number, center: string) =>
        positions.reduce((s, p) => s + (p.amounts[center] ? pick(p.amounts[center]) : 0), 0);
    const previous = (a: Amount) => a.values.find((v) => v.year === budget.year - 1 && v.type === 'budget')?.amount_cents ?? 0;

    return (
        <AppLayout
            title={`${account.code} ${account.name}`}
            current={`budget-${budget.id}`}
            breadcrumbs={[{ label: budget.title, href: `/budget/${budget.id}` }, { label: account.code }]}
        >
            <PageHeader
                title={`${account.code} ${account.name}`}
                description={
                    <span className="flex flex-wrap items-center gap-2">
                        {budget.title} <Badge variant={BUDGET_VARIANT[budget.status]}>{budget.status_label}</Badge>
                        {budget.status !== 'draft' && 'Beträge sind gesperrt.'}
                    </span>
                }
            />
            {Object.values(errors)[0] && (
                <Alert variant="destructive" title="Nicht gespeichert" announce>
                    {Object.values(errors)[0]}
                </Alert>
            )}
            <Card>
                <CardContent className="pt-5">
                    <Table scrollLabel="Positionen">
                        <TableHeader>
                            <TableRow>
                                <TableHead>Nr.</TableHead>
                                <TableHead>Bezeichnung und Bemerkung</TableHead>
                                <TableHead numeric>Menge</TableHead>
                                <TableHead numeric>Kosten</TableHead>
                                <TableHead numeric>Faktor</TableHead>
                                <TableHead numeric>Jahreskosten</TableHead>
                                {cost_centers.map((c) => (
                                    <TableHead key={c.id} numeric>
                                        {c.short_name}
                                        <div className="text-xs font-normal">Anteil und Budget</div>
                                    </TableHead>
                                ))}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {positions.map((p) => (
                                <PositionRow key={p.id} position={p} centers={cost_centers} canWrite={canWrite} year={budget.year} />
                            ))}
                        </TableBody>
                        <TableFooter>
                            <TableRow>
                                <TableCell colSpan={6}>Total</TableCell>
                                {cost_centers.map((c) => (
                                    <TableCell key={c.id} numeric>
                                        {chf(total((a) => a.amount_cents ?? 0, c.id))}
                                        <div className="text-muted-foreground text-xs font-normal">
                                            {budget.year - 1}: {chf(total(previous, c.id))}
                                        </div>
                                    </TableCell>
                                ))}
                            </TableRow>
                        </TableFooter>
                    </Table>
                </CardContent>
            </Card>
            {canWrite && <AddPosition budget={budget} account={account} />}
            <p className="text-muted-foreground text-sm">
                Gesperrte Felder sind in der Excel-Vorlage Formeln und werden dort berechnet. Weicht ein Budgetbetrag vom Anteil an den Jahreskosten
                ab, steht der berechnete Betrag darunter.
            </p>
        </AppLayout>
    );
}

/** Zahl aus der Eingabe; Komma und Tausendertrennzeichen sind erlaubt. Unlesbares prüft und meldet der Server. */
function number(value: string): number | string | null {
    if (value.trim() === '') return null;
    const parsed = Number(value.replace(/['’\s]/g, '').replace(',', '.'));
    return Number.isNaN(parsed) ? value : parsed;
}

function PositionRow({
    position: p,
    centers,
    canWrite,
    year,
}: {
    position: Position;
    centers: Props['cost_centers'];
    canWrite: boolean;
    year: number;
}) {
    const save = (data: Record<string, unknown>) =>
        router.patch(`/budget/positionen/${p.id}`, { ...data, lock_version: p.lock_version }, { preserveScroll: true, preserveState: true });
    return (
        <TableRow className="align-top">
            <TableCell className="text-muted-foreground tabular-nums">{p.position}</TableCell>
            <TableCell className="min-w-56">
                <Cell value={p.label ?? ''} disabled={!canWrite} onSave={(v) => save({ label: v })} label={`Bezeichnung, Position ${p.position}`} />
                {(p.remark || canWrite) && (
                    <Cell
                        value={p.remark ?? ''}
                        disabled={!canWrite}
                        onSave={(v) => save({ remark: v })}
                        label={`Bemerkung, Position ${p.position}`}
                        placeholder="Bemerkung"
                        small
                    />
                )}
            </TableCell>
            <TableCell className="min-w-20">
                <Cell
                    value={p.quantity?.toString() ?? ''}
                    disabled={!canWrite || p.calculated.includes('quantity')}
                    label={`Menge, Position ${p.position}`}
                    onSave={(v) => save({ quantity: number(v) })}
                    align="right"
                />
            </TableCell>
            <TableCell className="min-w-28">
                <Cell
                    value={centsToInput(p.unit_cost_cents)}
                    disabled={!canWrite || p.calculated.includes('unit_cost')}
                    label={`Kosten, Position ${p.position}`}
                    onSave={(v) => save({ unit_cost: v })}
                    align="right"
                />
            </TableCell>
            <TableCell className="min-w-20">
                <Cell
                    value={p.factor?.toString() ?? ''}
                    disabled={!canWrite || p.calculated.includes('factor')}
                    label={`Faktor, Position ${p.position}`}
                    onSave={(v) => save({ factor: number(v) })}
                    align="right"
                />
            </TableCell>
            <TableCell numeric>{chf(p.annual_cents)}</TableCell>
            {centers.map((c) => {
                const a = p.amounts[c.id];
                if (!a) return <TableCell key={c.id} />;
                const off = a.allocated_cents !== null && a.amount_cents !== null && Math.abs(a.allocated_cents - a.amount_cents) > 100;
                const prev = a.values.find((v) => v.year === year - 1 && v.type === 'budget');
                const saveAmount = (data: Record<string, unknown>) =>
                    router.patch(
                        `/budget/betraege/${a.id}`,
                        { ...data, lock_version: a.lock_version },
                        { preserveScroll: true, preserveState: true },
                    );
                return (
                    <TableCell key={c.id} className="min-w-48">
                        <div className="grid grid-cols-[2fr_3fr] gap-1">
                            <Cell
                                value={a.share === null ? '' : String(a.share)}
                                disabled={!canWrite || a.calculated.includes('share')}
                                onSave={(v) => saveAmount({ share: number(v) })}
                                align="right"
                                label={`Anteil ${c.short_name} (0 bis 1), Position ${p.position}`}
                            />
                            <Cell
                                value={centsToInput(a.amount_cents)}
                                disabled={!canWrite || a.calculated.includes('amount')}
                                onSave={(v) => saveAmount({ amount: v })}
                                align="right"
                                warn={off}
                                label={`Budget ${c.short_name}, Position ${p.position}`}
                            />
                        </div>
                        {off && <div className="text-warning mt-1 text-right text-xs">Berechnet {chf(a.allocated_cents)}</div>}
                        {prev && <div className="text-muted-foreground text-right text-xs">Vorjahr {chf(prev.amount_cents)}</div>}
                    </TableCell>
                );
            })}
        </TableRow>
    );
}

interface CellProps {
    value: string;
    onSave: (value: string) => void;
    label: string;
    disabled?: boolean;
    placeholder?: string;
    align?: 'right';
    small?: boolean;
    warn?: boolean;
}

/** Feld in der Tabelle: speichert beim Verlassen oder mit Enter, Esc verwirft */
function Cell({ value, onSave, label, disabled, placeholder, align, small, warn }: CellProps) {
    const [draft, setDraft] = useState<string | null>(null);
    return (
        <Input
            aria-label={label}
            value={draft ?? value}
            disabled={disabled}
            placeholder={placeholder}
            onFocus={() => setDraft(value)}
            onChange={(e) => setDraft(e.target.value)}
            onBlur={() => {
                if (draft !== null && draft !== value) onSave(draft);
                setDraft(null);
            }}
            onKeyDown={(e) => {
                if (e.key === 'Enter') e.currentTarget.blur();
                if (e.key === 'Escape') setDraft(value);
            }}
            className={`h-8 px-2 ${align === 'right' ? 'text-right tabular-nums' : ''} ${small ? 'mt-1 text-xs' : ''} ${warn ? 'border-warning' : ''}`}
        />
    );
}

function AddPosition({ budget, account }: { budget: BudgetInfo; account: { id: string } }) {
    const { data, setData, post, processing, reset, errors } = useForm({ label: '' });
    return (
        <form
            className="flex max-w-xl items-end gap-2"
            onSubmit={(e) => {
                e.preventDefault();
                post(`/budget/${budget.id}/konten/${account.id}/positionen`, { preserveScroll: true, onSuccess: () => reset() });
            }}
        >
            <Field label="Neue Position" error={errors.label} className="flex-1" required>
                <Input placeholder="z. B. Ersatz Beamer" value={data.label} onChange={(e) => setData('label', e.target.value)} />
            </Field>
            <Button type="submit" loading={processing} icon={<Plus />}>
                Hinzufügen
            </Button>
        </form>
    );
}
