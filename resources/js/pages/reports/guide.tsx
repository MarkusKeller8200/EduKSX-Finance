import AppLayout from '@/layouts/app-layout';
import { Alert, Card, CardContent, CardHeader, PageHeader, Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@eduksx/ui';

interface Props {
    groups: Record<string, string>;
    classes: Record<string, string>;
    functions: Record<string, string>;
    ict: { topic: string; account: string; note: string }[];
    threshold_chf: number;
}

function CodeTable({ label, rows }: { label: string; rows: [string, string][] }) {
    return (
        <Table scrollLabel={label}>
            <TableHeader>
                <TableRow>
                    <TableHead>Nummer</TableHead>
                    <TableHead>Bezeichnung</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {rows.map(([code, name]) => (
                    <TableRow key={code}>
                        <TableCell className="font-mono">{code}</TableCell>
                        <TableCell>{name}</TableCell>
                    </TableRow>
                ))}
            </TableBody>
        </Table>
    );
}

export default function Guide({ groups, classes, functions, ict, threshold_chf }: Props) {
    return (
        <AppLayout title="Kontierungshilfe" current="guide" breadcrumbs={[{ label: 'Auswertung HRM2' }, { label: 'Kontierungshilfe' }]}>
            <PageHeader
                title="Kontierungshilfe"
                description="Welche Ausgabe auf welches Konto gehört. Eine Kontonummer besteht aus Funktion, Sachkonto und Detailkonto."
            />
            <Alert
                variant="info"
                title={threshold_chf > 0 ? `Aktivierungsgrenze: CHF ${threshold_chf.toLocaleString('de-CH')}` : 'Aktivierungsgrenze nicht festgelegt'}
            >
                {threshold_chf > 0
                    ? 'Mehrjährig genutzte Anschaffungen ab diesem Betrag gehören in die Investitionsrechnung. Es zählen die Gesamtkosten eines Vorhabens.'
                    : 'Die Gemeinde legt fest, ab welchem Betrag eine Anschaffung in die Investitionsrechnung gehört. Einstellen lässt sich die Grenze in der Administration.'}
            </Alert>
            <Card>
                <CardHeader
                    title="ICT-Kosten"
                    description="Nach dem Merkblatt des Gemeindeamts Kanton Zürich. Massgebend ist der Kontenplan der Gemeinde."
                />
                <CardContent>
                    <Table scrollLabel="ICT-Kosten">
                        <TableHeader>
                            <TableRow>
                                <TableHead>Ausgabe</TableHead>
                                <TableHead>Sachkonto</TableHead>
                                <TableHead>Hinweis</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {ict.map((r) => (
                                <TableRow key={r.topic}>
                                    <TableCell>{r.topic}</TableCell>
                                    <TableCell className="font-mono">{r.account}</TableCell>
                                    <TableCell>{r.note}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>
            <div className="grid grid-cols-1 items-start gap-5 lg:grid-cols-2">
                <Card>
                    <CardHeader title="Sachgruppen" description="Die ersten zwei Stellen des Sachkontos" />
                    <CardContent className="grid gap-6">
                        {Object.entries(classes).map(([code, name]) => (
                            <section key={code}>
                                <h3 className="mb-2 font-medium">
                                    {code} {name}
                                </h3>
                                <CodeTable label={name} rows={Object.entries(groups).filter(([g]) => g.startsWith(code))} />
                            </section>
                        ))}
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader title="Funktionen der Bildung" description="Zugeordnet werden sie den Kostenstellen in der Administration." />
                    <CardContent>
                        <CodeTable label="Funktionen" rows={Object.entries(functions)} />
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
