import { useState, type SyntheticEvent } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router';
import { ErrorBanner } from '../../components/ErrorBanner';
import { Icon } from '../../components/Icon';
import { AuthLayout } from './AuthLayout';
import { Field } from './Field';
import { safeNext } from './RequireAuth';
import { useLogin } from './useAuthActions';

const DEMO_ACCOUNTS = [
  { email: 'dana@example.com', tier: 'Gold' },
  { email: 'yossi@example.com', tier: 'Silver' },
  { email: 'noa@example.com', tier: 'Standard' },
] as const;

export function LoginPage() {
  const [params] = useSearchParams();
  const next = safeNext(params.get('next'));
  const navigate = useNavigate();
  const login = useLogin();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');

  const submit = (event: SyntheticEvent<HTMLFormElement>) => {
    event.preventDefault();
    login.mutate({ email, password }, { onSuccess: () => void navigate(next, { replace: true }) });
  };

  return (
    <AuthLayout
      title="Sign in"
      lead="Welcome back. Your cart is kept while you sign in."
      footer={
        <>
          New here? <Link to={`/register?next=${encodeURIComponent(next)}`}>Create an account</Link>
        </>
      }
    >
      <form className="auth__form" onSubmit={submit} noValidate>
        {login.error && <ErrorBanner error={login.error} />}
        <Field label="Email" type="email" autoComplete="email" required value={email} onChange={(e) => { setEmail(e.target.value); }} />
        <Field label="Password" type="password" autoComplete="current-password" required value={password} onChange={(e) => { setPassword(e.target.value); }} />
        <button type="submit" className="button button--primary button--block button--lg" disabled={login.isPending}>
          {login.isPending ? 'Signing in…' : 'Sign in'}
        </button>
      </form>
      <aside className="demo-accounts" aria-label="Demo accounts">
        <p className="demo-accounts__title">
          <Icon name="shield" size={14} />
          Demo accounts · password <code>password</code>
        </p>
        <ul>
          {DEMO_ACCOUNTS.map((account) => (
            <li key={account.email}>
              <button
                type="button"
                className="demo-accounts__pick"
                onClick={() => {
                  setEmail(account.email);
                  setPassword('password');
                }}
              >
                <span>{account.email}</span>
                <span className={`tier tier--${account.tier === 'Standard' ? 'none' : account.tier.toLowerCase()}`}>{account.tier}</span>
              </button>
            </li>
          ))}
        </ul>
      </aside>
    </AuthLayout>
  );
}
