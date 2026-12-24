import InputError from '@/components/input-error';
import { UsageBar } from '@/components/usage-bar';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { centsToInput, chf, date } from '@/lib/format';
import { type Invoice, type SharedData, type YearRef } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { ExternalLink, FileText, Pencil, Plus, Split, Trash2 } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface Account {
    id: string;
    number: string;
    title: string;
    name: string;
    cost_center: { id: string; code: string; name: string; short_name: string };
    budget_cents: number | null;
    effective_cents: number;
    planned_cents: number;
    rest_cents: number;
    lock_version: number;
}

interface SplitTarget {
    id: string;
    number: string;
    cost_center: string;
    name: string;
    same_account: boolean;
}

interface Props {
    ledger: YearRef;
    account: Account;
    invoices: Invoice[];
    split_targets: SplitTarget[];
    suppliers: string[];
    max_receipt_kb: number;
}

export default function LedgerAccountShow({ ledger, account, invoices, split_targets, suppliers, max_receipt_kb }: Props) {
    const { auth } = usePage<SharedData>().props;
    const [editing, setEditing] = useState<Invoice | null>(null);
    const [creating, setCreating] = useState(false);
    const usage = account.budget_cents ? account.effective_cents / account.budget_cents : null;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Übersicht', href: '/' },
                { title: ledger.title, href: `/rechnungskontrolle/${ledger.id}` },
                { title: account.number, href: '#' },
            ]}
        >
            <Head title={`${account.number} ${account.name}`} />
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div className="text-muted-foreground font-mono text-sm">{account.number}</div>
                    <h1 className="text-2xl font-semibold">{account.title}</h1>
                </div>
                {auth.can.write && (
                    <Button onClick={() => setCreating(true)}>
                        <Plus className="size-4" /> Rechnung erfassen
                    </Button>
                )}
            </div>

            <div className="grid gap-4 md:grid-cols-4">
                <BudgetCard account={account} ledger={ledger} canWrite={auth.can.write} />
                <Stat label="Effektive Ausgaben" value={chf(account.effective_cents, true)} />
                <Stat label="Restbetrag" value={chf(account.rest_cents, true)} tone={account.rest_cents < 0 ? 'text-red-600' : ''} extra={<UsageBar usage={usage} />} />
                <Stat label="Geplante Ausgaben" value={chf(account.planned_cents, true)} />
            </div>

            <Card>
                <CardHeader>
                    <CardTitle>Rechnungen ({invoices.length})</CardTitle>
                </CardHeader>
                <CardContent className="overflow-x-auto">
                    {invoices.length === 0 ? (
                        <p className="text-muted-foreground text-sm">Noch keine Rechnungen auf diesem Konto.</p>
                    ) : (
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="text-muted-foreground border-b text-left text-xs">
                                    <th className="py-2 pr-2 font-medium">Datum</th>
                                    <th className="py-2 pr-2 font-medium">Lieferant</th>
                                    <th className="py-2 pr-2 font-medium">Rechnungsnummer</th>
                                    <th className="py-2 pr-2 font-medium">Produkt</th>
                                    <th className="py-2 pr-2 text-right font-medium">effektive Kosten</th>
                                    <th className="py-2 pr-2 text-right font-medium">geplante Kosten</th>
                                    <th className="py-2 pr-2 font-medium">Kürzel</th>
                                    <th className="py-2 pr-2 font-medium">Beleg</th>
                                    <th className="py-2" />
                                </tr>
                            </thead>
                            <tbody>
                                {invoices.map((inv) => (
                                    <tr key={inv.id} className="hover:bg-muted/50 border-b align-top">
                                        <td className="py-1.5 pr-2 whitespace-nowrap tabular-nums">{date(inv.invoiced_on)}</td>
                                        <td className="py-1.5 pr-2">{inv.supplier}</td>
                                        <td className="py-1.5 pr-2 font-mono text-xs">{inv.invoice_number}</td>
                                        <td className="py-1.5 pr-2">
                                            {inv.product}
                                            {inv.note && <div className="text-muted-foreground text-xs">{inv.note}</div>}
                                            {inv.split_group_id && (
                                                <span className="text-muted-foreground inline-flex items-center gap-1 text-xs">
                                                    <Split className="size-3" /> aufgeteilt
                                                </span>
                                            )}
                                        </td>
                                        <td className={`py-1.5 pr-2 text-right tabular-nums ${(inv.amount_cents ?? 0) < 0 ? 'text-red-600' : ''}`}>{chf(inv.amount_cents)}</td>
                                        <td className="py-1.5 pr-2 text-right tabular-nums">{chf(inv.planned_cents)}</td>
                                        <td className="py-1.5 pr-2">
                                            {inv.initials}
                                            {inv.is_credit_card && <span className="ml-1 rounded border px-1 text-xs" title="Kreditkarte">KK</span>}
                                        </td>
                                        <td className="max-w-48 py-1.5 pr-2 text-xs">
                                            {inv.receipt ? (
                                                <a href={inv.receipt.url} target="_blank" rel="noreferrer noopener" className="inline-flex items-center gap-1 underline underline-offset-2" title={`PDF, ${Math.round(inv.receipt.size_bytes / 1024)} KB`}>
                                                    <FileText className="size-3 shrink-0 text-red-600" /> <span className="truncate">{inv.receipt_name ?? inv.receipt.file_name}</span>
                                                </a>
                                            ) : inv.receipt_url ? (
                                                <a href={inv.receipt_url} target="_blank" rel="noreferrer noopener" className="inline-flex items-center gap-1 underline underline-offset-2">
                                                    <ExternalLink className="size-3 shrink-0" /> <span className="truncate">{inv.receipt_name ?? 'Beleg'}</span>
                                                </a>
                                            ) : (
                                                <span className="text-muted-foreground">{inv.receipt_name}</span>
                                            )}
                                        </td>
                                        <td className="py-1.5 whitespace-nowrap">
                                            {auth.can.write && (
                                                <>
                                                    <Button size="icon" variant="ghost" aria-label="Bearbeiten" onClick={() => setEditing(inv)}>
                                                        <Pencil className="size-4" />
                                                    </Button>
                                                    <Button
                                                        size="icon"
                                                        variant="ghost"
                                                        aria-label="Löschen"
                                                        onClick={() => confirm(`Rechnung «${inv.supplier ?? ''} ${inv.invoice_number ?? ''}» löschen?`) && router.delete(`/rechnungen/${inv.id}`, { data: { lock_version: inv.lock_version }, preserveScroll: true })}
                                                    >
                                                        <Trash2 className="size-4" />
                                                    </Button>
                                                </>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                            <tfoot>
                                <tr className="font-semibold">
                                    <td colSpan={4} className="py-2">
                                        Total Ausgaben
                                    </td>
                                    <td className="py-2 pr-2 text-right tabular-nums">{chf(account.effective_cents)}</td>
                                    <td className="py-2 pr-2 text-right tabular-nums">{chf(account.planned_cents)}</td>
                                    <td colSpan={3} />
                                </tr>
                            </tfoot>
                        </table>
                    )}
                </CardContent>
            </Card>

            <datalist id="suppliers">
                {suppliers.map((s) => (
                    <option key={s} value={s} />
                ))}
            </datalist>
            {creating && <InvoiceDialog ledger={ledger} account={account} targets={split_targets} maxKb={max_receipt_kb} onClose={() => setCreating(false)} />}
            {editing && <InvoiceDialog ledger={ledger} account={account} targets={split_targets} maxKb={max_receipt_kb} invoice={editing} onClose={() => setEditing(null)} />}
        </AppLayout>
    );
}

function Stat({ label, value, tone, extra }: { label: string; value: string; tone?: string; extra?: React.ReactNode }) {
    return (
        <div className="rounded-xl border p-4">
            <div className="text-muted-foreground text-xs">{label}</div>
            <div className={`text-xl font-semibold tabular-nums ${tone ?? ''}`}>{value}</div>
            {extra && <div className="mt-2">{extra}</div>}
        </div>
    );
}

function BudgetCard({ account, ledger, canWrite }: { account: Account; ledger: YearRef; canWrite: boolean }) {
    const [edit, setEdit] = useState(false);
    const { data, setData, patch, processing, errors } = useForm({ budget: centsToInput(account.budget_cents), lock_version: account.lock_version });
    if (!edit) {
        return (
            <div className="rounded-xl border p-4">
                <div className="text-muted-foreground flex items-center justify-between text-xs">
                    Budget
                    {canWrite && (
                        <button type="button" className="underline underline-offset-2" onClick={() => setEdit(true)}>
                            ändern
                        </button>
                    )}
                </div>
                <div className="text-xl font-semibold tabular-nums">{chf(account.budget_cents, true)}</div>
            </div>
        );
    }
    return (
        <form
            className="space-y-2 rounded-xl border p-4"
            onSubmit={(e) => {
                e.preventDefault();
                patch(`/rechnungskontrolle/${ledger.id}/konten/${account.id}`, { preserveScroll: true, onSuccess: () => setEdit(false) });
            }}
        >
            <Label htmlFor="budget">Budget (CHF)</Label>
            <Input id="budget" value={data.budget} onChange={(e) => setData('budget', e.target.value)} inputMode="decimal" autoFocus />
            <InputError message={errors.budget} />
            <div className="flex gap-2">
                <Button size="sm" disabled={processing}>
                    Speichern
                </Button>
                <Button size="sm" variant="ghost" type="button" onClick={() => setEdit(false)}>
                    Abbrechen
                </Button>
            </div>
        </form>
    );
}

type InvoiceForm = {
    ledger_account_id: string;
    invoiced_on: string;
    supplier: string;
    invoice_number: string;
    product: string;
    amount: string;
    planned: string;
    is_credit_card: boolean;
    initials: string;
    decision: string;
    note: string;
    receipt_name: string;
    receipt_url: string;
    lock_version: number;
    split: { ledger_account_id: string; weight: number }[];
    receipt: File | null;
    remove_receipt: boolean;
};

function InvoiceDialog({ ledger, account, targets, invoice, maxKb, onClose }: { ledger: YearRef; account: Account; targets: SplitTarget[]; invoice?: Invoice; maxKb: number; onClose: () => void }) {
    const isNew = !invoice;
    const [splitOn, setSplitOn] = useState(false);
    const { data, setData, post, processing, errors, transform, progress } = useForm<InvoiceForm>({
        receipt: null,
        remove_receipt: false,
        ledger_account_id: account.id,
        invoiced_on: invoice?.invoiced_on ?? new Date().toISOString().substring(0, 10),
        supplier: invoice?.supplier ?? '',
        invoice_number: invoice?.invoice_number ?? '',
        product: invoice?.product ?? '',
        amount: centsToInput(invoice?.amount_cents),
        planned: centsToInput(invoice?.planned_cents),
        is_credit_card: invoice?.is_credit_card ?? false,
        initials: invoice?.initials ?? '',
        decision: invoice?.decision ?? '',
        note: invoice?.note ?? '',
        receipt_name: invoice?.receipt_name ?? '',
        receipt_url: invoice?.receipt_url ?? '',
        lock_version: invoice?.lock_version ?? 0,
        split: targets.filter((t) => t.same_account).map((t) => ({ ledger_account_id: t.id, weight: t.id === account.id ? 1 : 0 })),
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        // Datei hochladen: immer multipart per POST, Änderung mit _method=patch
        transform((d) => ({ ...d, split: splitOn ? d.split : [], ...(isNew ? {} : { _method: 'patch' }) }));
        const options = { preserveScroll: true, forceFormData: true, onSuccess: onClose };
        post(isNew ? `/rechnungskontrolle/${ledger.id}/rechnungen` : `/rechnungen/${invoice!.id}`, options);
    };

    const field = (name: Exclude<keyof InvoiceForm, 'split' | 'receipt' | 'remove_receipt' | 'is_credit_card' | 'lock_version'>, label: string, props: React.InputHTMLAttributes<HTMLInputElement> = {}) => (
        <div className="grid gap-1.5">
            <Label htmlFor={name}>{label}</Label>
            <Input id={name} value={String(data[name] ?? '')} onChange={(e) => setData(name, e.target.value)} {...props} />
            <InputError message={(errors as Record<string, string>)[name]} />
        </div>
    );

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{isNew ? 'Rechnung erfassen' : 'Rechnung bearbeiten'}</DialogTitle>
                    <DialogDescription>
                        {account.number} · {account.title}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="grid gap-3 sm:grid-cols-2">
                    {field('invoiced_on', 'Datum', { type: 'date' })}
                    {field('supplier', 'Lieferant', { list: 'suppliers', autoFocus: true })}
                    {field('invoice_number', 'Rechnungsnummer')}
                    {field('product', 'Produkt')}
                    {field('amount', splitOn ? 'Totalbetrag Rechnung (CHF)' : 'effektive Kosten (CHF)', { inputMode: 'decimal', placeholder: "z. B. 1'234.50" })}
                    {field('planned', 'geplante Kosten (CHF)', { inputMode: 'decimal' })}
                    {field('initials', 'Kürzel', { maxLength: 20 })}
                    {field('decision', 'Beschluss oder Antrag')}
                    <div className="sm:col-span-2">{field('note', 'Bemerkung')}</div>
                    <div className="grid gap-1.5 rounded-lg border border-dashed p-3 sm:col-span-2">
                        <Label htmlFor="receipt" className="flex items-center gap-1">
                            <FileText className="size-4" /> Beleg als PDF ablegen (höchstens {Math.round(maxKb / 1024)} MB)
                        </Label>
                        {invoice?.receipt && !data.remove_receipt && (
                            <div className="flex items-center gap-3 text-sm">
                                <a href={invoice.receipt.url} target="_blank" rel="noreferrer noopener" className="underline underline-offset-2">
                                    {invoice.receipt.file_name}
                                </a>
                                <button type="button" className="text-muted-foreground text-xs underline" onClick={() => setData('remove_receipt', true)}>
                                    entfernen
                                </button>
                            </div>
                        )}
                        <Input id="receipt" type="file" accept="application/pdf,.pdf" onChange={(e) => setData('receipt', e.target.files?.[0] ?? null)} />
                        {progress && <progress value={progress.percentage} max={100} className="w-full" />}
                        <p className="text-muted-foreground text-xs">Dateiname wird «JJJJ-MM-TT_Lieferant_Produkt.pdf». Im Excel-Export zeigt der Link auf das abgelegte PDF{splitOn ? '; alle Teile der Aufteilung verweisen auf denselben Beleg' : ''}.</p>
                        <InputError message={(errors as Record<string, string>).receipt} />
                    </div>
                    {field('receipt_name', 'Beleg (Bezeichnung, optional)')}
                    {field('receipt_url', 'Anderer Link, z. B. SharePoint (optional)', { type: 'url', placeholder: 'https://…' })}
                    <div className="flex items-center gap-2 sm:col-span-2">
                        <Checkbox id="is_credit_card" checked={data.is_credit_card} onCheckedChange={(v) => setData('is_credit_card', v === true)} />
                        <Label htmlFor="is_credit_card">Mit Kreditkarte bezahlt</Label>
                    </div>

                    {isNew && targets.filter((t) => t.same_account).length > 1 && (
                        <div className="space-y-2 rounded-lg border p-3 sm:col-span-2">
                            <div className="flex items-center gap-2">
                                <Checkbox id="split" checked={splitOn} onCheckedChange={(v) => setSplitOn(v === true)} />
                                <Label htmlFor="split" className="flex items-center gap-1">
                                    <Split className="size-4" /> Auf mehrere Kostenstellen aufteilen
                                </Label>
                            </div>
                            {splitOn && (
                                <div className="grid gap-2 sm:grid-cols-3">
                                    {data.split.map((s, i) => {
                                        const t = targets.find((x) => x.id === s.ledger_account_id)!;
                                        return (
                                            <div key={s.ledger_account_id} className="grid gap-1">
                                                <Label htmlFor={`w${i}`}>
                                                    {t.cost_center} <span className="text-muted-foreground font-mono text-xs">{t.number}</span>
                                                </Label>
                                                <Input
                                                    id={`w${i}`}
                                                    type="number"
                                                    min={0}
                                                    step="any"
                                                    value={s.weight}
                                                    onChange={(e) => setData('split', data.split.map((x, j) => (j === i ? { ...x, weight: Number(e.target.value) } : x)))}
                                                />
                                            </div>
                                        );
                                    })}
                                    <p className="text-muted-foreground text-xs sm:col-span-3">Anteile als Gewichte, z. B. 1 und 1 für 50:50. Der Rundungsrest geht an das erste Konto; die Bemerkung nennt den Totalbetrag.</p>
                                    <InputError message={(errors as Record<string, string>).split} />
                                </div>
                            )}
                        </div>
                    )}

                    <DialogFooter className="sm:col-span-2">
                        <Button type="button" variant="ghost" onClick={onClose}>
                            Abbrechen
                        </Button>
                        <Button disabled={processing}>{isNew ? 'Erfassen' : 'Speichern'}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
