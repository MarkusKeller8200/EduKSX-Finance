import { DecidedCredits } from '@/components/decided-credits';
import { Amount, Facts, Metrics, StateBadge } from '@/components/finance';
import { FormDialog } from '@/components/form-dialog';
import AppLayout from '@/layouts/app-layout';
import { centsToInput, chf, date } from '@/lib/format';
import { COMMITMENT_FIELDS, CREDIT_TYPES, EXPENSE_KINDS } from '@/pages/commitments/index';
import { type Commitment, type CommitmentControl, type DecidedCredit, type SharedData } from '@/types';
import {
    Alert,
    Badge,
    Button,
    Card,
    CardContent,
    CardHeader,
    DeleteButton,
    PageHeader,
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
    todayIso,
} from '@eduksx/ui';
import { CircleCheck, Pencil, Undo2 } from '@eduksx/ui/lucide';
import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

interface Props {
    credit: Commitment;
    control: CommitmentControl;
    supplements: DecidedCredit[];
    invoices: {
        id: string;
        invoiced_on: string | null;
        supplier: string | null;
        product: string | null;
        amount_cents: number | null;
        open_cents: number;
        year: number;
        account: string;
        url: string;
    }[];
}

export default function CommitmentShow({ credit, control, supplements, invoices }: Props) {
    const { can } = usePage<SharedData>().props.auth;
    const [dialog, setDialog] = useState<'edit' | 'settle' | 'accept' | null>(null);
    const url = `/verpflichtungskredite/${credit.id}`;
    const open = credit.status === 'open';
    return (
        <AppLayout
            title={credit.name}
            current="commitments"
            breadcrumbs={[{ label: 'Verpflichtungskredite', href: '/verpflichtungskredite' }, { label: credit.number }]}
        >
            <PageHeader
                title={credit.name}
                description={
                    <span className="flex flex-wrap items-center gap-2">
                        {credit.number}
                        {open ? (
                            <StateBadge state={control.state} label={control.state_label} />
                        ) : (
                            <Badge variant="secondary">{credit.accepted_on ? 'Abgenommen' : 'Abgerechnet'}</Badge>
                        )}
                    </span>
                }
                actions={
                    can.credits && (
                        <>
                            {open && (
                                <>
                                    <Button variant="outline" icon={<Pencil />} onClick={() => setDialog('edit')}>
                                        Bearbeiten
                                    </Button>
                                    {invoices.length === 0 && (
                                        <DeleteButton
                                            size="default"
                                            itemKind="Verpflichtungskredit"
                                            itemName={credit.number}
                                            onDelete={() => router.delete(url, { data: { lock_version: credit.lock_version } })}
                                        />
                                    )}
                                    <Button icon={<CircleCheck />} onClick={() => setDialog('settle')}>
                                        Abrechnen
                                    </Button>
                                </>
                            )}
                            {!open && !credit.accepted_on && (
                                <>
                                    <Button
                                        variant="outline"
                                        icon={<Undo2 />}
                                        onClick={() =>
                                            router.delete(`${url}/abrechnung`, { data: { lock_version: credit.lock_version }, preserveScroll: true })
                                        }
                                    >
                                        Wieder öffnen
                                    </Button>
                                    <Button icon={<CircleCheck />} onClick={() => setDialog('accept')}>
                                        Abnahme erfassen
                                    </Button>
                                </>
                            )}
                        </>
                    )
                }
            />
            {!open && (
                <Alert
                    variant="info"
                    title={`Abgerechnet am ${date(credit.settled_on)}${credit.accepted_on ? `, abgenommen am ${date(credit.accepted_on)} durch ${credit.accepted_by}` : ', Abnahme ausstehend'}`}
                >
                    {credit.settlement_reason}
                </Alert>
            )}
            <Metrics
                items={[
                    { label: 'Kredit mit Zusatzkrediten', value: chf(control.limit_cents) },
                    { label: 'Ausgegeben', value: chf(control.expense_cents) },
                    { label: 'Verpflichtet, noch offen', value: chf(control.open_cents) },
                    { label: 'Verfügbar', value: <Amount cents={control.available_cents} /> },
                ]}
            />
            <div className="grid grid-cols-1 items-start gap-5 xl:grid-cols-2">
                <Card>
                    <CardHeader title="Beschluss" />
                    <CardContent>
                        <Facts
                            items={[
                                ['Beschlossen', `${date(credit.decided_on)}, ${credit.decided_by}`],
                                ['Beschlussnummer', credit.decision_ref ?? 'nicht erfasst'],
                                ['Art', CREDIT_TYPES[credit.credit_type]],
                                ['Ausgabe', EXPENSE_KINDS[credit.expense_kind]],
                                ['Kredit brutto', chf(credit.gross_cents)],
                                ['Zugesicherte Beiträge', chf(credit.contributions_cents)],
                                ['Eingegangene Einnahmen', chf(control.income_cents)],
                                ['Nettoausgaben', chf(control.net_expense_cents)],
                                ...(credit.note ? ([['Bemerkung', credit.note]] as [string, string][]) : []),
                            ]}
                        />
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader title="Verlauf nach Jahren" />
                    <CardContent>
                        <Table scrollLabel="Verlauf nach Jahren">
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Jahr</TableHead>
                                    <TableHead numeric>Ausgaben</TableHead>
                                    <TableHead numeric>Einnahmen</TableHead>
                                    <TableHead numeric>Offen</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {(credit.prior_expense_cents > 0 || credit.prior_income_cents > 0) && (
                                    <TableRow>
                                        <TableCell>Vor der Erfassung</TableCell>
                                        <TableCell numeric>{chf(credit.prior_expense_cents)}</TableCell>
                                        <TableCell numeric>{chf(credit.prior_income_cents)}</TableCell>
                                        <TableCell />
                                    </TableRow>
                                )}
                                {control.years.map((y) => (
                                    <TableRow key={y.year}>
                                        <TableCell>{y.year}</TableCell>
                                        <TableCell numeric>{chf(y.expense_cents)}</TableCell>
                                        <TableCell numeric>{chf(y.income_cents)}</TableCell>
                                        <TableCell numeric>{chf(y.open_cents)}</TableCell>
                                    </TableRow>
                                ))}
                                {control.years.length === 0 && <TableEmpty colSpan={4}>Noch keine Rechnungen zugeordnet.</TableEmpty>}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            </div>
            <DecidedCredits
                kind="Zusatzkredit"
                description="Erhöht den Kredit, bevor die zusätzliche Verpflichtung eingegangen wird"
                credits={supplements}
                storeUrl={`${url}/zusatzkredite`}
                deleteBase="/zusatzkredite"
                editable={can.credits && open}
            />
            <Card>
                <CardHeader
                    title={`Rechnungen (${invoices.length})`}
                    description="Zugeordnet wird in der Kostenkontrolle beim Erfassen der Rechnung."
                />
                <CardContent>
                    <Table scrollLabel="Rechnungen">
                        <TableHeader>
                            <TableRow>
                                <TableHead>Datum</TableHead>
                                <TableHead>Lieferant und Produkt</TableHead>
                                <TableHead>Konto</TableHead>
                                <TableHead numeric>Betrag</TableHead>
                                <TableHead numeric>Offen</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {invoices.length === 0 && <TableEmpty colSpan={5}>Noch keine Rechnungen zugeordnet.</TableEmpty>}
                            {invoices.map((i) => (
                                <TableRow key={i.id}>
                                    <TableCell>{date(i.invoiced_on)}</TableCell>
                                    <TableCell>{[i.supplier, i.product].filter(Boolean).join(', ')}</TableCell>
                                    <TableCell>
                                        <Link href={i.url}>
                                            {i.year}: {i.account}
                                        </Link>
                                    </TableCell>
                                    <TableCell numeric>
                                        <Amount cents={i.amount_cents} />
                                    </TableCell>
                                    <TableCell numeric>{i.open_cents === 0 ? '' : chf(i.open_cents)}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>
            {dialog === 'edit' && (
                <FormDialog
                    title="Verpflichtungskredit bearbeiten"
                    submitLabel="Speichern"
                    method="patch"
                    url={url}
                    initial={{
                        number: credit.number,
                        name: credit.name,
                        credit_type: credit.credit_type,
                        expense_kind: credit.expense_kind,
                        gross: centsToInput(credit.gross_cents),
                        contributions: centsToInput(credit.contributions_cents),
                        prior_expense: centsToInput(credit.prior_expense_cents),
                        prior_income: centsToInput(credit.prior_income_cents),
                        decided_on: credit.decided_on,
                        decided_by: credit.decided_by,
                        decision_ref: credit.decision_ref,
                        note: credit.note,
                        lock_version: credit.lock_version,
                    }}
                    fields={COMMITMENT_FIELDS}
                    onClose={() => setDialog(null)}
                />
            )}
            {dialog === 'settle' && (
                <FormDialog
                    title="Kredit abrechnen"
                    description={`Kredit ${chf(control.limit_cents, true)}, ausgegeben ${chf(control.expense_cents, true)}. Danach ist der Kredit gesperrt.`}
                    submitLabel="Abrechnen"
                    url={`${url}/abrechnung`}
                    initial={{ settled_on: todayIso(), reason: '', lock_version: credit.lock_version }}
                    fields={[
                        { name: 'settled_on', label: 'Abgerechnet am', required: true, input: { type: 'date' } },
                        {
                            name: 'reason',
                            label: 'Begründung der Abweichung',
                            long: true,
                            required: control.available_cents < 0,
                            hint: 'Bei einer Überschreitung nötig',
                        },
                    ]}
                    onClose={() => setDialog(null)}
                />
            )}
            {dialog === 'accept' && (
                <FormDialog
                    title="Abnahme erfassen"
                    description="Danach lässt sich die Abrechnung nicht mehr öffnen."
                    submitLabel="Erfassen"
                    url={`${url}/abnahme`}
                    initial={{ accepted_on: todayIso(), accepted_by: '', lock_version: credit.lock_version }}
                    fields={[
                        { name: 'accepted_on', label: 'Abgenommen am', required: true, input: { type: 'date' } },
                        { name: 'accepted_by', label: 'Abgenommen durch', required: true, input: { maxLength: 120 } },
                    ]}
                    onClose={() => setDialog(null)}
                />
            )}
        </AppLayout>
    );
}
