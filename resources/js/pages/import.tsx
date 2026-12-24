import { Findings } from '@/components/findings';
import AppLayout from '@/layouts/app-layout';
import { date } from '@/lib/format';
import { type SharedData } from '@/types';
import {
    Button,
    Card,
    CardContent,
    CardHeader,
    Checkbox,
    FieldError,
    FileDrop,
    PageHeader,
    Progress,
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { Link, useForm, usePage } from '@inertiajs/react';

interface Props {
    templates: { id: string; type: string; name: string; imported_at: string | null }[];
    max_kb: number;
}

export default function Import({ templates, max_kb }: Props) {
    const { flash } = usePage<SharedData>().props;
    const { data, setData, post, processing, errors, progress, reset } = useForm<{ file: File | null; replace: boolean }>({
        file: null,
        replace: false,
    });
    const result = flash.import;

    return (
        <AppLayout title="Importieren" current="import">
            <PageHeader
                title="Importieren"
                description="Budgeteingabe oder Rechnungskontrolle aus Excel, Budget oder Jahresrechnung der Schulgemeinde aus dem PDF. Die Art wird erkannt, die Datei bleibt unverändert gespeichert."
            />
            <Card>
                <CardContent className="pt-5">
                    <form
                        className="grid max-w-2xl gap-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            post('/import', { forceFormData: true, onSuccess: () => reset() });
                        }}
                    >
                        <FileDrop
                            label="Excel-Datei (.xlsx) oder PDF hierher ziehen oder auswählen"
                            files={data.file ? [data.file] : []}
                            onFilesChange={(files) => setData('file', files[0] ?? null)}
                            accept=".xlsx,.pdf"
                            typeLabel="Excel (.xlsx) oder PDF"
                            maxSize={max_kb * 1024}
                            multiple={false}
                        />
                        {errors.file && <FieldError>{errors.file}</FieldError>}
                        <Checkbox
                            label="Bestehendes Jahr ersetzen"
                            hint="Überschreibt die Daten dieses Jahres samt Änderungen. Gesperrt, sobald das Budget eingereicht ist oder Kredite erfasst sind."
                            checked={data.replace}
                            onChange={(e) => setData('replace', e.target.checked)}
                        />
                        {progress && <Progress label="Datei hochladen" value={progress.percentage} />}
                        <div>
                            <Button type="submit" loading={processing} disabled={!data.file}>
                                Importieren
                            </Button>
                        </div>
                    </form>
                </CardContent>
            </Card>

            {result && (
                <Card>
                    <CardHeader title={`${result.type} ${result.year} importiert`} action={<Link href={result.url}>Ansehen</Link>} />
                    <CardContent className="grid gap-4 text-sm">
                        <p>
                            {Object.entries(result.counts)
                                .map(([k, v]) => `${v} ${k}`)
                                .join(' · ')}
                        </p>
                        <Findings findings={result.findings} title="Prüfung der Datei" />
                    </CardContent>
                </Card>
            )}

            {templates.length > 0 && (
                <Card>
                    <CardHeader title="Importierte Dateien" />
                    <CardContent>
                        <Table scrollLabel="Importierte Dateien">
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Datei</TableHead>
                                    <TableHead>Art</TableHead>
                                    <TableHead>Importiert</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {templates.map((t) => (
                                    <TableRow key={t.id}>
                                        <TableCell>{t.name}</TableCell>
                                        <TableCell>{t.type}</TableCell>
                                        <TableCell>{date(t.imported_at)}</TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            )}
        </AppLayout>
    );
}
