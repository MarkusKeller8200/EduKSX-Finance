import AppLayout from '@/layouts/app-layout';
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
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { Download } from '@eduksx/ui/lucide';

interface Props {
    ledger: YearRef;
    repairs: { sheet: string; cell: string; before: string; after: string }[];
}

/** Liste der Formeln, die der Excel-Export ersetzt */
export default function LedgerRepairs({ ledger, repairs }: Props) {
    return (
        <AppLayout
            title={`Reparierte Formeln, ${ledger.title}`}
            current={`ledger-${ledger.id}`}
            breadcrumbs={[
                { label: 'Kostenkontrolle' },
                { label: String(ledger.year), href: `/rechnungskontrolle/${ledger.id}` },
                { label: 'Reparierte Formeln' },
            ]}
        >
            <PageHeader
                title="Reparierte Formeln"
                description={ledger.title}
                actions={
                    <a href={`/rechnungskontrolle/${ledger.id}/export`} className={buttonClasses()}>
                        <Download aria-hidden="true" /> Excel exportieren
                    </a>
                }
            />
            <Card>
                <CardHeader
                    title={repairs.length === 1 ? '1 Änderung' : `${repairs.length} Änderungen`}
                    description="Der Excel-Export ersetzt diese Zellen immer. So zeigt die Übersicht für jedes Konto dieselben Zahlen wie diese Anwendung. Zeilen der Übersicht ohne eigenes Blatt, etwa Abschreibungen, bleiben unverändert. Die gespeicherte Vorlage ändert sich nicht."
                />
                <CardContent>
                    <Table scrollLabel="Reparierte Zellen">
                        <TableHeader>
                            <TableRow>
                                <TableHead>Blatt</TableHead>
                                <TableHead>Zelle</TableHead>
                                <TableHead>Bisher</TableHead>
                                <TableHead>Neu</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {repairs.length === 0 && <TableEmpty colSpan={4}>Alle Formeln stimmen, der Export ändert keine.</TableEmpty>}
                            {repairs.map((r) => (
                                <TableRow key={`${r.sheet}!${r.cell}`}>
                                    <TableCell className="whitespace-nowrap">{r.sheet}</TableCell>
                                    <TableCell className="font-mono text-xs">{r.cell}</TableCell>
                                    <TableCell className="font-mono text-xs">{r.before === '' ? 'leer' : r.before}</TableCell>
                                    <TableCell className="font-mono text-xs">{r.after}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>
        </AppLayout>
    );
}
