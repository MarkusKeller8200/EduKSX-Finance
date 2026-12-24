import { Amount, Metrics, StateBadge, UsageBar } from '@/components/finance';
import AppLayout from '@/layouts/app-layout';
import { chf, date, percent } from '@/lib/format';
import { type SharedData, type Summary, type YearRef } from '@/types';
import {
    buttonClasses,
    Card,
    CardContent,
    CardHeader,
    EmptyState,
    PageHeader,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { FileUp } from '@eduksx/ui/lucide';
import { Link, usePage } from '@inertiajs/react';

interface Props {
    ledgers: YearRef[];
    budgets: YearRef[];
    current: { ledger: YearRef; summary: Summary } | null;
}

export default function Dashboard({ ledgers, budgets, current }: Props) {
    const { auth } = usePage<SharedData>().props;
    const attention = (current?.summary.groups.flatMap((g) => g.accounts) ?? [])
        .filter((a) => ['over', 'unfunded', 'warning'].includes(a.state))
        .sort((a, b) => a.available_cents - b.available_cents);

    return (
        <AppLayout title="Übersicht" current="home">
            <PageHeader
                title="Übersicht"
                description={
                    current ? `${current.ledger.title}, Stand ${date(current.summary.forecast.as_of)}` : 'Budget und Kostenkontrolle nach HRM2'
                }
            />

            {ledgers.length === 0 && budgets.length === 0 && (
                <EmptyState
                    icon={<FileUp />}
                    title="Noch keine Daten"
                    description="Zuerst die bestehende Budgeteingabe und die Rechnungskontrolle aus Excel importieren. Die Dateien bleiben als Vorlage für den Export erhalten."
                    action={
                        auth.can.import && (
                            <Link href="/import" className={buttonClasses()}>
                                Excel importieren
                            </Link>
                        )
                    }
                />
            )}

            {current && (
                <>
                    <Metrics
                        items={[
                            { label: 'Kredit (Budget und Nachträge)', value: chf(current.summary.totals.credit_cents) },
                            { label: 'Ausgegeben', value: chf(current.summary.totals.effective_cents) },
                            { label: 'Verpflichtet, noch offen', value: chf(current.summary.totals.open_cents) },
                            { label: 'Verfügbar', value: <Amount cents={current.summary.totals.available_cents} /> },
                        ]}
                    />
                    <div className="grid grid-cols-1 items-start gap-5 xl:grid-cols-2">
                        <Card>
                            <CardHeader
                                title="Konten mit wenig Spielraum"
                                description={
                                    attention.length === 0
                                        ? 'Alle Konten sind im Rahmen.'
                                        : `${attention.length} ${attention.length === 1 ? 'Konto' : 'Konten'} nahe an oder über dem Kredit`
                                }
                            />
                            {attention.length > 0 && (
                                <CardContent>
                                    <Table scrollLabel="Konten mit wenig Spielraum">
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>Konto</TableHead>
                                                <TableHead>Stand</TableHead>
                                                <TableHead numeric>Verfügbar</TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {attention.slice(0, 10).map((a) => (
                                                <TableRow key={a.id}>
                                                    <TableCell>
                                                        <Link href={`/rechnungskontrolle/${current.ledger.id}/konten/${a.id}`}>
                                                            {a.number} {a.name}
                                                        </Link>
                                                    </TableCell>
                                                    <TableCell>
                                                        <StateBadge state={a.state} label={a.state_label} />
                                                    </TableCell>
                                                    <TableCell numeric>
                                                        <Amount cents={a.available_cents} />
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                </CardContent>
                            )}
                        </Card>
                        <Card>
                            <CardHeader
                                title="Kostenstellen"
                                description={`Hochrechnung auf Jahresende: ${chf(current.summary.forecast.projected_cents, true)} (${percent(current.summary.totals.usage)} des Budgets ausgegeben)`}
                            />
                            <CardContent className="grid gap-4">
                                {current.summary.groups.map((g) => (
                                    <div key={g.cost_center.id}>
                                        <div className="mb-1 flex justify-between gap-3 text-sm">
                                            <span className="font-medium">
                                                {g.cost_center.code} {g.cost_center.short_name}
                                            </span>
                                            <span className="text-muted-foreground">
                                                verfügbar <Amount cents={g.available_cents} />
                                            </span>
                                        </div>
                                        <UsageBar
                                            usage={
                                                g.budget_cents + g.supplement_cents > 0
                                                    ? (g.effective_cents + g.open_cents) / (g.budget_cents + g.supplement_cents)
                                                    : null
                                            }
                                        />
                                    </div>
                                ))}
                            </CardContent>
                        </Card>
                    </div>
                </>
            )}
        </AppLayout>
    );
}
