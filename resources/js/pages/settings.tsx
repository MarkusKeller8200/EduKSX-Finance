import AppearanceTabs from '@/components/appearance-tabs';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/react';

const roleLabels: Record<string, string> = { reader: 'Lesen', editor: 'Bearbeiten', admin: 'Verwalten' };

export default function Settings({ roles }: { roles: string[] }) {
    const { auth } = usePage<SharedData>().props;
    const { data, setData, put, processing, errors, reset } = useForm({ current_password: '', password: '', password_confirmation: '' });
    return (
        <AppLayout breadcrumbs={[{ title: 'Einstellungen', href: '/einstellungen' }]}>
            <Head title="Einstellungen" />
            <div className="grid gap-4 md:grid-cols-2">
                <Card>
                    <CardHeader>
                        <CardTitle>Konto</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-1 text-sm">
                        <p className="font-medium">{auth.user.name}</p>
                        <p className="text-muted-foreground">{auth.user.email}</p>
                        <p>Rollen: {roles.map((r) => roleLabels[r] ?? r).join(', ') || '–'}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader>
                        <CardTitle>Darstellung</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <AppearanceTabs />
                    </CardContent>
                </Card>
                <Card>
                    <CardHeader>
                        <CardTitle>Passwort ändern</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form
                            className="space-y-3"
                            onSubmit={(e) => {
                                e.preventDefault();
                                put('/einstellungen/passwort', { preserveScroll: true, onSuccess: () => reset() });
                            }}
                        >
                            {(['current_password', 'password', 'password_confirmation'] as const).map((f) => (
                                <div key={f} className="grid gap-1.5">
                                    <Label htmlFor={f}>{{ current_password: 'Aktuelles Passwort', password: 'Neues Passwort (mind. 12 Zeichen)', password_confirmation: 'Neues Passwort bestätigen' }[f]}</Label>
                                    <Input id={f} type="password" value={data[f]} onChange={(e) => setData(f, e.target.value)} autoComplete={f === 'current_password' ? 'current-password' : 'new-password'} />
                                    <InputError message={errors[f]} />
                                </div>
                            ))}
                            <Button disabled={processing}>Speichern</Button>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
