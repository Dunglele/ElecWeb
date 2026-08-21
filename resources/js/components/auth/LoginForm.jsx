import { useTranslation } from 'react-i18next';
import { useForm } from 'react-hook-form';
import { Link } from 'react-router-dom';
import { Mail, Lock } from 'lucide-react';
import Input from '@/components/ui/Input';
import Button from '@/components/ui/Button';
import useAuthStore from '@/stores/useAuthStore';

export default function LoginForm() {
    const { t } = useTranslation();
    const { login, isLoading, error, clearError } = useAuthStore();
    const { register, handleSubmit, formState: { errors } } = useForm();

    const onSubmit = async (data) => {
        clearError();
        await login(data.email, data.password);
    };

    return (
        <form onSubmit={handleSubmit(onSubmit)} className="space-y-5">
            {error && <div className="p-3 rounded-xl bg-danger-50 text-danger-600 text-sm dark:bg-danger-500/10 dark:text-danger-400">{error}</div>}
            <Input label={t('auth.email')} type="email" icon={Mail} placeholder="you@company.com" {...register('email', { required: 'Email is required' })} error={errors.email?.message} />
            <Input label={t('auth.password')} type="password" icon={Lock} placeholder="••••••••" {...register('password', { required: 'Password is required' })} error={errors.password?.message} />
            <div className="flex items-center justify-between text-sm">
                <label className="flex items-center gap-2 text-surface-600 dark:text-surface-400"><input type="checkbox" className="rounded border-surface-300 text-brand-600" />{t('auth.rememberMe')}</label>
                <Link to="/forgot-password" className="text-brand-600 hover:text-brand-700 dark:text-brand-400">{t('auth.forgotPassword')}</Link>
            </div>
            <Button type="submit" variant="primary" size="lg" className="w-full" isLoading={isLoading}>{t('auth.login')}</Button>
            <p className="text-center text-sm text-surface-500">{t('auth.noAccount')} <Link to="/register" className="text-brand-600 font-medium hover:underline dark:text-brand-400">{t('auth.register')}</Link></p>
        </form>
    );
}
