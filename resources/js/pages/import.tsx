import { Findings } from '@/components/findings';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { date } from '@/lib/format';
import { type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { FileUp, LoaderCircle } from 'lucide-react';

interface Props {
    templates: { id: string; type: string; name: string; size: number; imported_at: string | null }[];
    max_kb: number;
}

export default function Import({ templates, max_kb }: Props) {
    const { flash } = usePage<SharedData>().props;
    const { data, setData, post, processing, errors, progress } = useForm<{ file: File | null; replace: boolean }>({ file: null, replace: false });
    const result = flash.import;

    return (
        <AppLayout breadcrumbs={[{ title: 'Übersicht', href: '/' }, { title: 'Excel importieren', href: '/import' }]}>
            <Head title="Excel importieren" />
            <Card>
                <CardHeader>
                    <CardTitle className="flex items-center gap-2">
                        <FileUp className="size-5" /> Excel importieren
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <form
                        className="max-w-xl space-y-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            post('/import', { forceFormData: true });
                        }}
                    >
                        <p className="text-muted-foreground text-sm">
                            Budgeteingabe (Blätter «Hilfstabelle» und je Kostenstelle) oder Rechnungskontrolle (Übersicht und Blätter «Kostenstelle.Konto»). Die Art wird erkannt. Die Datei bleibt unverändert als Vorlage für den Export gespeichert. Höchstens {Math.round(max_kb / 1024)} MB.
                        </p>
                        <div className="grid gap-2">
                            <Label htmlFor="file">Excel-Datei (.xlsx)</Label>
                            <Input id="file" type="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" onChange={(e) => setData('file', e.target.files?.[0] ?? null)} required />
                            <InputError message={errors.file} />
                        </div>
                        <div className="flex items-center gap-2">
                            <Checkbox id="replace" checked={data.replace} onCheckedChange={(v) => setData('replace', v === true)} />
                            <Label htmlFor="replace">Bestehendes Jahr ersetzen (Rechnungen und Budget dieses Jahres werden überschrieben)</Label>
                        </div>
                        <Button disabled={processing || !data.file}>
                            {processing && <LoaderCircle className="size-4 animate-spin" />}
                            Importieren
                        </Button>
                        {progress && <progress value={progress.percentage} max={100} className="w-full" />}
                    </form>
                </CardContent>
            </Card>

            {result && (
                <Card>
                    <CardHeader>
                        <CardTitle>
                            {result.type} {result.year} importiert
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-4 text-sm">
                        <p>
                            {Object.entries(result.counts)
                                .map(([k, v]) => `${v} ${k}`)
                                .join(' · ')}{' '}
                            —{' '}
                            <Link href={result.url} className="font-medium underline underline-offset-4">
                                ansehen
                            </Link>
                        </p>
                        <Findings findings={result.findings} />
                    </CardContent>
                </Card>
            )}

            {templates.length > 0 && (
                <Card>
                    <CardHeader>
                        <CardTitle>Importierte Vorlagen</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <ul className="divide-y text-sm">
                            {templates.map((t) => (
                                <li key={t.id} className="flex justify-between py-2">
                                    <span>
                                        {t.name} <span className="text-muted-foreground">· {t.type}</span>
                                    </span>
                                    <span className="text-muted-foreground">{date(t.imported_at)}</span>
                                </li>
                            ))}
                        </ul>
                    </CardContent>
                </Card>
            )}
        </AppLayout>
    );
}
