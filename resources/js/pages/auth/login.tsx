import { type SharedData } from '@/types';
import { Alert, AuthLayout, LoginForm } from '@eduksx/ui';
import { Head, router, usePage } from '@inertiajs/react';

export default function Login() {
    const { flash } = usePage<SharedData>().props;
    return (
        <>
            <Head title="Anmelden" />
            <AuthLayout
                title="Anmelden"
                description="Budget und Kostenkontrolle nach HRM2"
                brand="education"
                suffix="Finance"
                footer={
                    <nav aria-label="Informationen" className="flex flex-wrap justify-center gap-x-4 gap-y-2">
                        <a href="/hilfe">Hilfe</a>
                        <a href="/datenschutz">Datenschutz</a>
                        <a href="/rechtliches">Rechtliches</a>
                        <a href="/impressum">Impressum</a>
                    </nav>
                }
            >
                <LoginForm
                    userLabel="E-Mail"
                    notice={flash.error ? <Alert variant="destructive">{flash.error}</Alert> : undefined}
                    onSubmit={({ benutzer, passwort }) =>
                        new Promise<string | void>((resolve) => {
                            router.post(
                                '/anmelden',
                                { email: benutzer, password: passwort },
                                {
                                    onSuccess: () => resolve(),
                                    onError: (errors) => resolve(errors.email ?? errors.password ?? 'Anmelden nicht möglich.'),
                                    onHttpException: () => resolve('Anmelden nicht möglich. Bitte die Seite neu laden.'),
                                    onNetworkError: () => resolve('Keine Verbindung zum Server.'),
                                },
                            );
                        })
                    }
                />
            </AuthLayout>
        </>
    );
}
