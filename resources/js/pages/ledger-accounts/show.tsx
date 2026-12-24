import { DecidedCredits } from '@/components/decided-credits';
import { Amount, Facts, Metrics, StateBadge, UsageBar } from '@/components/finance';
import { FormDialog, MONEY_INPUT } from '@/components/form-dialog';
import AppLayout from '@/layouts/app-layout';
import { centsToInput, chf, date } from '@/lib/format';
import { type CreditState, type DecidedCredit, type Invoice, type SharedData, type YearRef } from '@/types';
import {
    Alert,
    Badge,
    Button,
    Card,
    CardContent,
    CardHeader,
    Checkbox,
    DeleteButton,
    Dialog,
    Field,
    FieldError,
    FieldGroup,
    FileDrop,
    IconButton,
    Input,
    NativeSelect,
    PageHeader,
    Progress,
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
    todayIso,
} from '@eduksx/ui';
import { ExternalLink, FileText, Pencil, Plus } from '@eduksx/ui/lucide';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { type InputHTMLAttributes, useId, useState } from 'react';

interface Account {
    id: string;
    number: string;
    title: string;
    name: string;
    cost_center: { id: string; code: string; name: string; short_name: string };
    budget_cents: number | null;
    effective_cents: number;
    planned_cents: number;
    supplement_cents: number;
    credit_cents: number;
    open_cents: number;
    available_cents: number;
    state: CreditState;
    state_label: string;
    overrun_reason: string | null;
    is_income: boolean;
    account_group: string;
    function: string | null;
    lock_version: number;
}

interface SplitTarget {
    id: string;
    number: string;
    cost_center: string;
    name: string;
    same_account: boolean;
}

interface CommitmentOption {
    id: string;
    number: string;
    name: string;
    open: boolean;
}

interface Props {
    ledger: YearRef;
    account: Account;
    budget_approved: boolean;
    supplementary_credits: DecidedCredit[];
    commitments: CommitmentOption[];
    invoices: Invoice[];
    split_targets: SplitTarget[];
    suppliers: string[];
    max_receipt_kb: number;
}

