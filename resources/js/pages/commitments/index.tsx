import { Amount, StateBadge, UsageBar } from '@/components/finance';
import { DECISION_FIELDS, FormDialog, MONEY_INPUT, type FormField } from '@/components/form-dialog';
import AppLayout from '@/layouts/app-layout';
import { chf, date } from '@/lib/format';
import { type Commitment, type CommitmentControl, type SharedData } from '@/types';
import {
    Badge,
    Button,
    Card,
    CardContent,
    EmptyState,
    NativeSelect,
    PageHeader,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
    todayIso,
} from '@eduksx/ui';
import { Landmark, Plus } from '@eduksx/ui/lucide';
import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';

export const CREDIT_TYPES = { object: 'Objektkredit', framework: 'Rahmenkredit' } as const;
export const EXPENSE_KINDS = { new: 'Neue Ausgabe', tied: 'Gebundene Ausgabe' } as const;

const select = (options: Record<string, string>): FormField['render'] =>
    function Select(value, set) {
        return (
            <NativeSelect value={value} onChange={(e) => set(e.target.value)}>
                {Object.entries(options).map(([key, label]) => (
                    <option key={key} value={key}>
                        {label}
                    </option>
                ))}
            </NativeSelect>
        );
    };

export const COMMITMENT_FIELDS: FormField[] = [
    { name: 'number', label: 'Kreditnummer', required: true, input: { maxLength: 40 } },
    { name: 'name', label: 'Vorhaben', required: true, input: { maxLength: 200 } },
    {
        name: 'credit_type',
        label: 'Art',
        required: true,
        hint: 'Objektkredit für ein einzelnes Vorhaben, Rahmenkredit für ein Programm',
        render: select(CREDIT_TYPES),
    },
    { name: 'expense_kind', label: 'Ausgabe', required: true, render: select(EXPENSE_KINDS) },
    { name: 'gross', label: 'Kredit brutto (CHF)', required: true, input: MONEY_INPUT },
    { name: 'contributions', label: 'Zugesicherte Beiträge Dritter (CHF)', hint: 'Zur Information. Der Kredit gilt brutto.', input: MONEY_INPUT },
    { name: 'prior_expense', label: 'Ausgaben vor der Erfassung hier (CHF)', input: MONEY_INPUT },
    { name: 'prior_income', label: 'Einnahmen vor der Erfassung hier (CHF)', input: MONEY_INPUT },
    ...DECISION_FIELDS,
    { name: 'note', label: 'Bemerkung', long: true },
];

export default function Commitments({ credits }: { credits: (Commitment & { control: CommitmentControl })[] }) {
    const { can } = usePage<SharedData>().props.auth;
    const [creating, setCreating] = useState(false);
    const create = can.credits && (
        <Button icon={<Plus />} onClick={() => setCreating(true)}>
            Kredit erfassen
        </Button>
    );
    return (
        <AppLayout title="Verpflichtungskredite" current="commitments">
            <PageHeader
                title="Verpflichtungskredite"
                description="Kredite für Vorhaben über mehrere Jahre, mit Zusatzkrediten und Abrechnung"
                actions={credits.length > 0 && create}
            />
            {credits.length === 0 ? (
                <EmptyState
                    icon={<Landmark />}
                    title="Noch keine Verpflichtungskredite"
                    description="Ein Verpflichtungskredit braucht es, wenn ein Vorhaben über das Budgetjahr hinaus Ausgaben auslöst."
                    action={create}
                />
            ) : (
                <Card>
                    <CardContent className="pt-5">
                        <Table scrollLabel="Verpflichtungskredite">
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Vorhaben</TableHead>
                                    <TableHead>Stand</TableHead>
                                    <TableHead numeric>Kredit</TableHead>
                                    <TableHead numeric>Ausgegeben</TableHead>
                                    <TableHead numeric>Offen</TableHead>
                                    <TableHead numeric>Verfügbar</TableHead>
                                    <TableHead>Ausgeschöpft</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {credits.map((c) => (
                                    <TableRow key={c.id}>
                                        <TableCell className="min-w-56">
                                            <Link href={`/verpflichtungskredite/${c.id}`}>{c.name}</Link>
                                            <div className="text-muted-foreground text-xs">
                                                {c.number}, {CREDIT_TYPES[c.credit_type]}, beschlossen {date(c.decided_on)}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            {c.status === 'settled' ? (
                                                <Badge variant="secondary">{c.accepted_on ? 'Abgenommen' : 'Abgerechnet'}</Badge>
                                            ) : (
                                                <StateBadge state={c.control.state} label={c.control.state_label} />
                                            )}
                                        </TableCell>
                                        <TableCell numeric>{chf(c.control.limit_cents)}</TableCell>
                                        <TableCell numeric>{chf(c.control.expense_cents)}</TableCell>
                                        <TableCell numeric>{chf(c.control.open_cents)}</TableCell>
                                        <TableCell numeric>
                                            <Amount cents={c.control.available_cents} />
                                        </TableCell>
                                        <TableCell>
                                            <UsageBar usage={c.control.usage} state={c.control.state} />
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            )}
            {creating && (
                <FormDialog
                    title="Verpflichtungskredit erfassen"
                    submitLabel="Erfassen"
                    url="/verpflichtungskredite"
                    initial={{
                        number: '',
                        name: '',
                        credit_type: 'object',
                        expense_kind: 'new',
                        gross: '',
                        contributions: '',
                        prior_expense: '',
                        prior_income: '',
                        decided_on: todayIso(),
                        decided_by: '',
                        decision_ref: '',
                        note: '',
                    }}
                    fields={COMMITMENT_FIELDS}
                    onClose={() => setCreating(false)}
                />
            )}
        </AppLayout>
    );
}
