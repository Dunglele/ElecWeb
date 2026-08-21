import { useTranslation } from 'react-i18next';
import { useForm } from 'react-hook-form';
import { Link, useNavigate } from 'react-router-dom';
import Input from '@/components/ui/Input';
import Button from '@/components/ui/Button';
import useAuthStore from '@/stores/useAuthStore';

export default function RegisterForm() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const { register: registerUser, isLoading, error, clearError } = useAuthStore();
    const { register, handleSubmit, watch, formState: { errors } } = useForm();

    const onSubmit = async (data) => {
        clearError();
        await registerUser(data);
        navigate('/login');
    };

    return (
        <form onSubmit={handleSubmit(onSubmit)} className="space-y-4">
            {error && <div className="p-3 rounded-xl bg-danger-50 text-danger-600 text-sm dark:bg-danger-500/10 dark:text-danger-400">{error}</div>}
            <Input label={t('auth.fullName')} {...register('name', { required: 'Name is required' })} error={errors.name?.message} />
            <Input label={t('auth.email')} type="email" {...register('email', { required: 'Email is required' })} error={errors.email?.message} />
            <Input label={t('auth.company')} {...register('company')} />
            <Input label={t('auth.phone')} {...register('phone')} />
            <Input label={t('auth.password')} type="password" {...register('password', { required: true, minLength: { value: 8, message: 'Min 8 characters' } })} error={errors.password?.message} />
            <Input label={t('auth.confirmPassword')} type="password" {...register('confirmPassword', { validate: v => v === watch('password') || 'Passwords do not match' })} error={errors.confirmPassword?.message} />
            <Button type="submit" variant="primary" size="lg" className="w-full" isLoading={isLoading}>{t('auth.register')}</Button>
            <p className="text-center text-sm text-surface-500">{t('auth.hasAccount')} <Link to="/login" className="text-brand-600 font-medium hover:underline dark:text-brand-400">{t('auth.login')}</Link></p>
        </form>
    );
}
