import { Amount } from '@/components/finance';
import { Findings } from '@/components/findings';
import { DECISION_FIELDS, FormDialog } from '@/components/form-dialog';
import AppLayout from '@/layouts/app-layout';
import { chf, date, percent } from '@/lib/format';
import { type Finding, type SharedData } from '@/types';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    buttonClasses,
    Card,
    CardContent,
    CardHeader,
    IconButton,
    PageHeader,
    Table,
    TableBody,
    TableCell,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
    todayIso,
} from '@eduksx/ui';
import { Download, Gavel, Pencil, Send, Undo2 } from '@eduksx/ui/lucide';
import { Link, router, usePage } from '@inertiajs/react';
import { Fragment, useMemo, useState } from 'react';

export interface BudgetInfo {
    id: string;
    year: number;
    title: string;
    status: 'draft' | 'submitted' | 'approved';
    status_label: string;
    decided_on: string | null;
    decided_by: string | null;
    decision_ref: string | null;
    lock_version: number;
}

interface Row {
    id: string;
    code: string;
    name: string;
    amounts: Record<string, number>;
    total_cents: number;
    previous_total_cents: number;
    position_count: number;
    reason: string | null;
    account_group: string;
    account_group_name: string;
}

interface Props {
    budget: BudgetInfo;
    overview: { cost_centers: { id: string; code: string; name: string; short_name: string }[]; accounts: Row[]; totals: Record<string, number> };
    template: { original_name: string; findings: Finding[] | null; created_at: string } | null;
}

export const BUDGET_VARIANT = { draft: 'secondary', submitted: 'info', approved: 'success' } as const;

const sum = (rows: Row[], pick: (r: Row) => number) => rows.reduce((s, r) => s + pick(r), 0);

