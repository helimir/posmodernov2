import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { useTranslator } from '@/lib/i18n';

interface RegisterProps {
    pending?: boolean;
}

export default function Register({ pending }: RegisterProps) {
    const t = useTranslator();

    const { data, setData, post, processing, errors } = useForm({
        name: '',
        email: '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('register'));
    };

    // LA SOLICITUD ESPERA: no hay formulario, hay una respuesta. Y no hay
    // sesion: quien se registra todavia no entra.
    if (pending) {
        return (
            <AuthLayout title={t('auth.register.pendiente_titulo')} description={t('auth.register.pendiente_texto')}>
                <Head title={t('auth.register.pendiente_titulo')} />

                <div className="text-muted-foreground text-center text-sm">
                    <TextLink href={route('login')} tabIndex={1}>
                        {t('common.log_in')}
                    </TextLink>
                </div>
            </AuthLayout>
        );
    }

    return (
        <AuthLayout title={t('auth.register.title')} description={t('auth.register.hint')}>
            <Head title={t('auth.register.action')} />
            <form className="flex flex-col gap-6" onSubmit={submit}>
                <div className="grid gap-6">
                    <div className="grid gap-2">
                        <Label htmlFor="name">{t('common.name')}</Label>
                        <Input
                            id="name"
                            type="text"
                            required
                            autoFocus
                            tabIndex={1}
                            autoComplete="name"
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            disabled={processing}
                            placeholder={t('settings.profile.full_name')}
                        />
                        <InputError message={errors.name} className="mt-2" />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="email">{t('common.email_address')}</Label>
                        <Input
                            id="email"
                            type="email"
                            required
                            tabIndex={2}
                            autoComplete="email"
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            disabled={processing}
                            placeholder={t('auth.login.email_placeholder')}
                        />
                        <InputError message={errors.email} />
                    </div>

                    <Button type="submit" className="mt-2 w-full" tabIndex={3} disabled={processing}>
                        {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                        {t('auth.register.enviar_solicitud')}
                    </Button>
                </div>

                <div className="text-muted-foreground text-center text-sm">
                    {t('auth.register.have_account')}{' '}
                    <TextLink href={route('login')} tabIndex={4}>
                        {t('common.log_in')}
                    </TextLink>
                </div>
            </form>
        </AuthLayout>
    );
}