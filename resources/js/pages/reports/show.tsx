import { Amount } from '@/components/finance';
import AppLayout from '@/layouts/app-layout';
import { chf } from '@/lib/format';
import { type YearRef } from '@/types';
import {
    buttonClasses,
    Card,
    CardContent,
    CardHeader,
    PageHeader,
    Table,
    TableBody,
    TableCell,
    TableEmpty,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { Download } from '@eduksx/ui/lucide';
import { Link } from '@inertiajs/react';
import { Fragment } from 'react';

interface Amounts {
    budget_cents: number;
    supplement_cents: number;
    credit_cents: number;
    actual_cents: number;
    open_cents: number;
    available_cents: number;
    previous_cents: number;
}

interface Section extends Amounts {
    key: string;
    label: string;
    groups: (Amounts & { key: string; label: string; rows: (Amounts & { id: string | null; number: string; name: string })[] })[];
}

interface Props {
    ledger: YearRef;
    dimensions: Record<string, string>;
    report: { dimension: string; has_previous: boolean; sections: Section[]; totals: (Amounts & { label: string })[] };
}

function Cells({ a, previous }: { a: Amounts; previous: boolean }) {
    return (
        <>
            <TableCell numeric>{chf(a.budget_cents)}</TableCell>
            <TableCell numeric>{chf(a.supplement_cents)}</TableCell>
            <TableCell numeric>{chf(a.actual_cents)}</TableCell>
            <TableCell numeric>{chf(a.open_cents)}</TableCell>
            <TableCell numeric>
                <Amount cents={a.available_cents} />
            </TableCell>
            {previous && <TableCell numeric>{chf(a.previous_cents)}</TableCell>}
        </>
    );
}

export default function Report({ ledger, dimensions, report }: Props) {
    const columns = report.has_previous ? 7 : 6;
    return (
        <AppLayout
            title={`Auswertung ${ledger.year}`}
            current={`report-${ledger.id}`}
            breadcrumbs={[{ label: 'Auswertung HRM2' }, { label: String(ledger.year) }]}
        >
            <PageHeader
                title={`Auswertung nach HRM2, ${ledger.year}`}
                description="Aufwand und Ertrag stehen brutto, also ohne Verrechnung. Beträge in CHF."
                actions={
                    <a href={`/auswertung/${ledger.id}/export`} className={buttonClasses()}>
                        <Download aria-hidden="true" /> Excel exportieren
                    </a>
                }
            />
            <nav aria-label="Gliederung" className="no-print flex flex-wrap gap-2">
                {Object.entries(dimensions).map(([key, label]) => (
                    <Link
                        key={key}
                        href={`/auswertung/${ledger.id}?gliederung=${key}`}
                        aria-current={report.dimension === key ? 'page' : undefined}
                        preserveScroll
                        className={buttonClasses({ variant: report.dimension === key ? 'default' : 'outline', size: 'sm' })}
                    >
                        {label}
                    </Link>
                ))}
            </nav>
            <Card>
                <CardHeader
                    title={`Gegliedert nach ${dimensions[report.dimension]}`}
                    description="Abweichung: Kredit abzüglich Rechnung und offener Verpflichtungen"
                />
                <CardContent>
                    <Table scrollLabel="Auswertung">
                        <TableHeader>
                            <TableRow>
                                <TableHead>Konto</TableHead>
                                <TableHead numeric>Budget</TableHead>
                                <TableHead numeric>Nachträge</TableHead>
                                <TableHead numeric>Rechnung</TableHead>
                                <TableHead numeric>Offen</TableHead>
                                <TableHead numeric>Abweichung</TableHead>
                                {report.has_previous && <TableHead numeric>Rechnung {ledger.year - 1}</TableHead>}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {report.sections.length === 0 && <TableEmpty colSpan={columns}>Dieses Jahr hat noch keine Konten.</TableEmpty>}
                            {report.sections.map((s) => (
                                <Fragment key={s.key}>
                                    <TableRow className="bg-muted font-semibold">
                                        <TableCell>{s.label}</TableCell>
                                        <Cells a={s} previous={report.has_previous} />
                                    </TableRow>
                                    {s.groups.map((g) => (
                                        <Fragment key={g.key}>
                                            <TableRow className="font-medium">
                                                <TableCell className="pl-6">{g.label}</TableCell>
                                                <Cells a={g} previous={report.has_previous} />
                                            </TableRow>
                                            {g.rows.map((r) => (
                                                <TableRow key={r.number}>
                                                    <TableCell className="min-w-64 pl-10">
                                                        {r.id ? (
                                                            <Link href={`/rechnungskontrolle/${ledger.id}/konten/${r.id}`}>{r.name}</Link>
                                                        ) : (
                                                            r.name
                                                        )}{' '}
                                                        <span className="text-muted-foreground font-mono text-xs">{r.number}</span>
                                                    </TableCell>
                                                    <Cells a={r} previous={report.has_previous} />
                                                </TableRow>
                                            ))}
                                        </Fragment>
                                    ))}
                                </Fragment>
                            ))}
                        </TableBody>
                        <TableFooter>
                            {report.totals.map((t) => (
                                <TableRow key={t.label}>
                                    <TableCell>{t.label}</TableCell>
                                    <Cells a={t} previous={report.has_previous} />
                                </TableRow>
                            ))}
                        </TableFooter>
                    </Table>
                </CardContent>
            </Card>
        </AppLayout>
    );
}