export default function BudgetShow({ budget, overview, template }: Props) {
    const { can } = usePage<SharedData>().props.auth;
    const [dialog, setDialog] = useState<'submit' | 'withdraw' | 'approve' | 'revoke' | null>(null);
    const [reason, setReason] = useState<Row | null>(null);
    const centers = overview.cost_centers;
    const groups = useMemo(() => {
        const map = new Map<string, Row[]>();
        for (const row of overview.accounts) map.set(row.account_group, [...(map.get(row.account_group) ?? []), row]);
        return [...map.entries()];
    }, [overview.accounts]);
    const act = (path: string, method: 'post' | 'delete' = 'post') =>
        router.visit(`/budget/${budget.id}/${path}`, {
            method,
            data: { lock_version: budget.lock_version },
            preserveScroll: true,
            onFinish: () => setDialog(null),
        });
    const unexplained = overview.accounts.filter(
        (r) => !r.reason && r.previous_total_cents > 0 && Math.abs(r.total_cents - r.previous_total_cents) / r.previous_total_cents > 0.1,
    ).length;

    const amounts = (rows: Row[]) => {
        const total = sum(rows, (r) => r.total_cents);
        const previous = sum(rows, (r) => r.previous_total_cents);
        return (
            <>
                {centers.map((c) => (
                    <TableCell key={c.id} numeric>
                        {chf(sum(rows, (r) => r.amounts[c.id] ?? 0))}
                    </TableCell>
                ))}
                <TableCell numeric>{chf(total)}</TableCell>
                <TableCell numeric>{chf(previous)}</TableCell>
                <TableCell numeric>
                    {chf(total - previous)}
                    <div className="text-muted-foreground text-xs">{previous === 0 ? '' : percent((total - previous) / previous)}</div>
                </TableCell>
                <TableCell />
            </>
        );
    };

    return (
        <AppLayout title={budget.title} current={`budget-${budget.id}`} breadcrumbs={[{ label: 'Budget' }, { label: String(budget.year) }]}>
            <PageHeader
                title={budget.title}
                description={
                    <span className="flex flex-wrap items-center gap-2">
                        <Badge variant={BUDGET_VARIANT[budget.status]}>{budget.status_label}</Badge>
                        {budget.decided_on &&
                            `Beschluss vom ${date(budget.decided_on)}, ${budget.decided_by}${budget.decision_ref ? `, Nr. ${budget.decision_ref}` : ''}`}
                    </span>
                }
                actions={
                    <>
                        {can.write && budget.status === 'draft' && (
                            <Button icon={<Send />} onClick={() => setDialog('submit')}>
                                Einreichen
                            </Button>
                        )}
                        {can.write && budget.status === 'submitted' && (
                            <Button variant="outline" icon={<Undo2 />} onClick={() => setDialog('withdraw')}>
                                Überarbeiten
                            </Button>
                        )}
                        {can.credits && budget.status === 'submitted' && (
                            <Button icon={<Gavel />} onClick={() => setDialog('approve')}>
                                Beschluss erfassen
                            </Button>
                        )}
                        {can.credits && budget.status === 'approved' && (
                            <Button variant="outline" icon={<Undo2 />} onClick={() => setDialog('revoke')}>
                                Beschluss zurücknehmen
                            </Button>
                        )}
                        {template && (
                            <a href={`/budget/${budget.id}/export`} className={buttonClasses({ variant: 'outline' })}>
                                <Download aria-hidden="true" /> Excel exportieren
                            </a>
                        )}
                    </>
                }
            />

            {budget.status !== 'approved' && unexplained > 0 && (
                <Alert variant="info">
                    {unexplained} {unexplained === 1 ? 'Konto weicht' : 'Konten weichen'} mehr als 10 % vom Vorjahresbudget ab und{' '}
                    {unexplained === 1 ? 'hat' : 'haben'} noch keine Begründung.
                </Alert>
            )}

            <Card>
                <CardHeader title="Budget nach Sachgruppen" description="Beträge in CHF, verglichen mit dem Vorjahresbudget" />
                <CardContent>
                    <Table scrollLabel={budget.title}>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Konto</TableHead>
                                <TableHead>Bezeichnung</TableHead>
                                {centers.map((c) => (
                                    <TableHead key={c.id} numeric>
                                        {c.code} {c.short_name}
                                    </TableHead>
                                ))}
                                <TableHead numeric>Total {budget.year}</TableHead>
                                <TableHead numeric>Budget {budget.year - 1}</TableHead>
                                <TableHead numeric>Abweichung</TableHead>
                                <TableHead>Begründung</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {groups.map(([code, rows]) => (
                                <Fragment key={code}>
                                    <TableRow className="bg-muted/50 font-medium">
                                        <TableCell>{code}</TableCell>
                                        <TableCell>{rows[0].account_group_name}</TableCell>
                                        {amounts(rows)}
                                    </TableRow>
                                    {rows.map((r) => (
                                        <TableRow key={r.id}>
                                            <TableCell className="font-mono text-xs">{r.code}</TableCell>
                                            <TableCell>
                                                <Link href={`/budget/${budget.id}/konten/${r.id}`}>{r.name}</Link>
                                                <span className="text-muted-foreground ml-1 text-xs">
                                                    {r.position_count} {r.position_count === 1 ? 'Position' : 'Positionen'}
                                                </span>
                                            </TableCell>
                                            {centers.map((c) => (
                                                <TableCell key={c.id} numeric>
                                                    {chf(r.amounts[c.id] ?? 0)}
                                                </TableCell>
                                            ))}
                                            <TableCell numeric className="font-medium">
                                                {chf(r.total_cents)}
                                            </TableCell>
                                            <TableCell numeric>{chf(r.previous_total_cents)}</TableCell>
                                            <TableCell numeric>
                                                <Amount cents={r.total_cents - r.previous_total_cents} className="text-inherit" />
                                                <div className="text-muted-foreground text-xs">
                                                    {r.previous_total_cents === 0
                                                        ? r.total_cents === 0
                                                            ? ''
                                                            : 'neu'
                                                        : percent((r.total_cents - r.previous_total_cents) / r.previous_total_cents)}
                                                </div>
                                            </TableCell>
                                            <TableCell className="min-w-40">
                                                <span className="flex items-start justify-between gap-1">
                                                    <span>{r.reason}</span>
                                                    {can.write && budget.status !== 'approved' && (
                                                        <IconButton
                                                            size="icon-sm"
                                                            variant="ghost"
                                                            label={`Abweichung bei ${r.code} begründen`}
                                                            icon={<Pencil />}
                                                            onClick={() => setReason(r)}
                                                        />
                                                    )}
                                                </span>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </Fragment>
                            ))}
                        </TableBody>
                        <TableFooter>
                            <TableRow>
                                <TableCell colSpan={2}>Total</TableCell>
                                {amounts(overview.accounts)}
                            </TableRow>
                        </TableFooter>
                    </Table>
                </CardContent>
            </Card>

            {template && (
                <Card>
                    <CardHeader
                        title="Excel-Vorlage"
                        description={`${template.original_name}, importiert ${date(template.created_at)}. Blätter, Kommentare und Formate bleiben beim Export erhalten; neue Positionen kommen als Zeilen mit passenden Formeln dazu.`}
                    />
                    <CardContent>
                        <Findings findings={template.findings ?? []} />
                    </CardContent>
                </Card>
            )}

            <AlertDialog
                open={dialog === 'submit'}
                onOpenChange={() => setDialog(null)}
                title={`Budget ${budget.year} einreichen?`}
                description="Die Beträge sind danach gesperrt. Bis zum Beschluss lässt sich das Budget zur Überarbeitung zurücknehmen."
                confirmLabel="Einreichen"
                tone="default"
                onConfirm={() => act('einreichen')}
            />
            <AlertDialog
                open={dialog === 'withdraw'}
                onOpenChange={() => setDialog(null)}
                title={`Budget ${budget.year} überarbeiten?`}
                description="Das Budget ist danach wieder ein Entwurf und muss neu eingereicht werden."
                confirmLabel="Überarbeiten"
                tone="default"
                onConfirm={() => act('zuruecknehmen')}
            />
            <AlertDialog
                open={dialog === 'revoke'}
                onOpenChange={() => setDialog(null)}
                title="Beschluss zurücknehmen?"
                description="Nur für irrtümlich erfasste Beschlüsse. Das Budget gilt danach wieder als eingereicht."
                confirmLabel="Zurücknehmen"
                onConfirm={() => act('beschluss', 'delete')}
            />
            {dialog === 'approve' && (
                <FormDialog
                    title={`Beschluss zum Budget ${budget.year}`}
                    description="Danach sind die Budgetkredite fest und stehen in der Kostenkontrolle dieses Jahres. Zusätzliche Mittel brauchen einen Nachtragskredit."
                    submitLabel="Beschluss erfassen"
                    url={`/budget/${budget.id}/beschluss`}
                    initial={{ decided_on: todayIso(), decided_by: '', decision_ref: '', lock_version: budget.lock_version }}
                    fields={DECISION_FIELDS}
                    onClose={() => setDialog(null)}
                />
            )}
            {reason && (
                <FormDialog
                    title={`Abweichung begründen: ${reason.code} ${reason.name}`}
                    description={`Budget ${budget.year}: ${chf(reason.total_cents, true)}, Vorjahr: ${chf(reason.previous_total_cents, true)}`}
                    submitLabel="Speichern"
                    method="put"
                    url={`/budget/${budget.id}/konten/${reason.id}/begruendung`}
                    initial={{ reason: reason.reason ?? '' }}
                    fields={[{ name: 'reason', label: 'Begründung', long: true, hint: 'Leer lassen, um die Begründung zu entfernen' }]}
                    onClose={() => setReason(null)}
                />
            )}
        </AppLayout>
    );
}
