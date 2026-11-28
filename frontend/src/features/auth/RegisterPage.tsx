import { useState, type SyntheticEvent } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router';
import { ErrorBanner } from '../../components/ErrorBanner';
import { AuthLayout } from './AuthLayout';
import { Field, fieldError } from './Field';
import { safeNext } from './RequireAuth';
import { useRegister } from './useAuthActions';

export function RegisterPage() {
  const [params] = useSearchParams();
  const next = safeNext(params.get('next'));
  const navigate = useNavigate();
  const register = useRegister();
  const [form, setForm] = useState({ name: '', email: '', password: '', password_confirmation: '' });

  const set = (field: keyof typeof form) => (event: { target: { value: string } }) => {
    setForm({ ...form, [field]: event.target.value });
  };
  const submit = (event: SyntheticEvent<HTMLFormElement>) => {
    event.preventDefault();
    register.mutate(form, { onSuccess: () => void navigate(next, { replace: true }) });
  };

  const error = register.error;
  const details = error?.code === 'VALIDATION_FAILED' ? error.details : undefined;
  const emailError = error?.code === 'EMAIL_TAKEN' ? error.message : fieldError(details, 'email');
  // Field-level problems show under their fields; anything else gets the banner.
  const bannerError = error && error.code !== 'VALIDATION_FAILED' && error.code !== 'EMAIL_TAKEN' ? error : null;

  return (
    <AuthLayout
      title="Create your account"
      lead="One account for every vendor. Your cart comes with you."
      footer={
        <>
          Already have an account? <Link to={`/login?next=${encodeURIComponent(next)}`}>Sign in</Link>
        </>
      }
    >
      <form className="auth__form" onSubmit={submit} noValidate>
        {bannerError && <ErrorBanner error={bannerError} />}
        <Field label="Full name" autoComplete="name" required value={form.name} onChange={set('name')} error={fieldError(details, 'name')} />
        <Field label="Email" type="email" autoComplete="email" required value={form.email} onChange={set('email')} error={emailError} />
        <Field
          label="Password"
          type="password"
          autoComplete="new-password"
          required
          value={form.password}
          onChange={set('password')}
          error={fieldError(details, 'password')}
          hint="At least 8 characters, with a letter and a number."
        />
        <Field
          label="Confirm password"
          type="password"
          autoComplete="new-password"
          required
          value={form.password_confirmation}
          onChange={set('password_confirmation')}
          error={fieldError(details, 'password_confirmation')}
        />
        <button type="submit" className="button button--primary button--block button--lg" disabled={register.isPending}>
          {register.isPending ? 'Creating your account…' : 'Create account'}
        </button>
      </form>
    </AuthLayout>
  );
}
