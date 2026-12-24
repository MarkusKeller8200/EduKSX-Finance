import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLogo from '@/components/app-logo';
import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

export default function Login() {
    const { data, setData, post, processing, errors, reset } = useForm({ email: '', password: '', remember: false });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post('/anmelden', { onFinish: () => reset('password') });
    };

    return (
        <div className="bg-muted/40 flex min-h-svh items-center justify-center p-6">
            <Head title="Anmelden" />
            <div className="bg-background w-full max-w-sm space-y-6 rounded-xl border p-8 shadow-sm">
                <div className="flex items-center gap-2">
                    <AppLogo />
                </div>
                <h1 className="text-xl font-semibold">Anmelden</h1>
                <form className="space-y-4" onSubmit={submit}>
                    <div className="grid gap-2">
                        <Label htmlFor="email">E-Mail</Label>
                        <Input id="email" type="email" required autoFocus autoComplete="email" value={data.email} onChange={(e) => setData('email', e.target.value)} />
                        <InputError message={errors.email} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="password">Passwort</Label>
                        <Input id="password" type="password" required autoComplete="current-password" value={data.password} onChange={(e) => setData('password', e.target.value)} />
                        <InputError message={errors.password} />
                    </div>
                    <div className="flex items-center gap-2">
                        <Checkbox id="remember" checked={data.remember} onCheckedChange={(v) => setData('remember', v === true)} />
                        <Label htmlFor="remember">Angemeldet bleiben</Label>
                    </div>
                    <Button type="submit" className="w-full" disabled={processing}>
                        {processing && <LoaderCircle className="size-4 animate-spin" />}
                        Anmelden
                    </Button>
                </form>
            </div>
        </div>
    );
}
