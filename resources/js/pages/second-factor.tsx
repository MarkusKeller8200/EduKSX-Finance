import AppLayout from '@/layouts/app-layout';
import { Alert, Button, Card, CardContent, CardHeader, CopyField, Field, Input, PageHeader } from '@eduksx/ui';
import { Link, useForm } from '@inertiajs/react';
import qrcode from 'qrcode-generator';
import { useMemo } from 'react';

interface Props {
    enabled: boolean;
    secret: string | null;
    uri: string | null;
    recovery_codes: string[] | null;
    recovery_left: number;
}

/** QR-Code als SVG im Browser erzeugt: Das Geheimnis verlässt die Anwendung nicht. */
function QrCode({ value }: { value: string }) {
    const { path, size } = useMemo(() => {
        const qr = qrcode(0, 'M');
        qr.addData(value);
        qr.make();
        const count = qr.getModuleCount();
        let d = '';
        for (let y = 0; y < count; y++) for (let x = 0; x < count; x++) if (qr.isDark(y, x)) d += `M${x + 4} ${y + 4}h1v1h-1z`;
        return { path: d, size: count + 8 };
    }, [value]);
    return (
        <svg viewBox={`0 0 ${size} ${size}`} className="size-52 rounded-md border bg-white" role="img" aria-label="QR-Code für die Authenticator-App">
            <path d={path} fill="black" />
        </svg>
    );
}

export default function SecondFactor({ enabled, secret, uri, recovery_codes, recovery_left }: Props) {
    const begin = useForm({ current_password: '' });
    const confirm = useForm({ code: '' });
    return (
        <AppLayout title="Zweiter Faktor" breadcrumbs={[{ label: 'Mein Konto', href: '/einstellungen' }, { label: 'Zweiter Faktor' }]}>
            <PageHeader
                title="Zweiter Faktor"
                description="Beim Anmelden braucht es zusätzlich einen Code aus einer Authenticator-App. Für die Administration ist er Pflicht."
            />

            {recovery_codes && (
                <Card>
                    <CardHeader
                        title="Wiederherstellungscodes"
                        description="Jeder Code gilt einmal, falls das Gerät fehlt. Sie sind nur jetzt sichtbar: ausdrucken oder im Passwort-Manager ablegen."
                    />
                    <CardContent className="grid gap-4">
                        <ul className="grid max-w-md grid-cols-2 gap-2 font-mono text-sm">
                            {recovery_codes.map((c) => (
                                <li key={c} className="bg-muted rounded px-3 py-2">
                                    {c}
                                </li>
                            ))}
                        </ul>
                        <div>
                            <Button variant="outline" onClick={() => void navigator.clipboard.writeText(recovery_codes.join('\n'))}>
                                Codes kopieren
                            </Button>
                        </div>
                    </CardContent>
                </Card>
            )}

            {enabled ? (
                <Alert variant="success" title="Der zweite Faktor ist eingerichtet.">
                    Noch {recovery_left} Wiederherstellungscodes übrig. Bei einem neuen Gerät setzt eine andere Person mit der Rolle «Verwalten» den
                    zweiten Faktor zurück. <Link href="/">Zur Übersicht</Link>
                </Alert>
            ) : secret && uri ? (
                <Card>
                    <CardHeader title="App verbinden" description="Den QR-Code mit der Authenticator-App lesen und den angezeigten Code eingeben." />
                    <CardContent className="grid gap-6 md:grid-cols-[auto_1fr]">
                        <QrCode value={uri} />
                        <form
                            className="grid max-w-md content-start gap-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                confirm.post('/einstellungen/zwei-faktor/bestaetigen', { onSuccess: () => confirm.reset() });
                            }}
                        >
                            <Field label="Schlüssel, falls der QR-Code nicht lesbar ist">
                                <CopyField value={secret} />
                            </Field>
                            <Field label="Code aus der App" error={confirm.errors.code} required>
                                <Input
                                    inputMode="numeric"
                                    autoComplete="one-time-code"
                                    maxLength={6}
                                    value={confirm.data.code}
                                    onChange={(e) => confirm.setData('code', e.target.value)}
                                />
                            </Field>
                            <div>
                                <Button type="submit" loading={confirm.processing}>
                                    Bestätigen
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            ) : (
                <Card>
                    <CardHeader title="Einrichten" description="Zuerst das aktuelle Passwort bestätigen." />
                    <CardContent>
                        <form
                            className="grid max-w-md gap-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                begin.post('/einstellungen/zwei-faktor', { onSuccess: () => begin.reset() });
                            }}
                        >
                            <Field label="Aktuelles Passwort" error={begin.errors.current_password} required>
                                <Input
                                    type="password"
                                    autoComplete="current-password"
                                    value={begin.data.current_password}
                                    onChange={(e) => begin.setData('current_password', e.target.value)}
                                />
                            </Field>
                            <div>
                                <Button type="submit" loading={begin.processing}>
                                    Einrichtung starten
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            )}
        </AppLayout>
    );
}