export default function LedgerAccountShow({
    ledger,
    account,
    budget_approved,
    supplementary_credits,
    commitments,
    invoices,
    split_targets,
    suppliers,
    max_receipt_kb,
}: Props) {
    const { can } = usePage<SharedData>().props.auth;
    const [editing, setEditing] = useState<Invoice | 'new' | null>(null);
    const [dialog, setDialog] = useState<'budget' | 'overrun' | null>(null);
    const url = `/rechnungskontrolle/${ledger.id}/konten/${account.id}`;
    const over = account.state === 'over' || account.state === 'unfunded';
    const commitment = (id: string | null) => commitments.find((c) => c.id === id);

    return (
        <AppLayout
            title={`${account.number} ${account.name}`}
            current={`ledger-${ledger.id}`}
            breadcrumbs={[{ label: ledger.title, href: `/rechnungskontrolle/${ledger.id}` }, { label: account.number }]}
        >
            <PageHeader
                title={account.name}
                description={
                    <span className="flex flex-wrap items-center gap-2">
                        <span className="font-mono">{account.number}</span>
                        <StateBadge state={account.state} label={account.state_label} />
                    </span>
                }
                actions={
                    <>
                        {can.import && invoices.length === 0 && supplementary_credits.length === 0 && (
                            <DeleteButton itemKind="Konto" itemName={account.number} onDelete={() => router.delete(url)} />
                        )}
                        {can.write && (
                            <Button icon={<Plus />} onClick={() => setEditing('new')}>
                                Rechnung erfassen
                            </Button>
                        )}
                    </>
                }
            />

            <Metrics
                items={[
                    { label: account.is_income ? 'Budgetierter Ertrag' : 'Kredit (Budget und Nachträge)', value: chf(account.credit_cents) },
                    { label: account.is_income ? 'Eingegangen' : 'Ausgegeben', value: chf(account.effective_cents) },
                    { label: account.is_income ? 'Erwartet, noch offen' : 'Verpflichtet, noch offen', value: chf(account.open_cents) },
                    { label: account.is_income ? 'Noch nicht erreicht' : 'Verfügbar', value: <Amount cents={account.available_cents} /> },
                ]}
            />

            {over && (
                <Alert
                    variant="warning"
                    title={account.overrun_reason ? 'Kreditüberschreitung begründet' : 'Kreditüberschreitung ohne Begründung'}
                    action={
                        can.write && (
                            <Button variant="outline" size="sm" onClick={() => setDialog('overrun')}>
                                {account.overrun_reason ? 'Begründung ändern' : 'Begründen'}
                            </Button>
                        )
                    }
                >
                    {account.overrun_reason ??
                        'Reicht der Kredit nicht, braucht es vor der Ausgabe einen Nachtragskredit. Gebundene und dringliche Ausgaben sind zu begründen.'}
                </Alert>
            )}

            <Card>
                <CardHeader
                    title={`Rechnungen (${invoices.length})`}
                    description="Ein Eintrag mit geplanten, aber ohne effektive Kosten gilt als offene Verpflichtung."
                />
                <CardContent>
                    <Table scrollLabel="Rechnungen">
                        <TableHeader>
                            <TableRow>
                                <TableHead>Datum</TableHead>
                                <TableHead>Lieferant</TableHead>
                                <TableHead>Rechnungsnummer</TableHead>
                                <TableHead>Produkt</TableHead>
                                <TableHead numeric>Effektive Kosten</TableHead>
                                <TableHead numeric>Geplante Kosten</TableHead>
                                <TableHead>Kürzel</TableHead>
                                <TableHead>Beleg</TableHead>
                                {can.write && (
                                    <TableHead>
                                        <span className="sr-only">Aktionen</span>
                                    </TableHead>
                                )}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {invoices.length === 0 && <TableEmpty colSpan={can.write ? 9 : 8}>Noch keine Rechnungen auf diesem Konto.</TableEmpty>}
                            {invoices.map((inv) => {
                                const credit = commitment(inv.commitment_credit_id);
                                return (
                                    <TableRow key={inv.id} className="align-top">
                                        <TableCell className="whitespace-nowrap">{date(inv.invoiced_on)}</TableCell>
                                        <TableCell>{inv.supplier}</TableCell>
                                        <TableCell className="font-mono text-xs">{inv.invoice_number}</TableCell>
                                        <TableCell className="min-w-48">
                                            {inv.product}
                                            {inv.note && <div className="text-muted-foreground text-xs">{inv.note}</div>}
                                            <div className="mt-1 flex flex-wrap gap-1 empty:hidden">
                                                {inv.split_group_id && <Badge variant="outline">Aufgeteilt</Badge>}
                                                {inv.amount_cents === null && inv.planned_cents !== null && <Badge variant="info">Offen</Badge>}
                                                {credit && (
                                                    <Link href={`/verpflichtungskredite/${credit.id}`}>
                                                        <Badge variant="secondary">Kredit {credit.number}</Badge>
                                                    </Link>
                                                )}
                                            </div>
                                            {inv.hint && <div className="text-warning mt-1 text-xs">{inv.hint}</div>}
                                        </TableCell>
                                        <TableCell numeric>
                                            <Amount cents={inv.amount_cents} />
                                        </TableCell>
                                        <TableCell numeric>
                                            <Amount cents={inv.planned_cents} />
                                        </TableCell>
                                        <TableCell>
                                            {inv.initials} {inv.is_credit_card && <Badge variant="outline">Kreditkarte</Badge>}
                                        </TableCell>
                                        <TableCell className="max-w-48">
                                            {inv.receipt ? (
                                                <a
                                                    href={inv.receipt.url}
                                                    target="_blank"
                                                    rel="noreferrer noopener"
                                                    className="text-link inline-flex max-w-full items-center gap-1 underline underline-offset-4"
                                                >
                                                    <FileText className="size-4 shrink-0" aria-hidden="true" />{' '}
                                                    <span className="truncate">{inv.receipt_name ?? inv.receipt.file_name}</span>
                                                </a>
                                            ) : inv.receipt_url ? (
                                                <a
                                                    href={inv.receipt_url}
                                                    target="_blank"
                                                    rel="noreferrer noopener"
                                                    className="text-link inline-flex max-w-full items-center gap-1 underline underline-offset-4"
                                                >
                                                    <ExternalLink className="size-4 shrink-0" aria-hidden="true" />{' '}
                                                    <span className="truncate">{inv.receipt_name ?? 'Beleg'}</span>
                                                </a>
                                            ) : (
                                                inv.receipt_name
                                            )}
                                        </TableCell>
                                        {can.write && (
                                            <TableCell className="text-right whitespace-nowrap">
                                                <IconButton
                                                    size="icon-sm"
                                                    variant="ghost"
                                                    label={`Rechnung ${inv.supplier ?? ''} ${inv.invoice_number ?? ''} bearbeiten`}
                                                    icon={<Pencil />}
                                                    onClick={() => setEditing(inv)}
                                                />
                                                <DeleteButton
                                                    iconOnly
                                                    size="sm"
                                                    itemKind="Rechnung"
                                                    itemName={[inv.supplier, inv.invoice_number].filter(Boolean).join(' ') || 'ohne Angaben'}
                                                    onDelete={() =>
                                                        router.delete(`/rechnungen/${inv.id}`, {
                                                            data: { lock_version: inv.lock_version },
                                                            preserveScroll: true,
                                                        })
                                                    }
                                                />
                                            </TableCell>
                                        )}
                                    </TableRow>
                                );
                            })}
                        </TableBody>
                        <TableFooter>
                            <TableRow>
                                <TableCell colSpan={4}>Total</TableCell>
                                <TableCell numeric>
                                    <Amount cents={account.effective_cents} />
                                </TableCell>
                                <TableCell numeric>
                                    <Amount cents={account.planned_cents} />
                                </TableCell>
                                <TableCell colSpan={can.write ? 3 : 2} />
                            </TableRow>
                        </TableFooter>
                    </Table>
                </CardContent>
            </Card>

            <div className="grid grid-cols-1 items-start gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
                <Card>
                    <CardHeader
                        title="Kredit"
                        action={
                            can.write &&
                            !budget_approved && (
                                <Button variant="outline" size="sm" onClick={() => setDialog('budget')}>
                                    Budget ändern
                                </Button>
                            )
                        }
                    />
                    <CardContent className="grid gap-4">
                        <Facts
                            items={[
                                ['Budget', <Amount cents={account.budget_cents ?? 0} />],
                                ['Nachtragskredite', <Amount cents={account.supplement_cents} />],
                                ['Sachgruppe', account.account_group],
                                ['Funktion', account.function ?? 'nicht zugeordnet'],
                                ['Kostenstelle', `${account.cost_center.code} ${account.cost_center.name}`],
                            ]}
                        />
                        <UsageBar
                            usage={account.credit_cents > 0 ? (account.effective_cents + account.open_cents) / account.credit_cents : null}
                            state={account.state}
                        />
                        {budget_approved && (
                            <p className="text-muted-foreground text-sm">
                                Das Budget ist beschlossen. Mehr Mittel gibt es nur mit einem Nachtragskredit.
                            </p>
                        )}
                    </CardContent>
                </Card>
                {!account.is_income && (
                    <DecidedCredits
                        kind="Nachtragskredit"
                        description="Zusätzliche Mittel für dieses Jahr, vor der Ausgabe beschlossen"
                        credits={supplementary_credits}
                        storeUrl={`${url}/nachtragskredite`}
                        deleteBase="/nachtragskredite"
                        editable={can.credits}
                    />
                )}
            </div>

            <datalist id="suppliers">
                {suppliers.map((s) => (
                    <option key={s} value={s} />
                ))}
            </datalist>
            {editing && (
                <InvoiceDialog
                    key={editing === 'new' ? 'new' : editing.id}
                    ledger={ledger}
                    account={account}
                    targets={split_targets}
                    commitments={commitments}
                    maxKb={max_receipt_kb}
                    invoice={editing === 'new' ? undefined : editing}
                    onClose={() => setEditing(null)}
                />
            )}
            {dialog === 'budget' && (
                <FormDialog
                    title="Budget ändern"
                    description={`${account.number} ${account.name}`}
                    submitLabel="Speichern"
                    method="patch"
                    url={url}
                    initial={{ budget: centsToInput(account.budget_cents), lock_version: account.lock_version }}
                    fields={[{ name: 'budget', label: 'Budget (CHF)', input: MONEY_INPUT }]}
                    onClose={() => setDialog(null)}
                />
            )}
            {dialog === 'overrun' && (
                <FormDialog
                    title="Kreditüberschreitung begründen"
                    submitLabel="Speichern"
                    method="patch"
                    url={`${url}/begruendung`}
                    initial={{ reason: account.overrun_reason ?? '', lock_version: account.lock_version }}
                    fields={[
                        {
                            name: 'reason',
                            label: 'Begründung',
                            long: true,
                            hint: 'Warum war die Ausgabe nötig, und weshalb liess sich kein Nachtragskredit einholen?',
                        },
                    ]}
                    onClose={() => setDialog(null)}
                />
            )}
        </AppLayout>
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
    commitment_credit_id: string;
    lock_version: number;
    split: { ledger_account_id: string; weight: number }[];
    receipt: File | null;
    remove_receipt: boolean;
};

interface InvoiceDialogProps {
    ledger: YearRef;
    account: Account;
    targets: SplitTarget[];
    commitments: CommitmentOption[];
    invoice?: Invoice;
    maxKb: number;
    onClose: () => void;
}

function InvoiceDialog({ ledger, account, targets, commitments, invoice, maxKb, onClose }: InvoiceDialogProps) {
    const id = useId();
    const [splitOn, setSplitOn] = useState(false);
    const { data, setData, post, processing, errors, transform, progress } = useForm<InvoiceForm>({
        receipt: null,
        remove_receipt: false,
        ledger_account_id: account.id,
        invoiced_on: invoice ? (invoice.invoiced_on ?? '') : todayIso(),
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
        commitment_credit_id: invoice?.commitment_credit_id ?? '',
        lock_version: invoice?.lock_version ?? 0,
        split: targets.filter((t) => t.same_account).map((t) => ({ ledger_account_id: t.id, weight: t.id === account.id ? 1 : 0 })),
    });
    const messages = errors as Record<string, string>;
    const selectable = commitments.filter((c) => c.open || c.id === invoice?.commitment_credit_id);

    type TextField =
        | 'invoiced_on'
        | 'supplier'
        | 'invoice_number'
        | 'product'
        | 'amount'
        | 'planned'
        | 'initials'
        | 'decision'
        | 'note'
        | 'receipt_name'
        | 'receipt_url';
    const field = (name: TextField, label: string, props: InputHTMLAttributes<HTMLInputElement> = {}, hint?: string) => (
        <Field label={label} hint={hint} error={messages[name]}>
            <Input value={data[name]} onChange={(e) => setData(name, e.target.value)} {...props} />
        </Field>
    );

    return (
        <Dialog
            open
            onOpenChange={(open) => !open && onClose()}
            size="lg"
            title={invoice ? 'Rechnung bearbeiten' : 'Rechnung erfassen'}
            description={`${account.number} ${account.name}`}
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <Button type="submit" form={id} loading={processing}>
                        {invoice ? 'Speichern' : 'Erfassen'}
                    </Button>
                </>
            }
        >
            <form
                id={id}
                className="desk:grid-cols-2 grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    // Datei hochladen: immer multipart per POST, Änderung mit _method=patch
                    transform((d) => ({ ...d, split: splitOn ? d.split : [], ...(invoice ? { _method: 'patch' } : {}) }));
                    post(invoice ? `/rechnungen/${invoice.id}` : `/rechnungskontrolle/${ledger.id}/rechnungen`, {
                        preserveScroll: true,
                        forceFormData: true,
                        onSuccess: (page) => !(page.props as unknown as SharedData).flash.error && onClose(),
                    });
                }}
            >
                {field('invoiced_on', 'Datum', { type: 'date' })}
                {field('supplier', 'Lieferant', { list: 'suppliers' })}
                {field('invoice_number', 'Rechnungsnummer')}
                {field('product', 'Produkt')}
                {field(
                    'amount',
                    splitOn ? 'Totalbetrag der Rechnung (CHF)' : 'Effektive Kosten (CHF)',
                    MONEY_INPUT,
                    'Leer lassen, solange keine Rechnung da ist',
                )}
                {field('planned', 'Geplante Kosten (CHF)', MONEY_INPUT, 'Bestellt oder zugesagt')}
                {field('initials', 'Kürzel', { maxLength: 20 })}
                {field('decision', 'Beschluss oder Antrag')}
                {selectable.length > 0 && (
                    <Field
                        label="Verpflichtungskredit"
                        hint="Für Vorhaben über mehrere Jahre"
                        error={messages.commitment_credit_id}
                        className="desk:col-span-2"
                    >
                        <NativeSelect value={data.commitment_credit_id} onChange={(e) => setData('commitment_credit_id', e.target.value)}>
                            <option value="">Keiner</option>
                            {selectable.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.number} {c.name}
                                    {c.open ? '' : ' (abgerechnet)'}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                )}
                <div className="desk:col-span-2">{field('note', 'Bemerkung')}</div>
                <FieldGroup
                    title="Beleg"
                    description={`PDF, höchstens ${Math.round(maxKb / 1024)} MB. Der Dateiname wird «JJJJ-MM-TT_Lieferant_Produkt.pdf», der Excel-Export verlinkt darauf.`}
                    className="desk:col-span-2"
                >
                    {invoice?.receipt && !data.remove_receipt && (
                        <div className="flex flex-wrap items-center gap-3 text-sm">
                            <a
                                href={invoice.receipt.url}
                                target="_blank"
                                rel="noreferrer noopener"
                                className="text-link underline underline-offset-4"
                            >
                                {invoice.receipt.file_name}
                            </a>
                            <Button variant="outline" size="sm" onClick={() => setData('remove_receipt', true)}>
                                Beleg entfernen
                            </Button>
                        </div>
                    )}
                    <FileDrop
                        label="PDF hierher ziehen oder auswählen"
                        files={data.receipt ? [data.receipt] : []}
                        onFilesChange={(files) => setData('receipt', files[0] ?? null)}
                        accept=".pdf,application/pdf"
                        typeLabel="PDF"
                        maxSize={maxKb * 1024}
                        multiple={false}
                    />
                    {messages.receipt && <FieldError>{messages.receipt}</FieldError>}
                    {progress && <Progress label="Beleg hochladen" value={progress.percentage} />}
                    <div className="desk:grid-cols-2 grid gap-4">
                        {field('receipt_name', 'Bezeichnung')}
                        {field('receipt_url', 'Anderer Link, z. B. SharePoint', { type: 'url', placeholder: 'https://…' })}
                    </div>
                </FieldGroup>
                <Checkbox
                    label="Mit Kreditkarte bezahlt"
                    checked={data.is_credit_card}
                    onChange={(e) => setData('is_credit_card', e.target.checked)}
                    className="desk:col-span-2"
                />
                {!invoice && data.split.length > 1 && (
                    <div className="desk:col-span-2 grid gap-3">
                        <Checkbox label="Auf mehrere Kostenstellen aufteilen" checked={splitOn} onChange={(e) => setSplitOn(e.target.checked)} />
                        {splitOn && (
                            <FieldGroup
                                title="Anteile"
                                description="Als Gewichte, z. B. 1 und 1 für die Hälfte. Der Rundungsrest geht an das erste Konto."
                            >
                                <div className="desk:grid-cols-3 grid gap-3">
                                    {data.split.map((s, i) => {
                                        const target = targets.find((t) => t.id === s.ledger_account_id);
                                        return (
                                            <Field key={s.ledger_account_id} label={target?.cost_center ?? ''} hint={target?.number}>
                                                <Input
                                                    type="number"
                                                    min={0}
                                                    step="any"
                                                    value={s.weight}
                                                    onChange={(e) =>
                                                        setData(
                                                            'split',
                                                            data.split.map((x, j) => (j === i ? { ...x, weight: Number(e.target.value) } : x)),
                                                        )
                                                    }
                                                />
                                            </Field>
                                        );
                                    })}
                                </div>
                                {messages.split && <FieldError>{messages.split}</FieldError>}
                            </FieldGroup>
                        )}
                    </div>
                )}
            </form>
        </Dialog>
    );
}
