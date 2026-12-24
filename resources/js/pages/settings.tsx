import { Facts } from '@/components/finance';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { Alert, Badge, Button, buttonClasses, Card, CardContent, CardHeader, Field, Input, PageHeader } from '@eduksx/ui';
import { Link, useForm, usePage } from '@inertiajs/react';

interface Props {
    role: string;
    second_factor: boolean;
    one_time_password: boolean;
    password_min: number;
}

export default function Settings({ role, second_factor, one_time_password, password_min }: Props) {
    const { auth } = usePage<SharedData>().props;
    const { data, setData, put, processing, errors, reset } = useForm({ current_password: '', password: '', password_confirmation: '' });
    const field = (name: keyof typeof data, label: string, hint?: string) => (
        <Field label={label} hint={hint} error={errors[name]} required>
            <Input
                type="password"
                value={data[name]}
                onChange={(e) => setData(name, e.target.value)}
                autoComplete={name === 'current_password' ? 'current-password' : 'new-password'}
            />
        </Field>
    );
    return (
        <AppLayout title="Mein Konto">
            <PageHeader title="Mein Konto" />
            {one_time_password && (
                <Alert variant="warning" title="Bitte zuerst ein eigenes Passwort setzen">
                    Das Einmalpasswort gilt nur für die erste Anmeldung. Danach sind alle Seiten offen.
                </Alert>
            )}
            <div className="grid grid-cols-1 items-start gap-5 lg:grid-cols-2">
                <Card>
                    <CardHeader title="Angaben" />
                    <CardContent className="grid gap-5">
                        <Facts
                            items={[
                                ['Name', auth.user?.name],
                                ['E-Mail', auth.user?.email],
                                ['Rolle', role],
                                [
                                    'Zweiter Faktor',
                                    second_factor ? (
                                        <Badge variant="success">Eingerichtet</Badge>
                                    ) : (
                                        <Badge variant="warning">Nicht eingerichtet</Badge>
                                    ),
                                ],
                            ]}
                        />
                        <div>
                            <Link href="/einstellungen/zwei-faktor" className={buttonClasses({ variant: 'outline' })}>
                                {second_factor ? 'Zweiten Faktor ansehen' : 'Zweiten Faktor einrichten'}
                            </Link>
                        </div>
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader title="Passwort ändern" description="Andere angemeldete Geräte werden danach abgemeldet." />
                    <CardContent>
                        <form
                            className="grid gap-4"
                            onSubmit={(e) => {
                                e.preventDefault();
                                put('/einstellungen/passwort', { preserveScroll: true, onSuccess: () => reset() });
                            }}
                        >
                            {field('current_password', one_time_password ? 'Einmalpasswort' : 'Aktuelles Passwort')}
                            {field('password', 'Neues Passwort', `Mindestens ${password_min} Zeichen`)}
                            {field('password_confirmation', 'Neues Passwort bestätigen')}
                            <div>
                                <Button type="submit" loading={processing}>
                                    Passwort speichern
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
